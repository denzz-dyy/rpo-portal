<?php
/** Form version history (Admin only). */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin']);

$formId = (int) ($_GET['id'] ?? 0);
if ($formId < 1) {
    flash('error', 'Invalid form selected.');
    header('Location: /rpo-portal/forms/manage.php');
    exit;
}

$db = get_db();
$formStmt = $db->prepare('SELECT f.form_code, f.name, fc.name AS category_name FROM forms f JOIN form_categories fc ON fc.id = f.category_id WHERE f.id = ?');
$formStmt->execute([$formId]);
$form = $formStmt->fetch();
if (!$form) {
    flash('error', 'Form not found.');
    header('Location: /rpo-portal/forms/manage.php');
    exit;
}

$versionsStmt = $db->prepare('SELECT fv.*, u.full_name AS uploaded_by_name FROM form_versions fv JOIN users u ON u.id = fv.uploaded_by WHERE fv.form_id = ? ORDER BY fv.version_number DESC');
$versionsStmt->execute([$formId]);
$versions = $versionsStmt->fetchAll();

$page_title = 'Form Version History';
$active_nav = 'form_manage';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><?= htmlspecialchars($form['form_code']) ?> Version History</h1><p class="page-subtitle"><?= htmlspecialchars($form['name']) ?> · <?= htmlspecialchars($form['category_name']) ?></p></div>
  <a href="/rpo-portal/forms/manage.php" class="btn btn-outline">← Manage Forms</a>
</div>
<div class="card">
  <div class="table-wrapper"><table><thead><tr><th>Version</th><th>Uploaded</th><th>Uploaded By</th><th>Status</th><th>File</th></tr></thead><tbody>
    <?php foreach ($versions as $version): ?>
      <tr><td class="fw-semibold">v<?= (int) $version['version_number'] ?></td><td class="text-sm text-muted"><?= htmlspecialchars($version['uploaded_at']) ?></td><td><?= htmlspecialchars($version['uploaded_by_name']) ?></td><td><span class="badge <?= $version['is_current'] ? 'badge-approved' : 'badge-cancelled' ?>"><?= $version['is_current'] ? 'Current' : 'Archived' ?></span></td><td><a class="btn btn-outline btn-sm" href="/rpo-portal/forms/download.php?id=<?= $formId ?>&amp;version=<?= (int) $version['id'] ?>">Download</a></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
