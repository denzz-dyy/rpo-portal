<?php
/**
 * RPO Portal — FullCalendar JSON Event Feed
 * Approved and pending bookings for the visible date range.
 *
 * Privacy: students only see names/purposes for their OWN bookings; other
 * students' slots appear as "Reserved" so the calendar still shows what is
 * free without exposing who booked it. Staff see everything.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
if (!is_logged_in()) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo '[]';
    exit;
}

header('Content-Type: application/json');
header('Cache-Control: private, no-store');

// FullCalendar sends ISO datetimes ("2026-11-01T00:00:00+08:00"); keep just the date.
$clean = function (?string $v, string $fallback): string {
    $d = substr((string) $v, 0, 10);
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);
    return ($dt && $dt->format('Y-m-d') === $d) ? $d : $fallback;
};
$start = $clean($_GET['start'] ?? null, date('Y-m-01'));
$end   = $clean($_GET['end'] ?? null, date('Y-m-t'));

$is_student = current_role() === 'student';
$me         = current_user_id();

$stmt = get_db()->prepare('
    SELECT lb.id, lb.student_id, lb.booking_date, lb.time_start, lb.time_end, lb.room_label,
           lb.purpose, lb.status, lb.equipment_needed, lb.group_members,
           u.full_name AS student_name, a.full_name AS adviser_name
    FROM lab_bookings lb
    JOIN users u ON u.id = lb.student_id
    LEFT JOIN users a ON a.id = lb.adviser_id
    WHERE lb.status IN ("approved","pending")
      AND lb.booking_date BETWEEN ? AND ?
');
$stmt->execute([$start, $end]);

$events = [];
foreach ($stmt->fetchAll() as $r) {
    $mine    = (int) $r['student_id'] === $me;
    $visible = !$is_student || $mine;
    $label   = $visible ? $r['student_name'] : 'Reserved';
    $events[] = [
        'id'    => (string) $r['id'],
        'title' => $label,
        'start' => $r['booking_date'] . 'T' . $r['time_start'],
        'end'   => $r['booking_date'] . 'T' . $r['time_end'],
        'classNames' => ['cal-ev', 'cal-ev--' . $r['status'], $mine && $is_student ? 'cal-ev--mine' : ($visible ? '' : 'cal-ev--other')],
        'extendedProps' => [
            'status'    => $r['status'],
            'mine'      => $mine,
            'visible'   => $visible,
            'student'   => $visible ? $r['student_name'] : null,
            'purpose'   => $visible ? $r['purpose'] : null,
            'adviser'   => $visible ? $r['adviser_name'] : null,
            'equipment' => $visible ? $r['equipment_needed'] : null,
            'members'   => $visible ? $r['group_members'] : null,
            'room'      => $r['room_label'],
            'date'      => date('l, F j, Y', strtotime($r['booking_date'])),
            'time'      => date('g:i A', strtotime($r['time_start'])) . ' – ' . date('g:i A', strtotime($r['time_end'])),
        ],
    ];
}
echo json_encode($events, JSON_UNESCAPED_UNICODE);
