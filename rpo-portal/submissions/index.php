<?php
/**
 * RPO Portal — Submission List
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$page_title = 'Research Submissions';
$active_nav = 'submissions';
$role       = current_role();

$db     = get_db();
$where  = [];
$params = [];

if ($role === 'student') {
    $where[]  = 'rs.student_id = ?';
    $params[] = current_user_id();
}

$status_filter = trim($_GET['status'] ?? '');
if ($status_filter !== '') {
    $where[]  = 'rs.status = ?';
    $params[] = $status_filter;
}

$category_filter = trim($_GET['category'] ?? '');
if ($category_filter !== '') {
    $where[]  = 'rs.category = ?';
    $params[] = $category_filter;
}

$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $where[]  = '(rs.title LIKE ? OR rs.authors LIKE ?)';
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $db->prepare('SELECT COUNT(*) FROM research_submissions rs' . $whereSql);
$countStmt->execute($params);
$totalSubmissions = (int) $countStmt->fetchColumn();
$perPage = 10;
$totalPages = max(1, (int) ceil($totalSubmissions / $perPage));
$page = max(1, min((int) ($_GET['page'] ?? 1), $totalPages));
$offset = ($page - 1) * $perPage;

$sql = 'SELECT rs.id, rs.title, rs.authors, rs.category, rs.status, rs.created_at,
               a.full_name AS adviser_name
        FROM research_submissions rs
        LEFT JOIN users a ON a.id = rs.adviser_id' . $whereSql .
        ' ORDER BY rs.created_at DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;

$stmt = $db->prepare($sql);
$stmt->execute($params);
$submissions = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">Research Submissions</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">Research Submissions</h1>
  </div>
  <?php if ($role === 'student'): ?>
    <a href="/rpo-portal/submissions/create.php" class="btn btn-primary">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      New Submission
    </a>
  <?php endif; ?>
</div>

<!-- Filter Bar -->
<div class="filter-bar">
  <div class="search-box-wrap">
    <input type="search" id="live-search" placeholder="Search by title, author, or keyword…" autocomplete="off">
    <button type="button" class="search-box-clear" id="live-search-clear" aria-label="Clear search">✕</button>
  </div>
  <select data-filter="status" aria-label="Filter by status">
    <option value="">All Statuses</option>
    <option value="submitted">Submitted</option>
    <option value="under_review">Under Review</option>
    <option value="revisions_needed">Revisions Needed</option>
    <option value="approved">Approved</option>
    <option value="published">Published</option>
  </select>
  <select data-filter="category" aria-label="Filter by category">
    <option value="">All Categories</option>
    <option value="thesis">Thesis</option>
    <option value="capstone">Capstone</option>
    <option value="research_paper">Research Paper</option>
  </select>
</div>

<!-- Filter Stats & Clear Button -->
<div class="filter-stats-bar">
  <span id="filter-stats-count">Showing <?= count($submissions) ?> of <?= $totalSubmissions ?> entries</span>
  <button type="button" class="filter-clear-btn" id="filter-clear-btn">
    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    Reset Filters
  </button>
</div>

<div class="card">
  <div class="table-wrapper">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Title</th>
          <th>Author(s)</th>
          <th>Adviser</th>
          <th>Category</th>
          <th>Status</th>
          <th>Submitted</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($submissions)): ?>
        <tr id="table-empty">
          <td colspan="8">
            <div class="empty-state">
              <h3>No submissions found</h3>
              <p>
                <?= $role === 'student'
                    ? 'Start by creating your first submission.'
                    : 'Submissions will appear here once students submit their research.' ?>
              </p>
              <?php if ($role === 'student'): ?>
                <a href="/rpo-portal/submissions/create.php" class="btn btn-primary mt-2">
                  + New Submission
                </a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php else: ?>
          <?php foreach ($submissions as $s): ?>
          <tr data-search="<?= htmlspecialchars($s['title'].' '.$s['authors']) ?>"
              data-filters='<?= json_encode(['status'=>$s['status'],'category'=>$s['category']]) ?>'>
            <td class="text-muted text-xs"><?= (int)$s['id'] ?></td>
            <td>
              <a href="/rpo-portal/submissions/view.php?id=<?= (int)$s['id'] ?>">
                <?= htmlspecialchars($s['title']) ?>
              </a>
            </td>
            <td class="text-sm"><?= htmlspecialchars($s['authors']) ?></td>
            <td class="text-sm"><?= htmlspecialchars($s['adviser_name'] ?? '—') ?></td>
            <td class="text-sm"><?= htmlspecialchars($s['category']) ?></td>
            <td>
              <span class="badge badge-<?= htmlspecialchars(str_replace('_','-',$s['status'])) ?>">
                <?= htmlspecialchars(ucwords(str_replace('_',' ',$s['status']))) ?>
              </span>
            </td>
            <td class="text-sm text-muted"><?= htmlspecialchars($s['created_at']) ?></td>
            <td>
              <div class="table-actions">
                <a href="/rpo-portal/submissions/view.php?id=<?= (int)$s['id'] ?>"
                   class="btn btn-outline btn-sm">View</a>
                <?php if (in_array($role, ['admin', 'super_admin'], true) || ($role === 'student' &&
                    $s['status'] === 'revisions_needed')): ?>
                  <a href="/rpo-portal/submissions/edit.php?id=<?= (int)$s['id'] ?>"
                     class="btn btn-outline btn-sm">Edit</a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalSubmissions > 0): ?>
    <?php
      $paginationQuery = ['q' => $search, 'status' => $status_filter, 'category' => $category_filter];
      $pageUrl = static function (int $targetPage) use ($paginationQuery): string {
          return '/rpo-portal/submissions/index.php?' . http_build_query(array_filter($paginationQuery, static fn($value) => $value !== '') + ['page' => $targetPage]);
      };
    ?>
    <div class="pagination">
      <?php if ($page > 1): ?><a class="page-link" href="<?= htmlspecialchars($pageUrl($page - 1)) ?>">&larr; Prev</a><?php else: ?><span class="page-link disabled">&larr; Prev</span><?php endif; ?>
      <?php for ($p = 1; $p <= $totalPages; $p++): ?><a class="page-link <?= $p === $page ? 'active' : '' ?>" href="<?= htmlspecialchars($pageUrl($p)) ?>"><?= $p ?></a><?php endfor; ?>
      <?php if ($page < $totalPages): ?><a class="page-link" href="<?= htmlspecialchars($pageUrl($page + 1)) ?>">Next &rarr;</a><?php else: ?><span class="page-link disabled">Next &rarr;</span><?php endif; ?>
    </div>
  <?php endif; ?>
  <div class="pagination pagination-stub" aria-hidden="true">
    <span class="page-link disabled">← Prev</span>
    <span class="page-link active">1</span>
    <span class="page-link disabled">Next →</span>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
