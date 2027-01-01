<?php
/**
 * RPO Portal — Post a review comment (recorded as a status-history entry
 * with the same status, i.e. a remark without a status change).
 * Admin & Teacher only.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin', 'teacher']);

$submission_id = (int) ($_POST['submission_id'] ?? 0);
$comment       = trim($_POST['comment'] ?? '');

if (!csrf_is_valid('submission_comment', $_POST['csrf_token'] ?? null)) {
    flash('error', 'Your form session expired. Please try again.');
} elseif ($submission_id && $comment !== '') {
    try {
        $db   = get_db();
        $stmt = $db->prepare('SELECT status FROM research_submissions WHERE id = ?');
        $stmt->execute([$submission_id]);
        $sub = $stmt->fetch();

        if ($sub) {
            $db->prepare('
                INSERT INTO submission_status_history (submission_id, status, changed_by, remarks, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ')->execute([$submission_id, $sub['status'], current_user_id(), $comment]);

            log_activity('comment_added', 'research_submissions', $submission_id);
            flash('success', 'Comment posted.');
        } else {
            flash('error', 'Submission not found.');
        }
    } catch (Throwable $e) {
        error_log('submissions/comment.php failed: ' . $e->getMessage());
        flash('error', 'Could not post your comment. Please try again.');
    }
} else {
    flash('error', 'Comment text is required.');
}

header('Location: /rpo-portal/submissions/view.php?id=' . $submission_id);
exit;
