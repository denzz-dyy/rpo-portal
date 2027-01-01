<?php
/**
 * RPO Portal — Booking Administration (Admin & Teacher)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charts.php';
require_role(['admin', 'super_admin', 'teacher']);

$page_title = 'Manage Bookings';
$active_nav = 'bookings';

// Handle approve / reject / cancel
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('booking_admin', '/rpo-portal/bookings/admin.php');

    $booking_id = (int) ($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';
    $reason     = trim($_POST['reason'] ?? '');
    $verbs      = ['approve' => ['approved', 'approved'], 'reject' => ['rejected', 'rejected'], 'cancel' => ['cancelled', 'cancelled']];

    if (!$booking_id || !isset($verbs[$action])) {
        flash('error', 'That request was not understood.');
    } elseif ($action === 'reject' && $reason === '') {
        flash('error', 'Please provide a reason for rejecting this booking.');
    } else {
        $db = get_db();
        $lock_name = null;
        try {
            // Peek booking date/room so concurrent decisions on the same slot
            // serialize on a single advisory lock before opening the transaction.
            // This prevents two overlapping pending bookings from both reading
            // zero approved conflicts under REPEATABLE READ, and avoids deadlocks.
            $peek = $db->prepare('SELECT booking_date, room_label FROM lab_bookings WHERE id = ?');
            $peek->execute([$booking_id]);
            $meta = $peek->fetch();
            if (!$meta) {
                throw new RuntimeException('Booking not found.');
            }

            $lock_name = 'rpo_lab_' . $meta['booking_date'] . '_' . substr(md5((string) $meta['room_label']), 0, 12);
            $lockStmt  = $db->prepare('SELECT GET_LOCK(?, 10)');
            $lockStmt->execute([$lock_name]);
            if ((int) $lockStmt->fetchColumn() !== 1) {
                $lock_name = null;
                throw new RuntimeException('Another reviewer is currently updating this time slot. Please try again.');
            }

            $db->beginTransaction();

            // Lock the target row so two reviewers can't decide the same booking at once.
            $row = $db->prepare('SELECT * FROM lab_bookings WHERE id = ? FOR UPDATE');
            $row->execute([$booking_id]);
            $b = $row->fetch();

            $valid_from = ['approve' => ['pending'], 'reject' => ['pending'], 'cancel' => ['approved']];
            if (!$b) {
                throw new RuntimeException('Booking not found.');
            }
            if ($b['booking_date'] !== $meta['booking_date'] || (string) $b['room_label'] !== (string) $meta['room_label']) {
                throw new RuntimeException('This booking was just rescheduled. Please refresh and try again.');
            }
            if (!in_array($b['status'], $valid_from[$action], true)) {
                throw new RuntimeException('This booking is already ' . $b['status'] . ' — refresh to see its current state.');
            }
            if ($action === 'approve') {
                $conflict = $db->prepare('
                    SELECT id FROM lab_bookings
                    WHERE booking_date = ? AND room_label = ? AND status = "approved" AND id != ?
                      AND NOT (time_end <= ? OR time_start >= ?)
                    LIMIT 1 FOR UPDATE
                ');
                $conflict->execute([$b['booking_date'], $b['room_label'], $booking_id, $b['time_start'], $b['time_end']]);
                if ($conflict->fetch()) {
                    throw new RuntimeException('Cannot approve: that time slot conflicts with another approved booking.');
                }
            }

            $new_status = $verbs[$action][0];
            $db->prepare('UPDATE lab_bookings SET status = ?, approved_by = ?, approved_at = NOW(), decision_reason = ? WHERE id = ?')
               ->execute([$new_status, current_user_id(), $reason ?: null, $booking_id]);
            $db->commit();

            // Release the slot lock only AFTER commit so the next waiter sees the committed row.
            $relStmt = $db->prepare('SELECT RELEASE_LOCK(?)');
            $relStmt->execute([$lock_name]);
            $lock_name = null;

            log_activity('booking_' . $new_status, 'lab_bookings', $booking_id);

            $when = date('M j, Y', strtotime($b['booking_date']));
            $slot = substr($b['time_start'], 0, 5) . '–' . substr($b['time_end'], 0, 5);
            if ($new_status === 'approved') {
                notify_user((int) $b['student_id'], 'Lab Booking Approved',
                    "Your booking for $when ($slot, \"{$b['purpose']}\") has been approved.", '/rpo-portal/bookings/index.php');
            } elseif ($new_status === 'rejected') {
                notify_user((int) $b['student_id'], 'Lab Booking Rejected',
                    "Your booking request for $when ($slot) was rejected: $reason", '/rpo-portal/bookings/index.php');
            } else {
                notify_user((int) $b['student_id'], 'Lab Booking Cancelled',
                    "Your approved booking for $when ($slot) was cancelled by the office." . ($reason ? " Reason: $reason" : ''), '/rpo-portal/bookings/index.php');
            }
            flash('success', 'Booking ' . $verbs[$action][1] . ' successfully.');
        } catch (RuntimeException $e) {
            if ($db->inTransaction()) $db->rollBack();
            flash('error', $e->getMessage());
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('bookings/admin.php failed: ' . $e->getMessage());
            flash('error', 'The booking could not be updated. Nothing was changed — please try again.');
        } finally {
            if ($lock_name !== null) {
                try {
                    $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock_name]);
                } catch (Throwable $ignore) {
                    error_log('bookings/admin.php RELEASE_LOCK failed: ' . $ignore->getMessage());
                }
            }
        }
    }
    header('Location: /rpo-portal/bookings/admin.php');
    exit;
}

$bookings = get_db()->query('
    SELECT lb.*, u.full_name AS student_name, a.full_name AS adviser_name,
           (lb.status = "pending" AND EXISTS (
               SELECT 1 FROM lab_bookings x
               WHERE x.status = "approved" AND x.booking_date = lb.booking_date
                 AND x.room_label = lb.room_label AND x.id != lb.id
                 AND NOT (x.time_end <= lb.time_start OR x.time_start >= lb.time_end)
           )) AS has_conflict
    FROM lab_bookings lb
    JOIN users u ON u.id = lb.student_id
    LEFT JOIN users a ON a.id = lb.adviser_id
    ORDER BY (lb.status = "pending") DESC, lb.booking_date DESC, lb.time_start DESC
')->fetchAll();
$pending_count = count(array_filter($bookings, fn($x) => $x['status'] === 'pending'));

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Manage Bookings</h1>
    <p class="page-subtitle">Approve, reject, or cancel lab booking requests.
      <?php if ($pending_count): ?><strong><?= $pending_count ?> pending</strong> — shown first.<?php endif; ?></p>
  </div>
  <a href="/rpo-portal/bookings/index.php" class="btn btn-outline">← Calendar</a>
</div>

<div class="card">
  <div class="filter-bar mb-2">
    <input type="search" id="live-search" placeholder="Search by student or purpose…">
    <select data-filter="status">
      <option value="">All Statuses</option>
      <option value="pending">Pending</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
      <option value="cancelled">Cancelled</option>
    </select>
  </div>

  <div class="table-wrapper">
    <table>
      <thead>
        <tr>
          <th>Student</th><th>Date</th><th>Time</th><th>Purpose</th>
          <th>Adviser</th><th>Status</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($bookings)): ?>
        <tr id="table-empty"><td colspan="7">
          <div class="empty-state"><h3>No bookings yet</h3></div>
        </td></tr>
        <?php else: ?>
          <?php foreach ($bookings as $b): ?>
          <tr data-search="<?= htmlspecialchars($b['student_name'].' '.$b['purpose']) ?>"
              data-filters='<?= json_encode(['status'=>$b['status']]) ?>'>
            <td><?= htmlspecialchars($b['student_name']) ?></td>
            <td><?= htmlspecialchars($b['booking_date']) ?></td>
            <td class="text-sm"><?= htmlspecialchars(substr($b['time_start'],0,5).' – '.substr($b['time_end'],0,5)) ?></td>
            <td><?= htmlspecialchars($b['purpose']) ?></td>
            <td class="text-sm"><?= htmlspecialchars($b['adviser_name'] ?? '—') ?></td>
            <td>
              <span class="badge badge-<?= htmlspecialchars($b['status']) ?>">
                <?= htmlspecialchars(ucfirst($b['status'])) ?>
              </span>
              <?php if (!empty($b['has_conflict'])): ?>
                <div class="text-xs mt-1" style="color:var(--color-danger,#b3261e)">⚠ Overlaps an approved booking</div>
              <?php endif; ?>
              <?php if (!empty($b['decision_reason'])): ?>
                <div class="text-xs text-muted mt-1"><?= htmlspecialchars($b['decision_reason']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($b['status'] === 'pending'): ?>
              <div class="table-actions">
                <form method="POST" style="display:inline">
                  <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('booking_admin')) ?>">
                  <button class="btn btn-accent btn-sm" <?= !empty($b['has_conflict']) ? 'disabled title="Overlaps an approved booking"' : '' ?>>Approve</button>
                </form>
                <form method="POST" style="display:inline" data-reject-form>
                  <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                  <input type="hidden" name="action" value="reject">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('booking_admin')) ?>">
                  <button type="button" class="btn btn-danger btn-sm" data-reject-trigger>Reject</button>
                </form>
              </div>
              <?php elseif ($b['status'] === 'approved'): ?>
              <form method="POST">
                <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('booking_admin')) ?>">
                <button class="btn btn-outline btn-sm"
                        data-confirm="Cancel this approved booking?">Cancel</button>
              </form>
              <?php else: ?>
                <span class="text-muted text-xs">—</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<dialog class="rpo-dialog" id="reject-dialog" aria-labelledby="reject-title">
  <form method="dialog" id="reject-dialog-form">
    <div class="rpo-dialog__header">
      <h2 id="reject-title" class="fw-semibold">Reject booking</h2>
      <button type="button" class="rpo-dialog__close" data-dialog-close aria-label="Close">&times;</button>
    </div>
    <div class="rpo-dialog__body">
      <p class="text-sm text-muted mb-2" id="reject-summary"></p>
      <label for="reject-reason" class="fw-semibold text-sm">Reason (shown to the student) <span class="required">*</span></label>
      <textarea id="reject-reason" rows="3" maxlength="500" required style="width:100%;margin-top:6px"></textarea>
    </div>
    <div class="rpo-dialog__footer">
      <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-danger" value="confirm">Reject booking</button>
    </div>
  </form>
</dialog>
<script>
(function () {
  const dlg = document.getElementById('reject-dialog');
  const reason = document.getElementById('reject-reason');
  const summary = document.getElementById('reject-summary');
  let targetForm = null;
  document.querySelectorAll('[data-reject-trigger]').forEach(btn => {
    btn.addEventListener('click', () => {
      targetForm = btn.closest('[data-reject-form]');
      const row = btn.closest('tr');
      summary.textContent = row ? row.children[0].textContent.trim() + ' · ' + row.children[1].textContent.trim() + ' · ' + row.children[2].textContent.trim() : '';
      reason.value = '';
      dlg.showModal();
      reason.focus();
    });
  });
  dlg.querySelectorAll('[data-dialog-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
  document.getElementById('reject-dialog-form').addEventListener('submit', (e) => {
    e.preventDefault();
    const text = reason.value.trim();
    if (!text || !targetForm) { reason.focus(); return; }
    const input = document.createElement('input');
    input.type = 'hidden'; input.name = 'reason'; input.value = text;
    targetForm.appendChild(input);
    dlg.close();
    targetForm.submit();
  });
})();
</script>
