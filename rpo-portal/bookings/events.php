<?php
/**
 * RPO Portal — FullCalendar JSON Event Feed
 * Returns approved (and optionally pending) bookings as JSON.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

header('Content-Type: application/json');

$db    = get_db();
$start = $_GET['start'] ?? date('Y-m-01');
$end   = $_GET['end']   ?? date('Y-m-t');
$stmt  = $db->prepare('
    SELECT lb.id, lb.booking_date, lb.time_start, lb.time_end,
           lb.purpose, lb.status, u.full_name AS student_name
    FROM lab_bookings lb
    JOIN users u ON u.id = lb.student_id
    WHERE lb.status IN ("approved","pending")
      AND lb.booking_date BETWEEN ? AND ?
');
$stmt->execute([$start, $end]);
$rows = $stmt->fetchAll();

$events = array_map(fn($r) => [
    'id'    => $r['id'],
    'title' => ($r['status'] === 'approved' ? '✓ ' : '⏳ ') . $r['student_name'],
    'start' => $r['booking_date'] . 'T' . $r['time_start'],
    'end'   => $r['booking_date'] . 'T' . $r['time_end'],
    'color' => $r['status'] === 'approved' ? '#2E7D32' : '#C07B00',
    'extendedProps' => ['purpose' => $r['purpose'], 'status' => $r['status']],
], $rows);

echo json_encode($events);
