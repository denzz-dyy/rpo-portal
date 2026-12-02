<?php
/**
 * RPO Portal — Protected submission document download.
 *
 * Research manuscripts are confidential until published, so the uploads
 * folder is closed to direct web access and files are streamed from here
 * after a permission check:
 *   - students: only their own submissions
 *   - teachers / admins / super admins: any submission
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$id   = (int) ($_GET['id'] ?? 0);
$role = current_role();

$stmt = get_db()->prepare('SELECT id, student_id, title, file_path FROM research_submissions WHERE id = ?');
$stmt->execute([$id]);
$sub = $stmt->fetch();

$allowed = $sub && (
    in_array($role, ['admin', 'super_admin', 'teacher'], true)
    || ($role === 'student' && (int) $sub['student_id'] === current_user_id())
);

$path = ($allowed && $sub['file_path'])
    ? __DIR__ . '/../uploads/submissions/' . basename($sub['file_path'])
    : '';

if (!$allowed || $path === '' || !is_file($path)) {
    http_response_code(404);
    flash('error', 'That document is not available.');
    header('Location: /rpo-portal/submissions/index.php');
    exit;
}

$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = $ext === 'pdf'
    ? 'application/pdf'
    : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

// Friendly download name, e.g. "My-Thesis-Title.pdf"
$slug = trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $sub['title']), '-');
$name = ($slug !== '' ? substr($slug, 0, 80) : 'submission-' . $id) . '.' . $ext;

// PDFs may be previewed in the browser tab; everything else downloads.
$inline = $ext === 'pdf' && ($_GET['mode'] ?? '') === 'preview';

log_activity('submission_downloaded', 'research_submissions', $id);

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;
