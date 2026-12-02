<?php
/**
 * RPO Portal — Reports Index
 * Available to Admin and Teacher.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charts.php';
require_once __DIR__ . '/../includes/report-data.php';
require_role(['admin', 'super_admin', 'teacher']);

$page_title = 'Reports';
$active_nav = 'reports';

$db = get_db();

// Date range: a quick preset (?range=30|month|year|all) or custom ?from=&to=
[$range_from, $range_to] = report_resolve_range($_GET);
$range_label  = report_range_label($range_from, $range_to);
$active_range = (string) ($_GET['range'] ?? (($range_from || $range_to) ? 'custom' : 'all'));
$export_qs    = http_build_query(array_filter(['from' => $range_from, 'to' => $range_to]));

try {
    $datasets = report_datasets($db, $range_from, $range_to);
} catch (Throwable $e) {
    error_log('reports/index.php: ' . $e->getMessage());
    flash('error', 'Some report data could not be loaded. Please try again.');
    $datasets = [];
}
$by_status          = $datasets['by_status']['rows']          ?? [];
$by_category        = $datasets['by_category']['rows']        ?? [];
$by_adviser         = $datasets['by_adviser']['rows']         ?? [];
$bookings_by_status = $datasets['bookings_by_status']['rows'] ?? [];
$by_college         = $datasets['by_college']['rows']         ?? [];
$by_sdg             = $datasets['by_sdg']['rows']             ?? [];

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
    <p class="page-subtitle">Showing: <strong><?= htmlspecialchars($range_label) ?></strong></p>
  </div>
  <div class="d-flex gap-2 flex-wrap no-print">
    <a class="btn btn-outline" href="/rpo-portal/reports/export.php?format=xlsx<?= $export_qs ? '&amp;' . htmlspecialchars($export_qs) : '' ?>">⬇ Excel (.xlsx)</a>
    <a class="btn btn-outline" href="/rpo-portal/reports/export.php?format=csv&amp;dataset=detail_submissions<?= $export_qs ? '&amp;' . htmlspecialchars($export_qs) : '' ?>">⬇ CSV</a>
    <button type="button" class="btn btn-primary" onclick="window.print()" title="Choose &quot;Save as PDF&quot; in the print dialog">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="vertical-align:-3px;margin-right:6px"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
      Print / Save as PDF
    </button>
  </div>
</div>

<!-- Date range filter -->
<div class="card mb-3 no-print">
  <form method="GET" class="filter-bar" id="report-filter">
    <div class="d-flex gap-1 flex-wrap" role="group" aria-label="Quick date ranges">
      <?php foreach (['30' => 'Last 30 days', 'month' => 'This month', 'year' => 'This year', 'all' => 'All time'] as $key => $label): ?>
        <a class="btn btn-sm <?= $active_range === $key ? 'btn-primary' : 'btn-outline' ?>"
           href="/rpo-portal/reports/index.php?range=<?= $key ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
    <div class="form-group" style="margin:0">
      <label for="from">From</label>
      <input type="date" id="from" name="from" value="<?= htmlspecialchars((string) $range_from) ?>" max="<?= date('Y-m-d') ?>">
    </div>
    <div class="form-group" style="margin:0">
      <label for="to">To</label>
      <input type="date" id="to" name="to" value="<?= htmlspecialchars((string) $range_to) ?>" max="<?= date('Y-m-d') ?>">
    </div>
    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
  </form>
  <p class="text-xs text-muted mt-1">Submissions use the date submitted, lab bookings the booking date, and the Research Directory the research date.</p>
</div>

<div class="print-header">
  <img src="/rpo-portal/assets/images/logo.png" alt="" class="print-header__logo">
  <div>
    <h1>Reports &amp; Analytics</h1>
    <p><?= htmlspecialchars($range_label) ?> · Generated <?= date('F j, Y \a\t g:i A') ?></p>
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
