<?php
/**
 * RPO Portal — Research Directory (Browse Research)
 *
 * Lists every research work that has a valid connection to at least one
 * Research Agenda item and/or SDG. Supports filtering by college/department,
 * researcher type, individual author, Research Agenda, SDG, year, and
 * research field/category, plus free-text search on title/abstract.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/directory.php';
require_auth();

$page_title = 'Research Directory';
$active_nav = 'directory';
$db = get_db();

$where  = ['(EXISTS (SELECT 1 FROM research_work_agenda wa WHERE wa.research_work_id = rw.id)
             OR EXISTS (SELECT 1 FROM research_work_sdgs ws WHERE ws.research_work_id = rw.id))'];
$params = [];

$college_filter = trim($_GET['college'] ?? '');
if ($college_filter !== '') { $where[] = 'rw.college_id = ?'; $params[] = (int) $college_filter; }

$type_filter = trim($_GET['type'] ?? '');
if (in_array($type_filter, ['faculty', 'student'], true)) {
    $where[]  = 'EXISTS (SELECT 1 FROM research_work_authors rwa WHERE rwa.research_work_id = rw.id AND rwa.researcher_type = ?)';
    $params[] = $type_filter;
}

$author_filter = trim($_GET['author'] ?? '');
if ($author_filter !== '') {
    $where[]  = 'EXISTS (SELECT 1 FROM research_work_authors rwa WHERE rwa.research_work_id = rw.id AND rwa.author_name LIKE ?)';
    $params[] = "%{$author_filter}%";
}

$agenda_filter = trim($_GET['agenda'] ?? '');
if ($agenda_filter !== '') {
    $where[]  = 'EXISTS (SELECT 1 FROM research_work_agenda wa WHERE wa.research_work_id = rw.id AND wa.agenda_id = ?)';
    $params[] = (int) $agenda_filter;
}

$sdg_filter = trim($_GET['sdg'] ?? '');
if ($sdg_filter !== '') {
    $where[]  = 'EXISTS (SELECT 1 FROM research_work_sdgs ws WHERE ws.research_work_id = rw.id AND ws.sdg_id = ?)';
    $params[] = (int) $sdg_filter;
}

$year_filter = trim($_GET['year'] ?? '');
if ($year_filter !== '') { $where[] = 'rw.research_year = ?'; $params[] = (int) $year_filter; }

$category_filter = trim($_GET['category'] ?? '');
if ($category_filter !== '') { $where[] = 'rw.category = ?'; $params[] = $category_filter; }

$field_filter = trim($_GET['field'] ?? '');
if ($field_filter !== '') { $where[] = 'rw.field_category = ?'; $params[] = $field_filter; }

$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $where[]  = '(rw.title LIKE ? OR rw.abstract LIKE ?)';
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$countStmt = $db->prepare('SELECT COUNT(*) FROM research_works rw' . $whereSql);
$countStmt->execute($params);
$total    = (int) $countStmt->fetchColumn();
$perPage  = 10;
$totalPages = max(1, (int) ceil($total / $perPage));
$page     = max(1, min((int) ($_GET['page'] ?? 1), $totalPages));
$offset   = ($page - 1) * $perPage;

$sql = "SELECT rw.id, rw.title, rw.research_year, rw.research_date, rw.status, rw.category, rw.field_category,
               c.name AS college_name,
               (SELECT GROUP_CONCAT(CONCAT(rwa.author_name,'|',rwa.researcher_type)
                       ORDER BY rwa.is_lead DESC, rwa.author_order SEPARATOR ';;')
                FROM research_work_authors rwa WHERE rwa.research_work_id = rw.id) AS authors_raw
        FROM research_works rw
        LEFT JOIN colleges c ON c.id = rw.college_id"
        . $whereSql .
        ' ORDER BY rw.research_year DESC, rw.title ASC LIMIT ' . $perPage . ' OFFSET ' . $offset;

$stmt = $db->prepare($sql);
$stmt->execute($params);
$works = $stmt->fetchAll();

// Pull agenda + SDG chips per row in one pass (avoids N+1-heavy correlated blobs in the main query).
$workIds = array_column($works, 'id');
$agendaByWork = [];
$sdgByWork    = [];
if ($workIds) {
    $in = implode(',', array_fill(0, count($workIds), '?'));

    $stmt = $db->prepare("SELECT wa.research_work_id, ra.title
                           FROM research_work_agenda wa JOIN research_agenda_items ra ON ra.id = wa.agenda_id
                           WHERE wa.research_work_id IN ($in) ORDER BY ra.title");
    $stmt->execute($workIds);
    foreach ($stmt->fetchAll() as $row) $agendaByWork[$row['research_work_id']][] = $row['title'];

    $stmt = $db->prepare("SELECT ws.research_work_id, s.sdg_number, s.title, s.color_hex
                           FROM research_work_sdgs ws JOIN sdgs s ON s.id = ws.sdg_id
                           WHERE ws.research_work_id IN ($in) ORDER BY s.sdg_number");
    $stmt->execute($workIds);
    foreach ($stmt->fetchAll() as $row) $sdgByWork[$row['research_work_id']][] = $row;
}

$colleges = directory_colleges();
$agendaItems = directory_agenda_items();
$sdgs = directory_sdgs();
$years = directory_years();
$fieldCategories = directory_field_categories();

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">Research Directory</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">Research Directory</h1>
  </div>
  <?php if (in_array(current_role(), ['admin', 'super_admin'], true)): ?>
    <a href="/rpo-portal/directory/edit.php" class="btn btn-primary">+ Add Research Work</a>
  <?php endif; ?>
</div>

<?= directory_tabs('browse') ?>

<form method="GET" class="filter-bar">
  <input type="search" name="q" placeholder="Search title or abstract…" value="<?= htmlspecialchars($search) ?>">
  <input type="search" name="author" placeholder="Search by author…" value="<?= htmlspecialchars($author_filter) ?>">

  <select name="college" onchange="this.form.submit()">
    <option value="">All Colleges/Departments</option>
    <?php foreach ($colleges as $c): ?>
      <option value="<?= (int) $c['id'] ?>" <?= $college_filter === (string) $c['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($c['name']) ?>
      </option>
    <?php endforeach; ?>
  </select>

  <select name="type" onchange="this.form.submit()">
    <option value="">Faculty &amp; Students</option>
    <option value="faculty" <?= $type_filter === 'faculty' ? 'selected' : '' ?>>Faculty Researchers</option>
    <option value="student" <?= $type_filter === 'student' ? 'selected' : '' ?>>Student Researchers</option>
  </select>

  <select name="agenda" onchange="this.form.submit()">
    <option value="">All Research Agenda</option>
    <?php foreach ($agendaItems as $a): ?>
      <option value="<?= (int) $a['id'] ?>" <?= $agenda_filter === (string) $a['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($a['title']) ?>
      </option>
    <?php endforeach; ?>
  </select>

  <select name="sdg" onchange="this.form.submit()">
    <option value="">All SDGs</option>
    <?php foreach ($sdgs as $s): ?>
      <option value="<?= (int) $s['id'] ?>" <?= $sdg_filter === (string) $s['id'] ? 'selected' : '' ?>>
        SDG <?= (int) $s['sdg_number'] ?> — <?= htmlspecialchars($s['title']) ?>
      </option>
    <?php endforeach; ?>
  </select>

  <select name="year" onchange="this.form.submit()">
    <option value="">All Years</option>
    <?php foreach ($years as $y): ?>
      <option value="<?= (int) $y ?>" <?= $year_filter === (string) $y ? 'selected' : '' ?>><?= (int) $y ?></option>
    <?php endforeach; ?>
  </select>

  <select name="category" onchange="this.form.submit()">
    <option value="">All Categories</option>
    <?php foreach (['thesis','capstone','research_paper','journal_article','conference_paper','extension_research','ir','other'] as $cat): ?>
      <option value="<?= $cat ?>" <?= $category_filter === $cat ? 'selected' : '' ?>><?= directory_category_label($cat) ?></option>
    <?php endforeach; ?>
  </select>

  <?php if ($fieldCategories): ?>
  <select name="field" onchange="this.form.submit()">
    <option value="">All Fields</option>
    <?php foreach ($fieldCategories as $f): ?>
      <option value="<?= htmlspecialchars($f) ?>" <?= $field_filter === $f ? 'selected' : '' ?>><?= htmlspecialchars($f) ?></option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>

  <button type="submit" class="btn btn-outline btn-sm">Search</button>
  <?php if ($where && count($where) > 1): ?>
    <a href="/rpo-portal/directory/index.php" class="btn btn-outline btn-sm">Clear Filters</a>
  <?php endif; ?>
</form>

<div class="card">
  <div class="d-flex justify-between align-center mb-2">
    <span class="text-sm text-muted"><?= $total ?> research work<?= $total === 1 ? '' : 's' ?> found</span>
  </div>
  <div class="research-card-grid">
    <?php if (empty($works)): ?>
        <div class="empty-state" style="grid-column: 1 / -1">
          <h3>No research works found</h3>
          <p>Try adjusting your filters, or check back once new research is mapped to the Research Agenda and SDGs.</p>
        </div>
    <?php else: ?>
      <?php foreach ($works as $w): ?>
      <?php
        $authorPairs = $w['authors_raw'] ? explode(';;', $w['authors_raw']) : [];
        $leadName = '';
        if ($authorPairs) { [$leadName] = array_pad(explode('|', $authorPairs[0], 2), 2, ''); }
        $initials = '—';
        if ($leadName !== '') {
            $parts = preg_split('/\s+/', trim($leadName));
            $initials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
        }
      ?>
      <a class="research-card" href="/rpo-portal/directory/view.php?id=<?= (int) $w['id'] ?>">
        <div class="research-card__top">
          <div class="research-card__avatar"><?= htmlspecialchars($initials) ?></div>
          <div class="research-card__topmeta">
            <?php if ($w['college_name']): ?>
              <span class="badge badge-college"><?= htmlspecialchars($w['college_name']) ?></span>
            <?php endif; ?>
            <span class="text-xs text-muted"><?= htmlspecialchars(directory_display_date($w['research_date'] ?? null, $w['research_year'])) ?></span>
          </div>
        </div>

        <h3 class="research-card__title"><?= htmlspecialchars($w['title']) ?></h3>

        <p class="research-card__authors">
          <?= $leadName !== '' ? htmlspecialchars($leadName) : '<span class="text-muted">Unlisted author</span>' ?>
          <?= count($authorPairs) > 1 ? ' + ' . (count($authorPairs) - 1) . ' more' : '' ?>
        </p>

        <div class="research-card__badges">
          <span class="badge badge-category"><?= htmlspecialchars(directory_category_label($w['category'])) ?></span>
          <?php if ($w['status']): ?>
            <span class="badge <?= directory_status_badge_class($w['status']) ?>"><?= htmlspecialchars(ucfirst($w['status'])) ?></span>
          <?php endif; ?>
        </div>

        <?php if (!empty($sdgByWork[$w['id']])): ?>
          <div class="research-card__chips"><?= render_sdg_chips($sdgByWork[$w['id']]) ?></div>
        <?php endif; ?>
        <?php if (!empty($agendaByWork[$w['id']])): ?>
          <div class="research-card__chips"><?= render_agenda_chips(array_map(static fn($t) => ['title' => $t], $agendaByWork[$w['id']])) ?></div>
        <?php endif; ?>
      </a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php if ($total > 0): ?>
    <?php
      $paginationQuery = [
          'q' => $search, 'author' => $author_filter, 'college' => $college_filter,
          'type' => $type_filter, 'agenda' => $agenda_filter, 'sdg' => $sdg_filter,
          'year' => $year_filter, 'category' => $category_filter, 'field' => $field_filter,
      ];
      $pageUrl = static function (int $targetPage) use ($paginationQuery): string {
          return '/rpo-portal/directory/index.php?' . http_build_query(array_filter($paginationQuery, static fn($v) => $v !== '') + ['page' => $targetPage]);
      };
    ?>
    <div class="pagination">
      <?php if ($page > 1): ?><a class="page-link" href="<?= htmlspecialchars($pageUrl($page - 1)) ?>">&larr; Prev</a><?php else: ?><span class="page-link disabled">&larr; Prev</span><?php endif; ?>
      <?php for ($p = 1; $p <= $totalPages; $p++): ?><a class="page-link <?= $p === $page ? 'active' : '' ?>" href="<?= htmlspecialchars($pageUrl($p)) ?>"><?= $p ?></a><?php endfor; ?>
      <?php if ($page < $totalPages): ?><a class="page-link" href="<?= htmlspecialchars($pageUrl($page + 1)) ?>">Next &rarr;</a><?php else: ?><span class="page-link disabled">Next &rarr;</span><?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
