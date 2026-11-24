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
$stmt = $db->prepare("SELECT id, status FROM lab_bookings WHERE id = ? AND student_id = ?");
$stmt->execute([$booking_id, current_user_id()]);
$booking = $stmt->fetch();

if (!$booking || !in_array($booking['status'], ['pending', 'approved'], true)) {
    flash('error', 'This booking can no longer be cancelled.');
} else {
    $db->prepare("UPDATE lab_bookings SET status = 'cancelled' WHERE id = ?")->execute([$booking_id]);
    log_activity('booking_cancelled', 'lab_bookings', $booking_id);
    flash('success', 'Booking cancelled.');
}

header('Location: /rpo-portal/bookings/index.php');
exit;
