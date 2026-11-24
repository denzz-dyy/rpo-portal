<?php
/**
 * RPO Portal — My Research (student-only summary view)
 * Answers: "What is happening to my research?"
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/charts.php';
require_role('student');

$page_title = 'My Research';
$active_nav = 'my_research';
$uid = current_user_id();
$db  = get_db();

$stmt = $db->prepare('
    SELECT rs.*, a.full_name AS adviser_name
    FROM research_submissions rs
    LEFT JOIN users a ON a.id = rs.adviser_id
    WHERE rs.student_id = ?
    ORDER BY rs.updated_at DESC
');
$stmt->execute([$uid]);
$mine = $stmt->fetchAll();

$counts = ['active' => 0, 'pending' => 0, 'approved' => 0, 'revisions' => 0];
foreach ($mine as $s) {
    if (in_array($s['status'], ['submitted', 'under_review'], true)) { $counts['active']++; $counts['pending']++; }
    if (in_array($s['status'], ['approved', 'published'], true)) $counts['approved']++;
    if ($s['status'] === 'revisions_needed') { $counts['revisions']++; $counts['active']++; }
}

function my_research_progress(string $status): int {
    return match ($status) {
        'submitted'        => 15,
        'under_review'     => 45,
        'revisions_needed' => 60,
        'approved'         => 90,
        'published'        => 100,
        'rejected'         => 100,
        default            => 5,
    };
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">My Research</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">My Research</h1>
    <p class="page-subtitle">A single place to see exactly what stage each of your submissions is at.</p>
  </div>
  <a href="/rpo-portal/submissions/create.php" class="btn btn-primary">+ New Submission</a>
</div>

<!-- Summary strip -->
<div class="card-grid dashboard-stats mb-3">
  <div class="stat-card stat-card__accent">
    <div class="stat-card__top"><span class="stat-card__value"><?= $counts['active'] ?></span></div>
    <div class="stat-card__label">Active Research</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__value"><?= $counts['pending'] ?></span></div>
    <div class="stat-card__label">Pending Reviews</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__value"><?= $counts['approved'] ?></span></div>
    <div class="stat-card__label">Approved</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__top"><span class="stat-card__value"><?= $counts['revisions'] ?></span></div>
    <div class="stat-card__label">Needs Revision</div>
  </div>
</div>

<?php if (empty($mine)): ?>
  <div class="card">
    <div class="empty-state">
      <h3>You haven't submitted any research yet</h3>
      <p>Start your first submission and track its progress here from draft to publication.</p>
      <a href="/rpo-portal/submissions/create.php" class="btn btn-primary mt-2">+ New Submission</a>
    </div>
  </div>
<?php else: ?>
  <div class="my-research-grid">
    <?php foreach ($mine as $s): $pct = my_research_progress($s['status']); ?>
      <div class="card my-research-card">
        <div class="d-flex justify-between align-center mb-1">
          <h3 class="fw-semibold" style="font-size:1rem"><?= htmlspecialchars($s['title']) ?></h3>
          <span class="badge badge-<?= htmlspecialchars(str_replace('_','-',$s['status'])) ?>">
            <?= htmlspecialchars(ucwords(str_replace('_',' ',$s['status']))) ?>
          </span>
        </div>
        <p class="text-xs text-muted mb-2"><?= htmlspecialchars(ucwords(str_replace('_',' ',$s['category']))) ?> · Adviser: <?= htmlspecialchars($s['adviser_name'] ?: 'Not yet assigned') ?></p>

        <?php $statusColor = submission_status_colors()[$s['status']] ?? 'var(--color-primary)'; ?>
        <div class="my-research-progress" title="Progress: <?= $pct ?>% &mdash; <?= htmlspecialchars(ucwords(str_replace('_',' ',$s['status']))) ?>">
          <div class="my-research-progress__track">
            <div class="my-research-progress__fill" style="width: <?= $pct ?>%; background: <?= $statusColor ?>"></div>
          </div>
          <span class="text-xs fw-semibold" style="color: <?= $statusColor ?>"><?= $pct ?>%</span>
        </div>

        <div class="d-flex justify-between align-center mt-2">
          <span class="text-xs text-muted">Last activity: <?= htmlspecialchars(date('M j, Y', strtotime($s['updated_at']))) ?></span>
          <a href="/rpo-portal/submissions/view.php?id=<?= (int)$s['id'] ?>" class="btn btn-outline btn-sm">View Research</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
