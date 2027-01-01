<?php
/**
 * RPO Portal — Cancel My Own Booking (student)
 * Students may cancel their own pending or approved bookings.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('student');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /rpo-portal/bookings/index.php');
    exit;
}

$booking_id = (int) ($_POST['booking_id'] ?? 0);

if (!csrf_is_valid('booking_cancel', $_POST['csrf_token'] ?? null)) {
    flash('error', 'Your form session expired. Please try again.');
    header('Location: /rpo-portal/bookings/index.php');
    exit;
}

$db = get_db();
try {
    $db->beginTransaction();
    $stmt = $db->prepare('SELECT id, status FROM lab_bookings WHERE id = ? AND student_id = ? FOR UPDATE');
    $stmt->execute([$booking_id, current_user_id()]);
    $booking = $stmt->fetch();

    if (!$booking || !in_array($booking['status'], ['pending', 'approved'], true)) {
        $db->rollBack();
        flash('error', 'This booking can no longer be cancelled.');
    } else {
        $upd = $db->prepare("UPDATE lab_bookings SET status = 'cancelled' WHERE id = ? AND student_id = ? AND status IN ('pending','approved')");
        $upd->execute([$booking_id, current_user_id()]);
        if ($upd->rowCount() !== 1) {
            $db->rollBack();
            flash('error', 'This booking was just updated and can no longer be cancelled.');
        } else {
            $db->commit();
            log_activity('booking_cancelled', 'lab_bookings', $booking_id);
            flash('success', 'Booking cancelled.');
        }
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('bookings/cancel.php failed: ' . $e->getMessage());
    flash('error', 'Could not cancel this booking. Please try again.');
}

header('Location: /rpo-portal/bookings/index.php');
exit;
