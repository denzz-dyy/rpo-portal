<?php
/**
 * RPO Portal — Update Submission Status
 * Admin & Teacher only. Follows the status workflow:
 * submitted -> under_review -> (revisions_needed <-> under_review) -> approved -> published
 * Any active status -> rejected (admin override, reversible only by admin).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin', 'teacher']);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) {
    header('Location: /rpo-portal/submissions/index.php');
    exit;
}

$db   = get_db();
$stmt = $db->prepare('SELECT * FROM research_submissions WHERE id = ?');
$stmt->execute([$id]);
$sub = $stmt->fetch();
if (!$sub) { http_response_code(404); die('Submission not found.'); }

// Permitted transitions per the status workflow.
$transitions = [
    'submitted'        => ['under_review'],
    'under_review'     => ['revisions_needed', 'approved'],
    'revisions_needed' => ['under_review'],
    'approved'         => ['published'],
];
// Admin override: any active status can move straight to rejected.
$role = current_role();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('submission_status', '/rpo-portal/submissions/update-status.php?id=' . $id);

    $new_status = trim($_POST['status'] ?? '');
    $remarks    = trim($_POST['remarks'] ?? '');

    $allowed = $transitions[$sub['status']] ?? [];
    if (in_array($role, ['admin', 'super_admin'], true)) {
        $allowed[] = 'rejected';
    }

    if (!in_array($new_status, $allowed, true)) {
        $errors[] = 'That status change is not permitted from the current status.';
    }
    if (in_array($new_status, ['revisions_needed', 'rejected'], true) && $remarks === '') {
        $errors[] = 'Remarks are required for this decision.';
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();
            // Re-check the current status inside the transaction so two reviewers
            // can't both apply a transition from the same stale status.
            $lock = $db->prepare('SELECT status FROM research_submissions WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            if ($lock->fetchColumn() !== $sub['status']) {
                $db->rollBack();
                flash('error', 'This submission was just updated by someone else. Please review its new status.');
                header('Location: /rpo-portal/submissions/update-status.php?id=' . $id);
                exit;
            }
            $db->prepare('UPDATE research_submissions SET status = ?, updated_at = NOW() WHERE id = ?')
               ->execute([$new_status, $id]);
            $db->prepare('
                INSERT INTO submission_status_history (submission_id, status, changed_by, remarks, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ')->execute([$id, $new_status, current_user_id(), $remarks ?: null]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('update-status.php failed: ' . $e->getMessage());
            flash('error', 'The status could not be updated. Nothing was changed — please try again.');
            header('Location: /rpo-portal/submissions/update-status.php?id=' . $id);
            exit;
        }

        log_activity('status_changed', 'research_submissions', $id);

        if ($new_status === 'approved') {
            notify_user(
                (int) $sub['student_id'],
                'Your submission is ready for pickup',
                '"' . $sub['title'] . '" has been approved. Please drop by the Research & Publication Office to pick up your document.',
                '/rpo-portal/submissions/view.php?id=' . $id
            );
        } elseif ($new_status === 'revisions_needed') {
            notify_user(
                (int) $sub['student_id'],
                'Submission Needs Revision',
                'Your research proposal "' . $sub['title'] . '" requires changes: ' . $remarks,
                '/rpo-portal/submissions/view.php?id=' . $id
            );
        } elseif ($new_status === 'rejected') {
            notify_user(
                (int) $sub['student_id'],
                'Submission Rejected',
                'Your research proposal "' . $sub['title'] . '" was rejected: ' . $remarks,
                '/rpo-portal/submissions/view.php?id=' . $id
            );
        } elseif ($new_status === 'under_review') {
            notify_user(
                (int) $sub['student_id'],
                'Submission Now Under Review',
                'Your research proposal "' . $sub['title'] . '" is now being reviewed by the RPO.',
                '/rpo-portal/submissions/view.php?id=' . $id
            );
        } elseif ($new_status === 'published') {
            notify_user(
                (int) $sub['student_id'],
                'Research Published',
                'Congratulations! "' . $sub['title'] . '" has been published to the Research Directory.',
                '/rpo-portal/directory/index.php'
            );
        }

        flash('success', 'Submission status updated to ' . ucwords(str_replace('_', ' ', $new_status)) . '.');
        header('Location: /rpo-portal/submissions/view.php?id=' . $id);
        exit;
    }
    foreach ($errors as $e) flash('error', $e);
}

$page_title = 'Update Status';
$active_nav = 'submissions';
$options    = $transitions[$sub['status']] ?? [];
if (in_array($role, ['admin', 'super_admin'], true)) $options[] = 'rejected';
$options = array_unique($options);

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Update Status</h1>
    <p class="page-subtitle"><?= htmlspecialchars($sub['title']) ?></p>
  </div>
  <a href="/rpo-portal/submissions/view.php?id=<?= $id ?>" class="btn btn-outline">← Back</a>
</div>

<div class="card">
  <p class="text-sm mb-2">
    Current status:
    <span class="badge badge-<?= htmlspecialchars(str_replace('_', '-', $sub['status'])) ?>">
      <?= htmlspecialchars(ucwords(str_replace('_', ' ', $sub['status']))) ?>
    </span>
  </p>

  <?php if (empty($options)): ?>
    <p class="text-muted text-sm">No further status changes are available for this submission.</p>
  <?php else: ?>
  <form method="POST" data-validate>
    <?= csrf_field('submission_status') ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-group">
      <label for="status">New Status <span class="required">*</span></label>
      <select id="status" name="status" required>
        <option value="">— Select —</option>
        <?php foreach ($options as $opt): ?>
          <option value="<?= htmlspecialchars($opt) ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $opt))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="remarks">Remarks (required for Revisions Needed / Rejected)</label>
      <textarea id="remarks" name="remarks" rows="3"></textarea>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Update Status</button>
      <a href="/rpo-portal/submissions/view.php?id=<?= $id ?>" class="btn btn-outline">Cancel</a>
    </div>
  </form>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
