<?php
/** Delete a form and its version records (Admin only). */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_is_valid('form_delete', $_POST['csrf_token'] ?? null)) {
    flash('error', 'Your form session expired. Please try again.');
    header('Location: /rpo-portal/forms/index.php');
    exit;
}

$formId = (int) ($_POST['form_id'] ?? 0);
if ($formId < 1) {
    flash('error', 'Invalid form selected.');
    header('Location: /rpo-portal/forms/index.php');
    exit;
}

$db = get_db();
$filesStmt = $db->prepare('SELECT file_path FROM form_versions WHERE form_id = ?');
$filesStmt->execute([$formId]);
$files = $filesStmt->fetchAll(PDO::FETCH_COLUMN);

try {
    $db->beginTransaction();
    $deleteVersions = $db->prepare('DELETE FROM form_versions WHERE form_id = ?');
    $deleteVersions->execute([$formId]);
    $deleteForm = $db->prepare('DELETE FROM forms WHERE id = ?');
    $deleteForm->execute([$formId]);
    if (!$deleteForm->rowCount()) {
        throw new RuntimeException('Form not found.');
    }
    $db->commit();

    foreach ($files as $file) {
        $path = __DIR__ . '/../uploads/forms/' . basename($file);
        if (is_file($path)) unlink($path);
    }
    log_activity('form_deleted', 'forms', $formId);
    flash('success', 'Form deleted successfully.');
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    flash('error', 'Unable to delete the form.');
}

header('Location: /rpo-portal/forms/index.php');
exit;
