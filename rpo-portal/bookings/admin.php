<?php
/**
 * RPO Portal — Booking Administration (Admin & Teacher)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin', 'teacher']);

$page_title = 'Manage Bookings';
$active_nav = 'bookings';

// Handle approve / reject / cancel
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';
    $reason     = trim($_POST['reason'] ?? '');
    $allowed    = ['approve','reject','cancel'];

    if (!csrf_is_valid('booking_admin', $_POST['csrf_token'] ?? null)) {
        flash('error', 'Your form session expired. Please try again.');
    } elseif ($action === 'reject' && $reason === '') {
        flash('error', 'Please provide a reason for rejecting this booking.');
        header('Location: /rpo-portal/bookings/admin.php');
        exit;
    } elseif ($booking_id && in_array($action, $allowed, true)) {
        $status_map = ['approve'=>'approved','reject'=>'rejected','cancel'=>'cancelled'];
        $new_status = $status_map[$action];

        $db = get_db();
        // Double-booking check before approving
        if ($action === 'approve') {
            $booking = $db->prepare('SELECT * FROM lab_bookings WHERE id=?');
            $booking->execute([$booking_id]);
            $b = $booking->fetch();
            if (!$b) {
                flash('error', 'Booking not found.');
                header('Location: /rpo-portal/bookings/admin.php');
                exit;
            }
            $conflict = $db->prepare('
                SELECT id FROM lab_bookings
                WHERE booking_date=? AND status="approved" AND id!=?
                  AND NOT (time_end <= ? OR time_start >= ?)
            ');
            $conflict->execute([$b['booking_date'],$booking_id,$b['time_start'],$b['time_end']]);
            if ($conflict->fetch()) {
                flash('error', 'Cannot approve: time slot conflict with another approved booking.');
                header('Location: /rpo-portal/bookings/admin.php');
                exit;
            }
        }

        $stmt = $db->prepare('SELECT student_id, purpose, booking_date FROM lab_bookings WHERE id=?');
        $stmt->execute([$booking_id]);
        $bookingRow = $stmt->fetch();

        $db->prepare('UPDATE lab_bookings SET status=?, approved_by=?, approved_at=NOW(), decision_reason=?
                      WHERE id=?')->execute([$new_status, current_user_id(), $reason ?: null, $booking_id]);

        log_activity('booking_' . $new_status, 'lab_bookings', $booking_id);

        if ($bookingRow) {
            if ($new_status === 'approved') {
                notify_user(
                    (int) $bookingRow['student_id'],
                    'Lab Booking Approved',
                    'Your booking for ' . date('M j, Y', strtotime($bookingRow['booking_date'])) . ' ("' . $bookingRow['purpose'] . '") has been approved.',
                    '/rpo-portal/bookings/index.php'
                );
            } elseif ($new_status === 'rejected') {
                notify_user(
                    (int) $bookingRow['student_id'],
                    'Lab Booking Rejected',
                    'Your booking request for ' . date('M j, Y', strtotime($bookingRow['booking_date'])) . ' was rejected: ' . $reason,
                    '/rpo-portal/bookings/index.php'
                );
            }
        }

        flash('success', 'Booking ' . $action . 'd successfully.');
        header('Location: /rpo-portal/bookings/admin.php');
        exit;
    }
}

$bookings = get_db()->query('
    SELECT lb.*, u.full_name AS student_name, a.full_name AS adviser_name
    FROM lab_bookings lb
    JOIN users u ON u.id = lb.student_id
    LEFT JOIN users a ON a.id = lb.adviser_id
    ORDER BY lb.booking_date DESC, lb.time_start DESC
')->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Manage Bookings</h1>
    <p class="page-subtitle">Approve, reject, or cancel lab booking requests.</p>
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
            <td class="text-sm"><?= htmlspecialchars($b['time_start'].' – '.$b['time_end']) ?></td>
            <td><?= htmlspecialchars($b['purpose']) ?></td>
            <td class="text-sm"><?= htmlspecialchars($b['adviser_name'] ?? '—') ?></td>
            <td>
              <span class="badge badge-<?= htmlspecialchars($b['status']) ?>">
                <?= htmlspecialchars(ucfirst($b['status'])) ?>
              </span>
            </td>
            <td>
              <?php if ($b['status'] === 'pending'): ?>
              <div class="table-actions">
                <form method="POST" style="display:inline">
                  <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('booking_admin')) ?>">
                  <button class="btn btn-accent btn-sm">Approve</button>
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

<script>
document.querySelectorAll('[data-reject-trigger]').forEach(btn => {
  btn.addEventListener('click', () => {
    const reason = prompt('Reason for rejecting this booking (shown to the student):');
    if (reason === null || reason.trim() === '') return;
    const form = btn.closest('[data-reject-form]');
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'reason';
    input.value = reason.trim();
    form.appendChild(input);
    form.submit();
  });
});
</script>
