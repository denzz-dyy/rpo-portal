<?php
/**
 * RPO Portal — Research Directory: Add / Edit Research Work (Admin only)
 *
 * Handles both create (no ?id=) and edit (?id=N). Authors are entered as
 * repeatable rows (linked to an existing account or typed in free-text for
 * external co-authors); Research Agenda items and SDGs are multi-select
 * checkbox grids. On save, a research work must be linked to at least one
 * Research Agenda item and/or SDG, per the Research Directory's inclusion rule.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/directory.php';
require_role(['admin', 'super_admin']);

$db = get_db();
$id = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;

$page_title = $isEdit ? 'Edit Research Work' : 'Add Research Work';
$active_nav = 'directory';

$errors = [];
$values = [
    'title'          => '',
    'abstract'       => '',
    'category'       => 'research_paper',
    'field_category' => '',
    'research_date'  => date('Y-m-d'),
    'status'         => '',
    'publication_link' => '',
    'college_id'     => '',
    'submission_id'  => '',
];
$authorsInput = [['author_name' => '', 'researcher_type' => 'student', 'college_id' => '', 'user_id' => '']];
$selectedAgenda = [];
$selectedSdgs   = [];
$leadIndex      = 0;

if ($isEdit) {
    $stmt = $db->prepare('SELECT * FROM research_works WHERE id = ?');
    $stmt->execute([$id]);
    $work = $stmt->fetch();
    if (!$work) { http_response_code(404); die('Research work not found.'); }
    $values = [
        'title'          => $work['title'],
        'abstract'       => $work['abstract'] ?? '',
        'category'       => $work['category'],
        'field_category' => $work['field_category'] ?? '',
        'research_date'  => $work['research_date'] ?? ($work['research_year'] . '-01-01'),
        'status'         => $work['status'] ?? '',
        'publication_link' => $work['publication_link'] ?? '',
        'college_id'     => $work['college_id'] ?? '',
        'submission_id'  => $work['submission_id'] ?? '',
    ];
    $existingAuthors = directory_work_authors($id);
    if ($existingAuthors) {
        $authorsInput = [];
        foreach ($existingAuthors as $i => $a) {
            if ($a['is_lead']) $leadIndex = $i;
            $authorsInput[] = [
                'author_name'     => $a['author_name'],
                'researcher_type' => $a['researcher_type'],
                'college_id'      => $a['college_id'] ?? '',
                'user_id'         => $a['user_id'] ?? '',
            ];
        }
    }
    $selectedAgenda = array_column(directory_work_agenda($id), 'id');
    $selectedSdgs   = array_column(directory_work_sdgs($id), 'id');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid('directory_edit', $_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your form session expired. Please try again.';
    } else {
        $values['title']          = trim($_POST['title'] ?? '');
        $values['abstract']       = trim($_POST['abstract'] ?? '');
        $values['category']       = trim($_POST['category'] ?? '');
        $values['field_category'] = trim($_POST['field_category'] ?? '');
        $values['research_date']  = trim($_POST['research_date'] ?? '');
        $values['status']         = trim($_POST['status'] ?? '');
        $values['publication_link'] = trim($_POST['publication_link'] ?? '');
        $values['college_id']     = trim($_POST['college_id'] ?? '');
        $values['submission_id']  = trim($_POST['submission_id'] ?? '');

        $validCategories = ['thesis','capstone','research_paper','journal_article','conference_paper','extension_research','ir','other'];
        $validStatuses    = ['', 'ongoing','completed','presented','published'];

        $researchDateTs = $values['research_date'] !== '' ? DateTime::createFromFormat('Y-m-d', $values['research_date']) : false;

        if ($values['title'] === '') $errors['title'] = 'Research title is required.';
        if (!in_array($values['category'], $validCategories, true)) $errors['category'] = 'Choose a valid category.';
        if (!$researchDateTs) {
            $errors['research_date'] = 'Enter a valid research/publication date.';
        } else {
            $values['research_year'] = (int) $researchDateTs->format('Y');
            if ($values['research_year'] < 1900 || $values['research_year'] > 2100) $errors['research_date'] = 'Enter a valid research/publication date.';
        }
        if (!in_array($values['status'], $validStatuses, true)) $errors['status'] = 'Choose a valid status.';
        if ($values['publication_link'] !== '') {
            if (preg_match('~^10\.\d{4,9}/\S+$~', $values['publication_link'])) {
                $values['publication_link'] = 'https://doi.org/' . $values['publication_link'];
            }
            if (!filter_var($values['publication_link'], FILTER_VALIDATE_URL)) {
                $errors['publication_link'] = 'Enter a valid DOI (e.g. 10.64935/mm6fqa73) or a full https://doi.org/... link.';
            }
        }

        // ── Authors ──────────────────────────────────────────────
        $authorsInput = [];
        $names   = $_POST['author_name']     ?? [];
        $types   = $_POST['researcher_type'] ?? [];
        $colls   = $_POST['author_college_id'] ?? [];
        $uids    = $_POST['author_user_id']  ?? [];
        $leadIndex = (int) ($_POST['lead_author'] ?? 0);
        foreach ($names as $i => $name) {
            $name = trim($name);
            if ($name === '') continue;
            $authorsInput[] = [
                'author_name'     => $name,
                'researcher_type' => in_array($types[$i] ?? '', ['faculty','student'], true) ? $types[$i] : 'student',
                'college_id'      => trim($colls[$i] ?? ''),
                'user_id'         => trim($uids[$i] ?? ''),
            ];
        }
        if (empty($authorsInput)) $errors['authors'] = 'Add at least one author.';
        if (!isset($authorsInput[$leadIndex])) $leadIndex = 0;

        // ── Research Agenda / SDGs ──────────────────────────────
        $selectedAgenda = array_map('intval', $_POST['agenda_ids'] ?? []);
        $selectedSdgs   = array_map('intval', $_POST['sdg_ids'] ?? []);
        if (empty($selectedAgenda) && empty($selectedSdgs)) {
            $errors['mapping'] = 'Link this research work to at least one Research Agenda item and/or SDG before saving — only mapped research appears in the Research Directory.';
        }

        if (empty($errors)) {
            try {
                $db->beginTransaction();

                if ($isEdit) {
                    $stmt = $db->prepare(
                        'UPDATE research_works SET title=?, abstract=?, category=?, field_category=?,
                             research_year=?, research_date=?, status=?, publication_link=?, college_id=?, submission_id=?
                         WHERE id=?'
                    );
                    $stmt->execute([
                        $values['title'], $values['abstract'] ?: null, $values['category'],
                        $values['field_category'] ?: null, $values['research_year'], $values['research_date'],
                        $values['status'] ?: null, $values['publication_link'] ?: null,
                        $values['college_id'] ?: null,
                        $values['submission_id'] ?: null, $id,
                    ]);
                    $db->prepare('DELETE FROM research_work_authors WHERE research_work_id = ?')->execute([$id]);
                    $db->prepare('DELETE FROM research_work_agenda WHERE research_work_id = ?')->execute([$id]);
                    $db->prepare('DELETE FROM research_work_sdgs WHERE research_work_id = ?')->execute([$id]);
                } else {
                    $stmt = $db->prepare(
                        'INSERT INTO research_works
                            (title, abstract, category, field_category, research_year, research_date, status,
                             publication_link, college_id, submission_id, created_by, created_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())'
                    );
                    $stmt->execute([
                        $values['title'], $values['abstract'] ?: null, $values['category'],
                        $values['field_category'] ?: null, $values['research_year'], $values['research_date'],
                        $values['status'] ?: null, $values['publication_link'] ?: null,
                        $values['college_id'] ?: null,
                        $values['submission_id'] ?: null, current_user_id(),
                    ]);
                    $id = (int) $db->lastInsertId();
                }

                $authorStmt = $db->prepare(
                    'INSERT INTO research_work_authors
                        (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
                     VALUES (?,?,?,?,?,?,?)'
                );
                foreach ($authorsInput as $i => $a) {
                    $authorStmt->execute([
                        $id, $a['user_id'] !== '' ? (int) $a['user_id'] : null,
                        $a['author_name'], $a['researcher_type'],
                        $a['college_id'] !== '' ? (int) $a['college_id'] : null,
                        $i === $leadIndex ? 1 : 0, $i,
                    ]);
                }

                if ($selectedAgenda) {
                    $agendaStmt = $db->prepare('INSERT INTO research_work_agenda (research_work_id, agenda_id) VALUES (?,?)');
                    foreach (array_unique($selectedAgenda) as $aid) $agendaStmt->execute([$id, $aid]);
                }
                if ($selectedSdgs) {
                    $sdgStmt = $db->prepare('INSERT INTO research_work_sdgs (research_work_id, sdg_id) VALUES (?,?)');
                    foreach (array_unique($selectedSdgs) as $sid) $sdgStmt->execute([$id, $sid]);
                }

                $db->commit();
                log_activity($isEdit ? 'research_work_updated' : 'research_work_created', 'research_works', $id);
                flash('success', $isEdit ? 'Research work updated.' : 'Research work added to the directory.');
                header('Location: /rpo-portal/directory/view.php?id=' . $id);
                exit;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                $errors['general'] = 'Unable to save the research work. Please try again.';
            }
        }
    }
}

$colleges    = directory_colleges();
$agendaItems = directory_agenda_items();
$sdgs        = directory_sdgs();
$researchers = $db->query(
    "SELECT id, full_name, role, college_id FROM users WHERE role IN ('teacher','student') AND is_active = 1 ORDER BY full_name"
)->fetchAll();

$submissionParams = $isEdit ? [$id] : [];
$submissionSql = "SELECT id, title FROM research_submissions
                   WHERE id NOT IN (SELECT submission_id FROM research_works WHERE submission_id IS NOT NULL" .
                   ($isEdit ? ' AND id != ?' : '') . ')' .
                   ($values['submission_id'] ? ' OR id = ' . (int) $values['submission_id'] : '') .
                   ' ORDER BY title';
$availableSubmissions = $db->prepare($submissionSql);
$availableSubmissions->execute($submissionParams);
$availableSubmissions = $availableSubmissions->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?= $isEdit ? 'Edit Research Work' : 'Add Research Work' ?></h1>
    <p class="page-subtitle">Only research linked to a Research Agenda item and/or an SDG appears in the directory.</p>
  </div>
  <a href="/rpo-portal/directory/manage.php" class="btn btn-outline">← Back to Manage</a>
</div>

<?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div><?php endif; ?>
<?php if (isset($errors['mapping'])): ?><div class="alert alert-danger"><?= htmlspecialchars($errors['mapping']) ?></div><?php endif; ?>

<div class="card mb-3">
  <form method="POST" data-validate id="research-work-form">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('directory_edit')) ?>">

    <h2 class="fw-semibold mb-2">Research Information</h2>

    <div class="form-group">
      <label for="title">Research Title <span class="required">*</span></label>
      <input type="text" id="title" name="title" required
             class="<?= isset($errors['title']) ? 'error' : '' ?>"
             value="<?= htmlspecialchars($values['title']) ?>">
      <?php if (isset($errors['title'])): ?><span class="field-error"><?= htmlspecialchars($errors['title']) ?></span><?php endif; ?>
    </div>

    <div class="form-group">
      <label for="abstract">Abstract</label>
      <textarea id="abstract" name="abstract" rows="4"><?= htmlspecialchars($values['abstract']) ?></textarea>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="category">Category <span class="required">*</span></label>
        <select id="category" name="category" required class="<?= isset($errors['category']) ? 'error' : '' ?>">
          <?php foreach (['thesis','capstone','research_paper','journal_article','conference_paper','extension_research','ir','other'] as $cat): ?>
            <option value="<?= $cat ?>" <?= $values['category'] === $cat ? 'selected' : '' ?>><?= directory_category_label($cat) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['category'])): ?><span class="field-error"><?= htmlspecialchars($errors['category']) ?></span><?php endif; ?>
      </div>
      <div class="form-group">
        <label for="field_category">Research Field / Discipline</label>
        <input type="text" id="field_category" name="field_category" placeholder="e.g. Artificial Intelligence"
               value="<?= htmlspecialchars($values['field_category']) ?>">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="research_date">Research / Publication Date <span class="required">*</span></label>
        <input type="date" id="research_date" name="research_date" required min="1900-01-01" max="2100-12-31"
               class="<?= isset($errors['research_date']) ? 'error' : '' ?>"
               value="<?= htmlspecialchars($values['research_date']) ?>">
        <?php if (isset($errors['research_date'])): ?><span class="field-error"><?= htmlspecialchars($errors['research_date']) ?></span><?php endif; ?>
      </div>
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="">— Not specified —</option>
          <?php foreach (['ongoing' => 'Ongoing', 'completed' => 'Completed', 'presented' => 'Presented', 'published' => 'Published'] as $val => $label): ?>
            <option value="<?= $val ?>" <?= $values['status'] === $val ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group" style="grid-column: 1 / -1">
        <label for="publication_link">DOI</label>
        <input type="text" id="publication_link" name="publication_link"
               placeholder="10.64935/mm6fqa73 or https://doi.org/…"
               class="<?= isset($errors['publication_link']) ? 'error' : '' ?>"
               value="<?= htmlspecialchars($values['publication_link']) ?>">
        <span class="text-xs text-muted" style="margin-top:4px;display:block">Optional — many research works won't have one yet (e.g. ongoing research). Add it once the work has been assigned a DOI.</span>
        <?php if (isset($errors['publication_link'])): ?><span class="field-error"><?= htmlspecialchars($errors['publication_link']) ?></span><?php endif; ?>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="college_id">College / Department</label>
        <select id="college_id" name="college_id">
          <option value="">— Not specified —</option>
          <?php foreach ($colleges as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (string) $values['college_id'] === (string) $c['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="submission_id">Linked Submission (optional)</label>
        <select id="submission_id" name="submission_id">
          <option value="">— None —</option>
          <?php foreach ($availableSubmissions as $s): ?>
            <option value="<?= (int) $s['id'] ?>" <?= (string) $values['submission_id'] === (string) $s['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($s['title']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <hr style="border:none;border-top:1px solid var(--color-border);margin:20px 0">

    <div class="d-flex justify-between align-center mb-2">
      <h2 class="fw-semibold">Individual Authors <span class="required">*</span></h2>
      <button type="button" id="add-author-row" class="btn btn-outline btn-sm">+ Add Author</button>
    </div>
    <?php if (isset($errors['authors'])): ?><div class="alert alert-danger"><?= htmlspecialchars($errors['authors']) ?></div><?php endif; ?>
    <p class="text-xs text-muted mb-2">Pick "Lead" for the primary/individual author; add every co-author as its own row. Co-authors without a portal account can be typed in directly.</p>

    <div id="author-rows">
      <?php foreach ($authorsInput as $i => $a): ?>
      <div class="author-row" data-row>
        <div class="form-group">
          <label>Author Name</label>
          <input type="text" name="author_name[]" required placeholder="Full name" value="<?= htmlspecialchars($a['author_name']) ?>">
          <select name="author_user_id[]" class="author-account-select" style="margin-top:6px">
            <option value="">— Not linked to a portal account —</option>
            <?php foreach ($researchers as $r): ?>
              <option value="<?= (int) $r['id'] ?>"
                data-type="<?= $r['role'] === 'teacher' ? 'faculty' : 'student' ?>"
                data-college="<?= (int) ($r['college_id'] ?? 0) ?>"
                data-name="<?= htmlspecialchars($r['full_name']) ?>"
                <?= (string) $a['user_id'] === (string) $r['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($r['full_name']) ?> (<?= $r['role'] === 'teacher' ? 'Faculty' : 'Student' ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Researcher Type</label>
          <select name="researcher_type[]" class="author-type-select">
            <option value="faculty" <?= $a['researcher_type'] === 'faculty' ? 'selected' : '' ?>>Faculty</option>
            <option value="student" <?= $a['researcher_type'] === 'student' ? 'selected' : '' ?>>Student</option>
          </select>
        </div>
        <div class="form-group">
          <label>College/Department</label>
          <select name="author_college_id[]" class="author-college-select">
            <option value="">—</option>
            <?php foreach ($colleges as $c): ?>
              <option value="<?= (int) $c['id'] ?>" <?= (string) $a['college_id'] === (string) $c['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label><input type="radio" name="lead_author" value="<?= $i ?>" <?= $i === $leadIndex ? 'checked' : '' ?>> Lead</label>
          <button type="button" class="btn btn-danger btn-sm remove-author-row" style="margin-top:6px">Remove</button>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <hr style="border:none;border-top:1px solid var(--color-border);margin:20px 0">

    <h2 class="fw-semibold mb-2">Research Agenda</h2>
    <div class="checkbox-grid mb-3">
      <?php foreach ($agendaItems as $a): ?>
        <label>
          <input type="checkbox" name="agenda_ids[]" value="<?= (int) $a['id'] ?>"
                 <?= in_array((int) $a['id'], $selectedAgenda, true) ? 'checked' : '' ?>>
          <?= htmlspecialchars($a['title']) ?>
        </label>
      <?php endforeach; ?>
    </div>

    <h2 class="fw-semibold mb-2">Sustainable Development Goals</h2>
    <div class="checkbox-grid mb-3">
      <?php foreach ($sdgs as $s): ?>
        <label>
          <input type="checkbox" name="sdg_ids[]" value="<?= (int) $s['id'] ?>"
                 <?= in_array((int) $s['id'], $selectedSdgs, true) ? 'checked' : '' ?>>
          SDG <?= (int) $s['sdg_number'] ?> — <?= htmlspecialchars($s['title']) ?>
        </label>
      <?php endforeach; ?>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save Changes' : 'Add Research Work' ?></button>
      <a href="/rpo-portal/directory/manage.php" class="btn btn-outline">Cancel</a>
    </div>
  </form>
</div>

<!-- Row template for JS cloning -->
<template id="author-row-template">
  <div class="author-row" data-row>
    <div class="form-group">
      <label>Author Name</label>
      <input type="text" name="author_name[]" required placeholder="Full name">
      <select name="author_user_id[]" class="author-account-select" style="margin-top:6px">
        <option value="">— Not linked to a portal account —</option>
        <?php foreach ($researchers as $r): ?>
          <option value="<?= (int) $r['id'] ?>"
            data-type="<?= $r['role'] === 'teacher' ? 'faculty' : 'student' ?>"
            data-college="<?= (int) ($r['college_id'] ?? 0) ?>"
            data-name="<?= htmlspecialchars($r['full_name']) ?>">
            <?= htmlspecialchars($r['full_name']) ?> (<?= $r['role'] === 'teacher' ? 'Faculty' : 'Student' ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Researcher Type</label>
      <select name="researcher_type[]" class="author-type-select">
        <option value="faculty">Faculty</option>
        <option value="student" selected>Student</option>
      </select>
    </div>
    <div class="form-group">
      <label>College/Department</label>
      <select name="author_college_id[]" class="author-college-select">
        <option value="">—</option>
        <?php foreach ($colleges as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label><input type="radio" name="lead_author" value="__INDEX__"> Lead</label>
      <button type="button" class="btn btn-danger btn-sm remove-author-row" style="margin-top:6px">Remove</button>
    </div>
  </div>
</template>

<script>
(function () {
  const rowsContainer = document.getElementById('author-rows');
  const template = document.getElementById('author-row-template');
  const addBtn = document.getElementById('add-author-row');

  function reindexLeadRadios() {
    rowsContainer.querySelectorAll('[data-row]').forEach((row, i) => {
      const radio = row.querySelector('input[name="lead_author"]');
      if (radio) radio.value = i;
    });
  }

  function bindAccountSelect(row) {
    const select = row.querySelector('.author-account-select');
    const nameInput = row.querySelector('input[name="author_name[]"]');
    const typeSelect = row.querySelector('.author-type-select');
    const collegeSelect = row.querySelector('.author-college-select');
    select.addEventListener('change', function () {
      const opt = this.options[this.selectedIndex];
      if (!opt.value) return;
      if (opt.dataset.name) nameInput.value = opt.dataset.name;
      if (opt.dataset.type) typeSelect.value = opt.dataset.type;
      if (opt.dataset.college && opt.dataset.college !== '0') collegeSelect.value = opt.dataset.college;
    });
  }

  rowsContainer.querySelectorAll('[data-row]').forEach(bindAccountSelect);

  addBtn.addEventListener('click', function () {
    const clone = template.content.cloneNode(true);
    rowsContainer.appendChild(clone);
    const newRow = rowsContainer.lastElementChild;
    bindAccountSelect(newRow);
    reindexLeadRadios();
  });

  rowsContainer.addEventListener('click', function (e) {
    if (!e.target.classList.contains('remove-author-row')) return;
    const rows = rowsContainer.querySelectorAll('[data-row]');
    if (rows.length <= 1) return; // keep at least one row
    e.target.closest('[data-row]').remove();
    reindexLeadRadios();
  });

})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
