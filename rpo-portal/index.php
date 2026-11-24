<?php
/**
 * RPO Portal — Dashboard (index)
 * Renders a different set of widgets depending on role:
 *   student — my submissions, pending actions, upcoming bookings
 *   teacher — reviews waiting for me, my advisees, recent activity
 *   admin   — office-wide statistics, workload, charts, activity feed
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/charts.php';
require_auth();

$page_title = 'Dashboard';
$active_nav = 'dashboard';
$role       = current_role();
$uid        = current_user_id();

$db = get_db();

$is_student = $role === 'student';
$is_teacher = $role === 'teacher';
$is_admin   = in_array($role, ['admin', 'super_admin'], true);

$scope_sql  = $is_student ? ' WHERE student_id = ?' : '';
$scope_args = $is_student ? [$uid] : [];

$stmt = $db->prepare("SELECT COUNT(*) FROM research_submissions{$scope_sql}");
$stmt->execute($scope_args);
$submissions_total = (int) $stmt->fetchColumn();

$pending_sql = "SELECT COUNT(*) FROM research_submissions
                WHERE status IN ('submitted','under_review')" .
                ($is_student ? ' AND student_id = ?' : '');
$stmt = $db->prepare($pending_sql);
$stmt->execute($scope_args);
$submissions_pending = (int) $stmt->fetchColumn();

$revisions_sql = "SELECT COUNT(*) FROM research_submissions WHERE status = 'revisions_needed'" .
                  ($is_student ? ' AND student_id = ?' : '');
$stmt = $db->prepare($revisions_sql);
$stmt->execute($scope_args);
$submissions_revisions = (int) $stmt->fetchColumn();

$approved_sql = "SELECT COUNT(*) FROM research_submissions WHERE status IN ('approved','published')" .
                ($is_student ? ' AND student_id = ?' : '');
$stmt = $db->prepare($approved_sql);
$stmt->execute($scope_args);
$submissions_approved = (int) $stmt->fetchColumn();

$forms_total = (int) $db->query('SELECT COUNT(*) FROM forms')->fetchColumn();

$directory_total = (int) $db->query(
    "SELECT COUNT(*) FROM research_works rw
     WHERE EXISTS (SELECT 1 FROM research_work_agenda wa WHERE wa.research_work_id = rw.id)
        OR EXISTS (SELECT 1 FROM research_work_sdgs ws WHERE ws.research_work_id = rw.id)"
)->fetchColumn();

$booking_pending_sql = "SELECT COUNT(*) FROM lab_bookings WHERE status='pending'" .
                        ($is_student ? ' AND student_id = ?' : '');
$stmt = $db->prepare($booking_pending_sql);
$stmt->execute($scope_args);
$bookings_pending = (int) $stmt->fetchColumn();

$stats = [
    'submissions_total'   => $submissions_total,
    'submissions_pending' => $submissions_pending,
    'forms_total'         => $forms_total,
    'directory_total'     => $directory_total,
    'bookings_pending'    => $bookings_pending,
];

$recent_sql = "SELECT rs.id, rs.title, rs.authors, rs.category, rs.status, rs.created_at
               FROM research_submissions rs" .
               ($is_student ? ' WHERE rs.student_id = ?' : '') .
               ' ORDER BY rs.created_at DESC LIMIT 5';
$stmt = $db->prepare($recent_sql);
$stmt->execute($scope_args);
$recent_submissions = $stmt->fetchAll();

/* ── Teacher-only: reviews waiting for me + my advisees ─────────────── */
$my_reviews = [];
$my_advisees_count = 0;
if ($is_teacher) {
    $stmt = $db->prepare("
        SELECT rs.id, rs.title, rs.authors, rs.status, rs.created_at, u.full_name AS student_name
        FROM research_submissions rs JOIN users u ON u.id = rs.student_id
        WHERE rs.adviser_id = ? AND rs.status IN ('submitted','under_review')
        ORDER BY rs.created_at ASC LIMIT 5
    ");
    $stmt->execute([$uid]);
    $my_reviews = $stmt->fetchAll();

    $stmt = $db->prepare('SELECT COUNT(DISTINCT student_id) FROM research_submissions WHERE adviser_id = ?');
    $stmt->execute([$uid]);
    $my_advisees_count = (int) $stmt->fetchColumn();
}

/* ── Admin/Teacher: office-wide charts ───────────────────────────────── */
$by_status = $by_category = [];
if ($is_admin || $is_teacher) {
    $by_status   = $db->query("SELECT status, COUNT(*) AS total FROM research_submissions GROUP BY status")->fetchAll();
    $by_category = $db->query("SELECT category, COUNT(*) AS total FROM research_submissions GROUP BY category")->fetchAll();
}

/* ── Student-only: scoped submission status & category charts ───────── */
$student_by_status = $student_by_category = [];
if ($is_student) {
    $stStmt = $db->prepare("SELECT status, COUNT(*) AS total FROM research_submissions WHERE student_id = ? GROUP BY status");
    $stStmt->execute([$uid]);
    $student_by_status = $stStmt->fetchAll();

    $catStmt = $db->prepare("SELECT category, COUNT(*) AS total FROM research_submissions WHERE student_id = ? GROUP BY category");
    $catStmt->execute([$uid]);
    $student_by_category = $catStmt->fetchAll();
}

/* ── Upcoming lab bookings (deadline-style cards) ────────────────────── */
$upcoming_sql = "SELECT lb.*, u.full_name AS student_name
                  FROM lab_bookings lb JOIN users u ON u.id = lb.student_id
                  WHERE lb.status = 'approved' AND lb.booking_date >= CURDATE()" .
                  ($is_student ? ' AND lb.student_id = ?' : '') .
                  " ORDER BY lb.booking_date ASC, lb.time_start ASC LIMIT 4";
$stmt = $db->prepare($upcoming_sql);
$stmt->execute($scope_args);
$upcoming_bookings = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="page-header dashboard-hero">
  <div>
    <span class="dashboard-hero__eyebrow">Cor Jesu College • Research &amp; Publication Office</span>
    <h1 class="page-title">Welcome back, <?= htmlspecialchars(current_user_name()) ?></h1>
  </div>
  <div class="d-flex gap-2 align-center flex-wrap">
    <?php if ($is_student): ?>
      <a href="/rpo-portal/submissions/create.php" class="btn btn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        New Submission
      </a>
      <a href="/rpo-portal/bookings/index.php" class="btn btn-outline">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/></svg>
        Book Lab
      </a>
    <?php elseif ($is_teacher): ?>
      <a href="/rpo-portal/submissions/index.php" class="btn btn-primary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/></svg>
        Review Submissions
      </a>
      <a href="/rpo-portal/directory/index.php" class="btn btn-outline">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        Research Directory
      </a>
    <?php else: ?>
      <a href="/rpo-portal/submissions/index.php" class="btn btn-primary">
        Manage Submissions
      </a>
      <a href="/rpo-portal/reports/index.php" class="btn btn-outline">
        Analytics &amp; Reports
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- Stat Cards -->
<div class="card-grid dashboard-stats mb-3">
  <div class="stat-card stat-card__accent">
    <div class="stat-card__top"><span class="stat-card__icon stat-card__icon--maroon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span><span class="stat-card__value"><?= $stats['submissions_total'] ?></span></div>
    <div class="stat-card__label"><?= $is_student ? 'My Submissions' : 'Total Submissions' ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__icon stat-card__icon--gold"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><span class="stat-card__value"><?= $stats['submissions_pending'] ?></span></div>
    <div class="stat-card__label">Pending Review</div>
  </div>
  <?php if ($is_student): ?>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__icon stat-card__icon--maroon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></span><span class="stat-card__value"><?= $submissions_revisions ?></span></div>
    <div class="stat-card__label">Needs Revision</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__icon stat-card__icon--green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 6L9 17l-5-5"/></svg></span><span class="stat-card__value"><?= $submissions_approved ?></span></div>
    <div class="stat-card__label">Approved</div>
  </div>
  <?php else: ?>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__icon stat-card__icon--cream"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v16H4z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg></span><span class="stat-card__value"><?= $stats['forms_total'] ?></span></div>
    <div class="stat-card__label">Office Forms</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__icon stat-card__icon--maroon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg></span><span class="stat-card__value"><?= $stats['directory_total'] ?></span></div>
    <div class="stat-card__label">Mapped Research Works</div>
  </div>
  <?php endif; ?>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__icon stat-card__icon--green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg></span><span class="stat-card__value"><?= $stats['bookings_pending'] ?></span></div>
    <div class="stat-card__label">Pending Bookings</div>
  </div>
</div>

<?php if ($is_teacher): ?>
<!-- Teacher: Reviews waiting + advisee count -->
<div class="card-grid" style="grid-template-columns: 2fr 1fr; gap:20px; align-items:start; margin-bottom: 24px;">
  <div class="card dashboard-submissions">
    <div class="dashboard-section-heading">
      <div><span class="dashboard-section-heading__eyebrow">Awaiting your review</span><h2>Reviews Waiting For Me</h2></div>
      <a href="/rpo-portal/submissions/index.php" class="btn btn-outline btn-sm">View All</a>
    </div>
    <?php if (empty($my_reviews)): ?>
      <div class="empty-state"><h3>All caught up</h3><p>No submissions of your advisees are currently waiting for your review.</p></div>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($my_reviews as $r): ?>
        <li class="timeline-item">
          <div class="timeline-status">
            <a href="/rpo-portal/submissions/view.php?id=<?= (int)$r['id'] ?>"><?= htmlspecialchars($r['title']) ?></a>
            <span class="badge badge-<?= htmlspecialchars(str_replace('_','-',$r['status'])) ?>"><?= htmlspecialchars(ucwords(str_replace('_',' ',$r['status']))) ?></span>
          </div>
          <div class="timeline-user">by <?= htmlspecialchars($r['student_name']) ?> · <?= htmlspecialchars($r['created_at']) ?></div>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2 class="fw-semibold mb-2">My Advisees</h2>
    <p class="stat-card__value" style="font-size:2.2rem"><?= $my_advisees_count ?></p>
    <p class="text-muted text-sm">Distinct students currently under your advisory.</p>
  </div>
</div>
<?php endif; ?>

<?php if ($is_admin || $is_teacher): ?>
<!-- Mini Charts (Admin & Teacher) -->
<div class="card-grid card-grid--reports mb-3">
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Submissions by Status</h2>
    </div>
    <?php render_donut_chart($by_status, 'status', 'total', fn($row) => submission_status_colors()[$row['status']] ?? 'var(--color-text-muted)', fn($raw) => htmlspecialchars(ucwords(str_replace('_',' ',$raw))), 'Submissions'); ?>
    <div class="report-card__footer">
      <span><?= array_sum(array_column($by_status, 'total')) ?> total submissions</span>
      <span>Current overview</span>
    </div>
  </div>
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">Submissions by Category</h2>
    </div>
    <?php render_bar_list($by_category, 'category', 'total', fn($row,$i) => chart_palette()[$i % count(chart_palette())], fn($raw) => htmlspecialchars(ucwords(str_replace('_',' ',$raw)))); ?>
    <div class="report-card__footer">
      <span><?= count($by_category) ?> active categories</span>
      <span>Current overview</span>
    </div>
  </div>
</div>
<?php elseif ($is_student && !empty($student_by_status)): ?>
<!-- Student Scoped Research Overview Charts -->
<div class="card-grid card-grid--reports mb-3">
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">My Submissions by Status</h2>
    </div>
    <?php render_donut_chart($student_by_status, 'status', 'total', fn($row) => submission_status_colors()[$row['status']] ?? 'var(--color-text-muted)', fn($raw) => htmlspecialchars(ucwords(str_replace('_',' ',$raw))), 'My Works'); ?>
    <div class="report-card__footer">
      <span><?= array_sum(array_column($student_by_status, 'total')) ?> total submitted</span>
      <span>My submission status</span>
    </div>
  </div>
  <div class="card">
    <div class="report-card__header">
      <h2 class="report-card__title">My Research by Category</h2>
    </div>
    <?php render_bar_list($student_by_category, 'category', 'total', fn($row,$i) => chart_palette()[$i % count(chart_palette())], fn($raw) => htmlspecialchars(ucwords(str_replace('_',' ',$raw)))); ?>
    <div class="report-card__footer">
      <span><?= count($student_by_category) ?> active categories</span>
      <span>My research distribution</span>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="card-grid dashboard-lower-grid">

  <!-- Recent Submissions -->
  <div class="card dashboard-submissions">
    <div class="dashboard-section-heading">
      <div><span class="dashboard-section-heading__eyebrow">Latest activity</span><h2>Recent Submissions</h2></div>
      <a href="/rpo-portal/submissions/index.php" class="btn btn-outline btn-sm">View All</a>
    </div>

    <div class="table-wrapper">
      <table>
        <thead>
          <tr>
            <th>Title</th>
            <th>Author(s)</th>
            <th>Category</th>
            <th>Status</th>
            <th>Submitted</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recent_submissions)): ?>
          <tr>
            <td colspan="6" class="text-muted text-sm" style="text-align:center;padding:32px">
              No submissions yet.
            </td>
          </tr>
          <?php else: ?>
            <?php foreach ($recent_submissions as $s): ?>
            <tr>
              <td><a href="/rpo-portal/submissions/view.php?id=<?= (int)$s['id'] ?>"><?= htmlspecialchars($s['title']) ?></a></td>
              <td class="text-sm"><?= htmlspecialchars($s['authors']) ?></td>
              <td class="text-sm"><?= htmlspecialchars(ucwords(str_replace('_',' ',$s['category']))) ?></td>
              <td>
                <span class="badge badge-<?= htmlspecialchars(str_replace('_','-',$s['status'])) ?>">
                  <?= htmlspecialchars(ucwords(str_replace('_',' ',$s['status']))) ?>
                </span>
              </td>
              <td class="text-sm text-muted"><?= htmlspecialchars($s['created_at']) ?></td>
              <td><a href="/rpo-portal/submissions/view.php?id=<?= (int)$s['id'] ?>" class="btn btn-outline btn-sm">View</a></td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Right column: Upcoming Bookings -->
  <div class="card dashboard-bookings">
    <h2 class="fw-semibold mb-2">Upcoming Lab Bookings</h2>
    <?php if (empty($upcoming_bookings)): ?>
      <p class="text-muted text-sm">No approved bookings coming up.</p>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($upcoming_bookings as $b): ?>
        <li class="timeline-item">
          <div class="timeline-date"><?= date('M j, Y', strtotime($b['booking_date'])) ?> · <?= htmlspecialchars(substr($b['time_start'],0,5)) ?>–<?= htmlspecialchars(substr($b['time_end'],0,5)) ?></div>
          <div class="timeline-status"><?= htmlspecialchars($b['room_label'] ?? 'Research Lab 1') ?></div>
          <div class="timeline-user"><?= htmlspecialchars($b['purpose']) ?><?= $is_student ? '' : ' — ' . htmlspecialchars($b['student_name']) ?></div>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="dashboard-bookings__footer">
      <a href="/rpo-portal/bookings/index.php">View booking calendar</a>
    </div>
  </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
