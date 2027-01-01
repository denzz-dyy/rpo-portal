<?php
/**
 * RPO Portal — Add / update a submission's DOI.
 * Admin & Teacher can set the DOI on any submission; a student can set it
 * on their own submission (typically once it has been published elsewhere
 * and assigned a DOI).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$id   = (int) ($_POST['submission_id'] ?? 0);
$role = current_role();

if (!$id) {
    header('Location: /rpo-portal/submissions/index.php');
    exit;
}

$db   = get_db();
$stmt = $db->prepare('SELECT id, student_id FROM research_submissions WHERE id = ?');
$stmt->execute([$id]);
$sub = $stmt->fetch();

if (!$sub) { http_response_code(404); die('Submission not found.'); }

$can_edit_doi = in_array($role, ['admin', 'teacher'], true)
    || ($role === 'student' && (int) $sub['student_id'] === current_user_id());

if (!$can_edit_doi) {
    flash('error', 'You do not have permission to update this submission\'s DOI.');
    header('Location: /rpo-portal/submissions/view.php?id=' . $id);
    exit;
}

if (!csrf_is_valid('submission_doi', $_POST['csrf_token'] ?? null)) {
    flash('error', 'Your form session expired. Please try again.');
    header('Location: /rpo-portal/submissions/view.php?id=' . $id);
    exit;
}

$doi = trim($_POST['doi'] ?? '');

// Accept a bare DOI (10.xxxx/xxxx) or a full doi.org link; normalize to a
// full https://doi.org/ link so it's always clickable on the view page.
if ($doi !== '') {
    if (preg_match('~^10\.\d{4,9}/\S+$~', $doi)) {
        $doi = 'https://doi.org/' . $doi;
    }
    if (!filter_var($doi, FILTER_VALIDATE_URL)) {
        flash('error', 'Enter a valid DOI (e.g. 10.64935/mm6fqa73) or a full https://doi.org/... link.');
        header('Location: /rpo-portal/submissions/view.php?id=' . $id);
        exit;
    }
}

try {
    $db->prepare('UPDATE research_submissions SET doi = ?, updated_at = NOW() WHERE id = ?')
       ->execute([$doi !== '' ? $doi : null, $id]);

    log_activity('doi_updated', 'research_submissions', $id);
    flash('success', $doi !== '' ? 'DOI saved.' : 'DOI removed.');
} catch (Throwable $e) {
    error_log('submissions/update-doi.php failed: ' . $e->getMessage());
    flash('error', 'Could not save the DOI. Please try again.');
}

header('Location: /rpo-portal/submissions/view.php?id=' . $id);
exit;
