<?php
/** Delete a research work and its author/agenda/SDG links (Admin only). */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_is_valid('directory_delete', $_POST['csrf_token'] ?? null)) {
    flash('error', 'Your form session expired. Please try again.');
    header('Location: /rpo-portal/directory/manage.php');
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
if ($id < 1) {
    flash('error', 'Invalid research work selected.');
    header('Location: /rpo-portal/directory/manage.php');
    exit;
}

$db = get_db();
try {
    // Child rows (authors, agenda links, SDG links) cascade via FK ON DELETE CASCADE.
    $stmt = $db->prepare('DELETE FROM research_works WHERE id = ?');
    $stmt->execute([$id]);
    if (!$stmt->rowCount()) {
        flash('warning', 'That research work was already removed.');
    } else {
        log_activity('research_work_deleted', 'research_works', $id);
        flash('success', 'Research work deleted.');
    }
} catch (Throwable $e) {
    flash('error', 'Unable to delete the research work.');
}

header('Location: /rpo-portal/directory/manage.php');
exit;
