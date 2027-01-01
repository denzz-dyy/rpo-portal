<?php
/**
 * RPO Portal — Forms Library (all roles)
 * Document-center style: searchable card grid, latest-version badge,
 * file-type icon, download/request-access actions unchanged from before.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$page_title = 'Forms Library';
$active_nav = 'forms';

$db       = get_db();
$category = $_GET['category'] ?? '';
$role     = current_role();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'teacher') {
    $formId = (int) ($_POST['form_id'] ?? 0);
    if (!csrf_is_valid('form_access_request', $_POST['csrf_token'] ?? null) || $formId < 1) {
        flash('error', 'Your form session expired. Please try again.');
    } else {
        try {
            $exists = $db->prepare('SELECT id FROM forms WHERE id = ?');
            $exists->execute([$formId]);
            if (!$exists->fetch()) {
                flash('error', 'Form not found.');
            } else {
                $request = $db->prepare("INSERT INTO form_download_requests (form_id, user_id, status) VALUES (?, ?, 'pending') ON DUPLICATE KEY UPDATE status = 'pending', reviewed_by = NULL, reviewed_at = NULL, downloaded_at = NULL, created_at = NOW()");
                $request->execute([$formId, current_user_id()]);
                log_activity('form_access_requested', 'forms', $formId);
                flash('success', 'Access request sent to the RPO admin.');
            }
        } catch (Throwable $e) {
            error_log('forms/index.php access request failed: ' . $e->getMessage());
            flash('error', 'Could not submit your access request. Please try again.');
        }
    }
    header('Location: /rpo-portal/forms/index.php' . ($category ? '?category=' . urlencode($category) : ''));
    exit;
}

$sql      = '
    SELECT f.*, fc.name AS category_name, fv.version_number,
           fv.file_path, fv.uploaded_at
    FROM forms f
    JOIN form_categories fc ON fc.id = f.category_id
    JOIN form_versions fv ON fv.id = f.current_version_id
    WHERE 1=1
';
if ($role === 'teacher') {
    $sql = str_replace('fv.uploaded_at', 'fv.uploaded_at, fdr.status AS request_status, fdr.downloaded_at', $sql);
    $sql = str_replace('WHERE 1=1', 'LEFT JOIN form_download_requests fdr ON fdr.form_id = f.id AND fdr.user_id = ? WHERE 1=1', $sql);
}
if ($category) { $sql .= ' AND fc.slug = ?'; }
$stmt = $db->prepare($sql);
$params = $category ? [$category] : [];
if ($role === 'teacher') array_unshift($params, current_user_id());
$stmt->execute($params);
$forms = $stmt->fetchAll();

// Natural sort so "RPO-16.2" comes before "RPO-16.10.1" instead of after
// (a plain SQL ORDER BY treats these as strings and sorts 16.10 before 16.2).
usort($forms, fn($a, $b) => strnatcmp($a['form_code'], $b['form_code']));

$categories = [
    'concept_paper'          => 'Concept Paper',
    'agreements'              => 'Agreements & Authorship',
    'proposal'                => 'Proposal Defense',
    'final_defense'           => 'Final Defense',
    'ethics'                  => 'Ethics & Consent',
    'instrument_validation'   => 'Instrument Validation',
    'peer_review'             => 'Peer Review',
    'reporting'                => 'Status Reporting',
    'guidelines'               => 'Format Guidelines',
];

function forms_file_ext(string $path): string {
    return strtoupper(pathinfo($path, PATHINFO_EXTENSION)) ?: 'FILE';
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">Forms Library</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">Forms Library</h1>
  </div>
  <?php if (in_array(current_role(), ['admin', 'super_admin'], true)): ?>
    <a href="/rpo-portal/forms/manage.php" class="btn btn-primary">Manage Forms</a>
  <?php endif; ?>
</div>

<!-- Search -->
<div class="filter-bar mb-2">
  <input type="search" id="forms-search" placeholder="Search forms by code or title…" style="max-width:320px">
</div>

<!-- Category Tabs -->
<div class="filter-bar mb-2">
  <a href="/rpo-portal/forms/index.php"
     class="btn <?= empty($_GET['category']) ? 'btn-primary' : 'btn-outline' ?> btn-sm">
    All
  </a>
  <?php foreach ($categories as $slug => $label): ?>
  <a href="/rpo-portal/forms/index.php?category=<?= urlencode($slug) ?>"
     class="btn <?= ($_GET['category'] ?? '') === $slug ? 'btn-primary' : 'btn-outline' ?> btn-sm">
    <?= htmlspecialchars($label) ?>
  </a>
  <?php endforeach; ?>
</div>

<?php if (empty($forms)): ?>
  <div class="card">
    <div class="empty-state">
      <h3>No forms available</h3>
      <p>Forms uploaded by the RPO Admin will appear here.</p>
    </div>
  </div>
<?php else: ?>
  <div class="research-card-grid" id="forms-grid">
    <?php foreach ($forms as $f): ?>
      <div class="card form-card" data-search="<?= htmlspecialchars(strtolower($f['form_code'] . ' ' . $f['name'])) ?>">
        <div class="form-card__top">
          <span class="form-card__filetype"><?= htmlspecialchars(forms_file_ext($f['file_path'])) ?></span>
          <span class="badge badge-approved">Latest Version</span>
        </div>
        <h3 class="fw-semibold" style="font-size:0.95rem; margin-bottom:4px"><?= htmlspecialchars($f['form_code']) ?> — <?= htmlspecialchars($f['name']) ?></h3>
        <p class="text-xs text-muted mb-2"><?= htmlspecialchars($f['category_name']) ?> · v<?= htmlspecialchars($f['version_number']) ?> · Updated <?= htmlspecialchars(date('M j, Y', strtotime($f['uploaded_at']))) ?></p>

        <div class="form-card__actions">
          <?php if ($role === 'teacher' && (($f['request_status'] ?? null) !== 'approved' || !empty($f['downloaded_at']))): ?>
            <?php if (($f['request_status'] ?? null) === 'pending'): ?>
              <span class="badge badge-pending">Request Pending</span>
            <?php else: ?>
              <form method="POST">
                <input type="hidden" name="form_id" value="<?= (int) $f['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('form_access_request')) ?>">
                <button type="submit" class="btn btn-accent btn-sm">Request Access</button>
              </form>
            <?php endif; ?>
          <?php else: ?>
            <a href="/rpo-portal/forms/download.php?id=<?= (int) $f['id'] ?>"
               class="btn btn-accent btn-sm" target="_blank" download>
              ⬇ Download
            </a>
          <?php endif; ?>

          <?php if (in_array($role, ['admin', 'super_admin'], true)): ?>
            <a href="/rpo-portal/forms/download.php?id=<?= (int) $f['id'] ?>&mode=preview" class="btn btn-outline btn-sm" target="_blank">Preview</a>
            <a href="/rpo-portal/forms/manage.php?edit=<?= (int) $f['id'] ?>" class="btn btn-primary btn-sm">Edit</a>
            <form method="POST" action="/rpo-portal/forms/delete.php" onsubmit="return confirm('Delete this form and all of its versions? This cannot be undone.');">
              <input type="hidden" name="form_id" value="<?= (int) $f['id'] ?>">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('form_delete')) ?>">
              <button type="submit" class="btn btn-danger btn-sm btn-icon-only" aria-label="Delete form" title="Delete form">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/></svg>
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <p id="forms-empty" class="text-muted text-sm" style="display:none; padding: 16px 0">No forms match your search.</p>
<?php endif; ?>

<script>
(function () {
  const search = document.getElementById('forms-search');
  const cards = document.querySelectorAll('#forms-grid .form-card');
  const empty = document.getElementById('forms-empty');
  if (!search) return;
  search.addEventListener('input', () => {
    const q = search.value.trim().toLowerCase();
    let visible = 0;
    cards.forEach(card => {
      const show = !q || (card.dataset.search || '').includes(q);
      card.style.display = show ? '' : 'none';
      if (show) visible++;
    });
    if (empty) empty.style.display = visible === 0 ? '' : 'none';
  });
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
