<?php
/**
 * RPO Portal — Research Lab Booking Calendar
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charts.php';
require_auth();

$page_title = 'Lab Booking Calendar';
$active_nav = 'bookings';
$role       = current_role();

// Handle booking request submission (students)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'student') {
    csrf_require('booking_create', '/rpo-portal/bookings/index.php');
    $date       = trim($_POST['booking_date']  ?? '');
    $time_start = trim($_POST['time_start']    ?? '');
    $time_end   = trim($_POST['time_end']      ?? '');
    $purpose    = trim($_POST['purpose']       ?? '');
    $members    = trim($_POST['group_members'] ?? '');
    $equipment  = trim($_POST['equipment_needed'] ?? '');
    $room       = trim($_POST['room_label']    ?? '') ?: 'Research Lab 1';
    $adviser_id = (int)($_POST['adviser_id']   ?? 0);

    $b_errors = [];
    if (!$date)       $b_errors[] = 'Booking date is required.';
    if (!$time_start) $b_errors[] = 'Start time is required.';
    if (!$time_end)   $b_errors[] = 'End time is required.';
    if (!$purpose)    $b_errors[] = 'Purpose is required.';
    if (strlen($purpose) > 500) $b_errors[] = 'Purpose must be 500 characters or fewer.';

    // Date: real calendar date, today or later, on a lab-open weekday.
    $dateObj = $date ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    if ($date && (!$dateObj || $dateObj->format('Y-m-d') !== $date)) {
        $b_errors[] = 'Please choose a valid booking date.';
    } elseif ($dateObj) {
        if ($date < date('Y-m-d')) {
            $b_errors[] = 'You cannot book a date that has already passed.';
        } elseif (!in_array((int) $dateObj->format('N'), LAB_OPEN_WEEKDAYS, true)) {
            $b_errors[] = 'The laboratory is open Monday to Friday only.';
        }
    }

    // Time: valid HH:MM, end after start, inside opening hours, within the per-booking limit.
    $validTime = fn($t) => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
    if ($time_start && $time_end) {
        if (!$validTime($time_start) || !$validTime($time_end)) {
            $b_errors[] = 'Please enter valid start and end times.';
        } elseif ($time_end <= $time_start) {
            $b_errors[] = 'End time must be after start time.';
        } else {
            if ($time_start < LAB_OPEN_TIME || $time_end > LAB_CLOSE_TIME) {
                $b_errors[] = 'Bookings must fall within lab hours (' . date('g:i A', strtotime(LAB_OPEN_TIME)) . ' – ' . date('g:i A', strtotime(LAB_CLOSE_TIME)) . ').';
            }
            $mins = (strtotime("1970-01-01 $time_end") - strtotime("1970-01-01 $time_start")) / 60;
            if ($mins > LAB_MAX_HOURS * 60) {
                $b_errors[] = 'A single booking can be at most ' . LAB_MAX_HOURS . ' hours.';
            }
        }
    }

    if (empty($b_errors)) {
        $db = get_db();
        $conflict = $db->prepare('
            SELECT id FROM lab_bookings
            WHERE booking_date = ?
              AND room_label = ?
              AND status = "approved"
              AND NOT (time_end <= ? OR time_start >= ?)
        ');
        $conflict->execute([$date, $room, $time_start, $time_end]);
        $own = $db->prepare('
            SELECT id FROM lab_bookings
            WHERE student_id = ? AND booking_date = ? AND status IN ("pending","approved")
              AND NOT (time_end <= ? OR time_start >= ?)
        ');
        $own->execute([current_user_id(), $date, $time_start, $time_end]);
        if ($conflict->fetch()) {
            $b_errors[] = 'That time slot is already booked. Please choose another.';
        } elseif ($own->fetch()) {
            $b_errors[] = 'You already have a pending or approved booking that overlaps this time.';
        } else {
            try {
                $db->prepare('INSERT INTO lab_bookings
                    (student_id, booking_date, time_start, time_end, purpose,
                     room_label, group_members, equipment_needed, adviser_id, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "pending", NOW())
                ')->execute([current_user_id(), $date, $time_start, $time_end,
                             $purpose, $room, $members, $equipment ?: null, $adviser_id ?: null]);
                log_activity('booking_requested', 'lab_bookings', (int) $db->lastInsertId());
                flash('success', 'Booking request submitted! Awaiting approval.');
                header('Location: /rpo-portal/bookings/index.php');
                exit;
            } catch (Throwable $e) {
                error_log('bookings/index.php insert failed: ' . $e->getMessage());
                $b_errors[] = 'Your request could not be saved. Please try again.';
            }
        }
    }
    foreach ($b_errors as $e) flash('error', $e);
}

$advisers = get_db()->query("SELECT id, full_name FROM users WHERE role='teacher' AND is_active=1")
            ->fetchAll();

// Laboratory usage summary (period filter: month | 30 | year | all)
$usage = lab_usage_summary(get_db(), (string) ($_GET['period'] ?? 'month'));
$usage_periods = ['month' => 'This month', '30' => 'Last 30 days', 'year' => 'This year', 'all' => 'All time'];

$my_bookings = [];
if ($role === 'student') {
    $stmt = get_db()->prepare('
        SELECT * FROM lab_bookings WHERE student_id = ?
        ORDER BY booking_date DESC, time_start DESC
    ');
    $stmt->execute([current_user_id()]);
    $my_bookings = $stmt->fetchAll();
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">Lab Bookings</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">Research Lab Booking</h1>
  </div>
  <?php if (in_array($role, ['admin', 'super_admin'], true)): ?>
    <a href="/rpo-portal/bookings/admin.php" class="btn btn-primary">Manage Bookings</a>
  <?php endif; ?>
</div>

<!-- FullCalendar -->
<div class="card mb-3">
  <div class="cal-legend no-print" aria-label="Calendar legend">
    <span><i class="cal-dot cal-dot--approved"></i> Approved</span>
    <span><i class="cal-dot cal-dot--pending"></i> Pending approval</span>
    <?php if ($role === 'student'): ?><span><i class="cal-dot cal-dot--other"></i> Reserved by others</span><?php endif; ?>
    <span class="cal-legend__hint">Lab hours: <?= date('g:i A', strtotime(LAB_OPEN_TIME)) ?>–<?= date('g:i A', strtotime(LAB_CLOSE_TIME)) ?>, Mon–Fri<?= $role === 'student' ? ' · tap a date to start a request' : '' ?></span>
  </div>
  <div id="booking-calendar" data-role="<?= htmlspecialchars($role) ?>"></div>
</div>

<!-- Booking details dialog -->
<dialog class="rpo-dialog" id="booking-modal" aria-labelledby="booking-modal-title">
  <div class="rpo-dialog__header">
    <h2 id="booking-modal-title" class="fw-semibold">Booking details</h2>
    <button type="button" class="rpo-dialog__close" data-dialog-close aria-label="Close">&times;</button>
  </div>
  <div class="rpo-dialog__body" id="booking-modal-body"></div>
  <div class="rpo-dialog__footer">
    <button type="button" class="btn btn-outline" data-dialog-close>Close</button>
  </div>
</dialog>

<!-- Laboratory Usage Summary -->
<div class="usage-header" id="usage-summary">
  <div>
    <h2 class="usage-header__title">Laboratory Usage Summary</h2>
    <p class="page-subtitle">How much Research Lab 1 has been used &mdash; <?= htmlspecialchars($usage['label']) ?></p>
  </div>
  <form method="GET" action="#usage-summary" class="no-print">
    <select name="period" aria-label="Summary period" onchange="this.form.submit()">
      <?php foreach ($usage_periods as $key => $text): ?>
        <option value="<?= $key ?>" <?= $usage['period'] === (string) $key ? 'selected' : '' ?>><?= $text ?></option>
      <?php endforeach; ?>
    </select>
  </form>
</div>

<div class="card-grid reports-stats mb-3">
  <div class="stat-card stat-card__accent">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--maroon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
      <span class="stat-card__value"><?= htmlspecialchars(fmt_hours($usage['used_hours'])) ?></span>
    </div>
    <div class="stat-card__label">Lab Hours Used</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 6L9 17l-5-5"/></svg></span>
      <span class="stat-card__value"><?= (int) $usage['used_bookings'] ?></span>
    </div>
    <div class="stat-card__label">Approved Bookings Held</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--gold"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/></svg></span>
      <span class="d-flex align-center">
        <?= render_utilization_gauge((float)$usage['utilization']) ?>
        <span class="stat-card__value"><?= (int) $usage['utilization'] ?>%</span>
      </span>
    </div>
    <div class="stat-card__label">Utilization Rate</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--cream"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg></span>
      <span class="stat-card__value"><?= (int) $usage['pending'] ?></span>
    </div>
    <div class="stat-card__label">Pending Requests</div>
  </div>
</div>

<div class="card-grid card-grid--reports mb-3">
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Bookings by Status</h2>
    </div>
    <?php
    $status_colors = booking_status_colors();
    render_donut_chart(
        $usage['by_status'], 'status', 'total',
        fn($row) => $status_colors[$row['status']] ?? 'var(--color-text-muted)',
        fn($raw) => htmlspecialchars(ucfirst($raw)),
        'Bookings'
    );
    ?>
    <div class="report-card__footer">
      <span><?= array_sum(array_column($usage['by_status'], 'total')) ?> total bookings</span>
      <span><?= htmlspecialchars($usage['label']) ?></span>
    </div>
  </div>

  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Hours Used by Month</h2>
    </div>
    <?php
    render_vertical_bar_chart(
        $usage['by_month'], 'label', 'hours',
        fn($row, $i) => 'var(--color-primary)',
        null, 'fmt_hours'
    );
    ?>
    <div class="report-card__footer">
      <span>Approved bookings only</span>
      <span>Last 6 months</span>
    </div>
  </div>

  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Busiest Days</h2>
    </div>
    <?php
    render_bar_list(
        $usage['by_weekday'], 'label', 'hours',
        fn($row, $i) => 'var(--color-accent)',
        null, 'fmt_hours', false
    );
    ?>
    <div class="report-card__footer">
      <span>Hours used per weekday</span>
      <span><?= htmlspecialchars($usage['label']) ?></span>
    </div>
  </div>

  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Usage by Adviser</h2>
    </div>
    <?php
    $palette = chart_palette();
    render_bar_list(
        $usage['by_adviser'], 'label', 'hours',
        fn($row, $i) => $palette[$i % count($palette)],
        null, 'fmt_hours'
    );
    ?>
    <div class="report-card__footer">
      <span>Top <?= count($usage['by_adviser']) ?> advisers by hours</span>
      <span><?= htmlspecialchars($usage['label']) ?></span>
    </div>
  </div>
</div>

<p class="text-muted text-xs mb-3">
  &ldquo;Used&rdquo; counts approved bookings dated today or earlier.
  Utilization = hours used &divide; available lab hours (<?= LAB_HOURS_PER_DAY ?> h/day, Monday&ndash;Friday)
  = <?= htmlspecialchars(fmt_hours((float) $usage['available_hours'])) ?> available this period.
</p>

<!-- Booking Request Form (students only) -->
<?php if ($role === 'student'): ?>
<div class="card" id="booking-form">
  <h2 class="fw-semibold mb-2">Request a Slot</h2>
  <form method="POST" data-validate>
    <?= csrf_field('booking_create') ?>
    <div class="form-row">
      <div class="form-group">
        <label for="booking_date">Date <span class="required">*</span></label>
        <input type="date" id="booking_date" name="booking_date" required
               min="<?= date('Y-m-d') ?>">
      </div>
      <div class="form-group">
        <label for="time_start">Start Time <span class="required">*</span></label>
        <input type="time" id="time_start" name="time_start" required min="<?= LAB_OPEN_TIME ?>" max="<?= LAB_CLOSE_TIME ?>" step="900">
      </div>
      <div class="form-group">
        <label for="time_end">End Time <span class="required">*</span></label>
        <input type="time" id="time_end" name="time_end" required min="<?= LAB_OPEN_TIME ?>" max="<?= LAB_CLOSE_TIME ?>" step="900">
      </div>
    </div>

    <div class="form-group">
      <label for="purpose">Purpose <span class="required">*</span></label>
      <input type="text" id="purpose" name="purpose" required
             placeholder="e.g. Capstone data collection, system testing">
    </div>

    <div class="form-group">
      <label for="group_members">Group Members</label>
      <input type="text" id="group_members" name="group_members"
             placeholder="List names of group members">
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="room_label">Room / Lab</label>
        <select id="room_label" name="room_label">
          <option value="Research Lab 1">Research Lab 1</option>
        </select>
      </div>
      <div class="form-group">
        <label for="equipment_needed">Equipment Needed</label>
        <input type="text" id="equipment_needed" name="equipment_needed"
               placeholder="e.g. Projector, extra monitors (optional)">
      </div>
    </div>

    <div class="form-group">
      <label for="adviser_id">Adviser / Subject</label>
      <select id="adviser_id" name="adviser_id">
        <option value="">— Select adviser (optional) —</option>
        <?php foreach ($advisers as $a): ?>
          <option value="<?= (int)$a['id'] ?>"><?= htmlspecialchars($a['full_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Submit Booking Request</button>
    </div>
  </form>
</div>

<!-- My Bookings -->
<div class="card mt-2">
  <h2 class="fw-semibold mb-2">My Bookings</h2>
  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>Date</th><th>Time</th><th>Duration</th><th>Room</th><th>Purpose</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($my_bookings)): ?>
        <tr><td colspan="7" class="text-muted text-sm empty-state">
          No bookings yet.
        </td></tr>
        <?php else: ?>
          <?php foreach ($my_bookings as $b):
            $startTs = strtotime($b['time_start']);
            $endTs   = strtotime($b['time_end']);
            $durationMins = max(0, round(($endTs - $startTs) / 60));
          ?>
          <tr>
            <td><?= htmlspecialchars($b['booking_date']) ?></td>
            <td class="text-sm"><?= htmlspecialchars(substr($b['time_start'],0,5).' – '.substr($b['time_end'],0,5)) ?></td>
            <td class="text-sm text-muted"><?= (int) ($durationMins / 60) ?>h <?= $durationMins % 60 ?>m</td>
            <td class="text-sm"><?= htmlspecialchars($b['room_label'] ?? 'Research Lab 1') ?></td>
            <td>
              <?= htmlspecialchars($b['purpose']) ?>
              <?php if (!empty($b['equipment_needed'])): ?>
                <div class="text-xs text-muted">Equipment: <?= htmlspecialchars($b['equipment_needed']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge badge-<?= htmlspecialchars($b['status']) ?>">
                <?= htmlspecialchars(ucfirst($b['status'])) ?>
              </span>
              <?php if (!empty($b['decision_reason'])): ?>
                <div class="text-xs text-muted mt-1"><?= htmlspecialchars($b['decision_reason']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?php if (in_array($b['status'], ['pending','approved'], true)): ?>
                <form method="POST" action="/rpo-portal/bookings/cancel.php" onsubmit="return confirm('Cancel this booking?');">
                  <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                  <?= csrf_field('booking_cancel') ?>
                  <button type="submit" class="btn btn-outline btn-sm">Cancel</button>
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
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
