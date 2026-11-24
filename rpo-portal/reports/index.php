<?php
/**
 * RPO Portal — Reports Index
 * Available to Admin and Teacher.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charts.php';
require_role(['admin', 'super_admin', 'teacher']);

$page_title = 'Reports';
$active_nav = 'reports';

$db = get_db();

// Report 1: Submissions by status
$by_status = $db->query('
    SELECT status, COUNT(*) AS total
    FROM research_submissions
    GROUP BY status
')->fetchAll();

// Report 2: Submissions by category
$by_category = $db->query('
    SELECT category, COUNT(*) AS total
    FROM research_submissions
    GROUP BY category
')->fetchAll();

// Report 3: Submissions by adviser
$by_adviser = $db->query('
    SELECT u.full_name AS adviser, COUNT(rs.id) AS total
    FROM research_submissions rs
    LEFT JOIN users u ON u.id = rs.adviser_id
    GROUP BY rs.adviser_id, u.full_name
    ORDER BY total DESC
')->fetchAll();

// Report 4: Lab bookings by status
$bookings_by_status = $db->query('
    SELECT status, COUNT(*) AS total FROM lab_bookings GROUP BY status
')->fetchAll();

// Report 5: Research Directory works by College
$by_college = $db->query('
    SELECT COALESCE(c.name, "Unassigned") AS college, COUNT(rw.id) AS total
    FROM research_works rw
    LEFT JOIN colleges c ON c.id = rw.college_id
    GROUP BY rw.college_id, c.name
    ORDER BY total DESC
')->fetchAll();

// Report 6: SDG coverage across the Research Directory
$by_sdg = $db->query('
    SELECT CONCAT("SDG ", s.sdg_number, " — ", s.title) AS sdg, COUNT(ws.research_work_id) AS total
    FROM sdgs s
    LEFT JOIN research_work_sdgs ws ON ws.sdg_id = s.id
    GROUP BY s.id, s.sdg_number, s.title
    HAVING total > 0
    ORDER BY s.sdg_number
')->fetchAll();

// ── Derived summary metrics (no extra queries — reuse the sets above) ──
$submissions_total = array_sum(array_column($by_status, 'total'));
$bookings_total     = array_sum(array_column($bookings_by_status, 'total'));

$approved_like = 0;
foreach ($by_status as $row) {
    if (in_array($row['status'], ['approved', 'published'], true)) {
        $approved_like += (int) $row['total'];
    }
}
$approval_rate = $submissions_total > 0 ? round(($approved_like / $submissions_total) * 100) : 0;

$bookings_pending = 0;
foreach ($bookings_by_status as $row) {
    if ($row['status'] === 'pending') {
        $bookings_pending = (int) $row['total'];
    }
}

// ── Color maps (reuse the same design tokens as status badges) ──
$status_colors  = submission_status_colors();
$booking_colors = [
    'pending'   => 'var(--status-under-review)',
    'approved'  => 'var(--status-approved)',
    'rejected'  => 'var(--status-revisions)',
    'cancelled' => 'var(--color-text-muted)',
];
$palette = chart_palette();

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">Reports</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">Reports &amp; Analytics</h1>
  </div>
  <button type="button" class="btn btn-outline no-print" onclick="window.print()">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="vertical-align:-3px;margin-right:6px"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
    Print Report
  </button>
</div>

<div class="print-header">
  <img src="/rpo-portal/assets/images/logo.png" alt="" class="print-header__logo">
  <div>
    <h1>Reports &amp; Analytics</h1>
    <p>Generated <?= date('F j, Y \a\t g:i A') ?></p>
  </div>
</div>

<!-- Summary Stat Strip -->
<div class="card-grid reports-stats mb-3">
  <div class="stat-card stat-card__accent">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--maroon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>
      <span class="stat-card__value"><?= $submissions_total ?></span>
    </div>
    <div class="stat-card__label">Total Submissions</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 6L9 17l-5-5"/></svg></span>
      <span class="stat-card__value"><?= $approval_rate ?>%</span>
    </div>
    <div class="stat-card__label">Approval Rate</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--gold"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg></span>
      <span class="stat-card__value"><?= $bookings_total ?></span>
    </div>
    <div class="stat-card__label">Total Lab Bookings</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top">
      <span class="stat-card__icon stat-card__icon--cream"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
      <span class="stat-card__value"><?= $bookings_pending ?></span>
    </div>
    <div class="stat-card__label">Pending Bookings</div>
  </div>
</div>

<div class="card-grid card-grid--reports mb-3">

  <!-- Report 1: Submissions by Status -->
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Submissions by Status</h2>
      <span class="report-card__total"><?= $submissions_total ?> total</span>
    </div>
    <?php
    render_donut_chart(
        $by_status, 'status', 'total',
        fn($row) => $status_colors[$row['status']] ?? 'var(--color-text-muted)',
        fn($raw) => htmlspecialchars(ucwords(str_replace('_', ' ', $raw))),
        'Submissions'
    );
    ?>
  </div>

  <!-- Report 2: Submissions by Category -->
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Submissions by Category</h2>
      <span class="report-card__total"><?= $submissions_total ?> total</span>
    </div>
    <?php
    render_bar_list(
        $by_category, 'category', 'total',
        fn($row, $i) => $palette[$i % count($palette)],
        fn($raw) => htmlspecialchars(ucwords(str_replace('_', ' ', $raw)))
    );
    ?>
  </div>

  <!-- Report 3: Submissions by Adviser -->
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Submissions by Adviser</h2>
      <span class="report-card__total"><?= $submissions_total ?> total</span>
    </div>
    <?php
    render_bar_list(
        $by_adviser, 'adviser', 'total',
        fn($row, $i) => $palette[$i % count($palette)],
        fn($raw) => htmlspecialchars($raw ?: 'Unassigned')
    );
    ?>
  </div>

  <!-- Report 4: Lab Bookings by Status -->
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Lab Bookings by Status</h2>
      <span class="report-card__total"><?= $bookings_total ?> total</span>
    </div>
    <?php
    render_donut_chart(
        $bookings_by_status, 'status', 'total',
        fn($row) => $booking_colors[$row['status']] ?? 'var(--color-text-muted)',
        fn($raw) => htmlspecialchars(ucfirst($raw)),
        'Bookings'
    );
    ?>
  </div>

  <!-- Report 5: Research Directory by College -->
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Research by College</h2>
      <span class="report-card__total"><?= array_sum(array_column($by_college, 'total')) ?> total</span>
    </div>
    <?php
    render_bar_list(
        $by_college, 'college', 'total',
        fn($row, $i) => $palette[$i % count($palette)]
    );
    ?>
  </div>

  <!-- Report 6: SDG Coverage -->
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">SDG / Research Agenda Coverage</h2>
      <span class="report-card__total"><?= array_sum(array_column($by_sdg, 'total')) ?> mapped</span>
    </div>
    <?php
    render_bar_list(
        $by_sdg, 'sdg', 'total',
        fn($row, $i) => $palette[$i % count($palette)]
    );
    ?>
  </div>

</div>

<!-- Activity Log link for Admin -->
<?php if (in_array(current_role(), ['admin', 'super_admin'], true)): ?>
<div class="card no-print">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
      </span>
      <div>
        <h2 class="fw-semibold">Activity Log</h2>
        <p class="text-muted text-sm mt-1">Full audit trail of all system actions.</p>
      </div>
    </div>
    <a href="/rpo-portal/reports/activity-log.php" class="btn btn-outline btn-sm">View Log →</a>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
