<?php
/**
 * RPO Portal — View Submission Detail + Status History
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$id   = (int)($_GET['id'] ?? 0);
$role = current_role();

if (!$id) {
    header('Location: /rpo-portal/submissions/index.php');
    exit;
}

$db   = get_db();
$stmt = $db->prepare('
    SELECT rs.*, u.full_name AS student_name, a.full_name AS adviser_name
    FROM research_submissions rs
    JOIN users u ON u.id = rs.student_id
    LEFT JOIN users a ON a.id = rs.adviser_id
    WHERE rs.id = ?
');
$stmt->execute([$id]);
$sub = $stmt->fetch();
if (!$sub) { http_response_code(404); die('Submission not found.'); }

// Role restriction: students can only see their own
if ($role === 'student' && (int) $sub['student_id'] !== current_user_id()) {
    flash('error', 'Access denied.');
    header('Location: /rpo-portal/submissions/index.php');
    exit;
}

$can_edit_doi = in_array($role, ['admin', 'super_admin', 'teacher'], true)
    || ($role === 'student' && (int) $sub['student_id'] === current_user_id());

$history_stmt = $db->prepare('
    SELECT ssh.*, u.full_name AS changed_by_name
    FROM submission_status_history ssh
    JOIN users u ON u.id = ssh.changed_by
    WHERE ssh.submission_id = ?
    ORDER BY ssh.created_at DESC
');
$history_stmt->execute([$id]);
$history = $history_stmt->fetchAll();

$page_title = htmlspecialchars($sub['title']);
$active_nav = 'submissions';

include __DIR__ . '/../includes/header.php';

// Calculate stepper state
$status = $sub['status'];
$steps = [
    'submitted' => [
        'label' => '1. Submitted',
        'is_complete' => in_array($status, ['submitted', 'under_review', 'revisions_needed', 'approved', 'published']),
        'is_active'   => $status === 'submitted',
    ],
    'under_review' => [
        'label' => '2. Under Review',
        'is_complete' => in_array($status, ['revisions_needed', 'approved', 'published']),
        'is_active'   => $status === 'under_review',
    ],
    'review_outcome' => [
        'label' => $status === 'revisions_needed' ? '3. Revisions Needed' : '3. Approved',
        'is_complete' => in_array($status, ['approved', 'published']),
        'is_active'   => in_array($status, ['revisions_needed', 'approved']),
        'is_revisions'=> $status === 'revisions_needed',
    ],
    'published' => [
        'label' => '4. Published',
        'is_complete' => $status === 'published',
        'is_active'   => $status === 'published',
    ],
];

// Calculate line fill percentage
$fillPct = 0;
if ($status === 'submitted') $fillPct = 12;
elseif ($status === 'under_review') $fillPct = 40;
elseif (in_array($status, ['revisions_needed', 'approved'])) $fillPct = 72;
elseif ($status === 'published') $fillPct = 100;
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item"><a href="/rpo-portal/submissions/index.php">Research Submissions</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">#<?= (int)$sub['id'] ?></span>
</nav>

<div class="page-header">
  <div>
    <div class="d-flex align-center gap-2 mb-1">
      <h1 class="page-title"><?= htmlspecialchars($sub['title']) ?></h1>
      <button type="button" class="copy-btn" data-copy="<?= htmlspecialchars($sub['title']) ?>" title="Copy research title">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
        Copy Title
      </button>
    </div>
    <p class="page-subtitle">
      Submission #<?= (int)$sub['id'] ?> • Submitted by <?= htmlspecialchars($sub['student_name']) ?>
      on <?= date('M j, Y g:i A', strtotime($sub['created_at'])) ?>
    </p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="/rpo-portal/submissions/index.php" class="btn btn-outline">← Back to List</a>
    <?php if (in_array($role, ['admin', 'super_admin'], true) || ($role === 'student' && $sub['status'] === 'revisions_needed')): ?>
      <a href="/rpo-portal/submissions/edit.php?id=<?= $id ?>" class="btn btn-outline">Edit Submission</a>
    <?php endif; ?>
    <?php if (in_array($role, ['admin', 'super_admin', 'teacher'], true)): ?>
      <a href="/rpo-portal/submissions/update-status.php?id=<?= $id ?>" class="btn btn-primary">
        Update Status
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- Workflow Progress Stepper -->
<div class="card status-stepper-card">
  <div class="d-flex justify-between align-center mb-1">
    <span class="text-xs fw-bold text-muted" style="text-transform: uppercase; letter-spacing: 0.08em;">Workflow Progress</span>
    <span class="badge badge-<?= htmlspecialchars(str_replace('_','-',$sub['status'])) ?>">
      <?= htmlspecialchars(ucwords(str_replace('_',' ',$sub['status']))) ?>
    </span>
  </div>
  <div class="status-stepper">
    <div class="stepper-line">
      <div class="stepper-line-fill" style="width: <?= $fillPct ?>%"></div>
    </div>
    <?php foreach ($steps as $key => $s): ?>
      <div class="stepper-step <?= $s['is_complete'] ? 'is-complete' : '' ?> <?= $s['is_active'] ? 'is-active' : '' ?> <?= !empty($s['is_revisions']) ? 'is-revisions' : '' ?>">
        <div class="stepper-icon">
          <?php if ($s['is_complete'] && !$s['is_active']): ?>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
          <?php elseif (!empty($s['is_revisions'])): ?>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          <?php else: ?>
            <span><?= substr($s['label'], 0, 1) ?></span>
          <?php endif; ?>
        </div>
        <div class="stepper-label"><?= htmlspecialchars(substr($s['label'], 3)) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="layout-detail">

  <!-- Main Details -->
  <div>
    <div class="card mb-2">
      <h2 class="fw-semibold mb-2">Details</h2>
      <table class="detail-table">
        <tr><th>Status</th>
          <td>
            <span class="badge badge-<?= htmlspecialchars(str_replace('_','-',$sub['status'])) ?>">
              <?= htmlspecialchars(ucwords(str_replace('_',' ',$sub['status']))) ?>
            </span>
          </td>
        </tr>
        <tr><th>Category</th>
            <td><?= htmlspecialchars(ucwords(str_replace('_',' ',$sub['category']))) ?></td></tr>
        <tr><th>Author(s)</th>
            <td><?= htmlspecialchars($sub['authors']) ?></td></tr>
        <tr><th>Adviser</th>
            <td><?= htmlspecialchars($sub['adviser_name'] ?: '—') ?></td></tr>
      </table>
    </div>

    <div class="card mb-2">
      <h2 class="fw-semibold mb-2">DOI</h2>
      <?php if (!empty($sub['doi'])): ?>
        <p class="text-sm mb-2"><strong>DOI:</strong> <a href="<?= htmlspecialchars($sub['doi']) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($sub['doi']) ?></a></p>
      <?php else: ?>
        <p class="text-muted text-sm mb-2">No DOI has been added yet.</p>
      <?php endif; ?>
      <?php if ($can_edit_doi): ?>
        <form method="POST" action="/rpo-portal/submissions/update-doi.php" data-validate>
          <input type="hidden" name="submission_id" value="<?= $id ?>">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('submission_doi')) ?>">
          <div class="form-group mb-0">
            <label for="doi"><?= !empty($sub['doi']) ? 'Update DOI' : 'Add DOI' ?></label>
            <div class="d-flex gap-2">
              <input type="text" id="doi" name="doi" placeholder="10.64935/mm6fqa73 or https://doi.org/..."
                     value="<?= htmlspecialchars($sub['doi'] ?? '') ?>" style="flex:1">
              <button type="submit" class="btn btn-outline btn-sm">Save</button>
            </div>
          </div>
        </form>
      <?php endif; ?>
    </div>

    <div class="card mb-2">
      <h2 class="fw-semibold mb-2">Abstract</h2>
      <p class="text-sm" style="white-space:pre-wrap"><?= htmlspecialchars($sub['abstract']) ?></p>
    </div>

    <?php if ($sub['file_path']): ?>
    <div class="card mb-2">
      <h2 class="fw-semibold mb-2">Document</h2>
      <div class="d-flex gap-2 flex-wrap">
        <a href="/rpo-portal/submissions/download.php?id=<?= $id ?>" class="btn btn-outline btn-sm">
          ⬇ Download File
        </a>
        <?php if (strtolower(pathinfo($sub['file_path'], PATHINFO_EXTENSION)) === 'pdf'): ?>
        <a href="/rpo-portal/submissions/download.php?id=<?= $id ?>&amp;mode=preview" class="btn btn-outline btn-sm" target="_blank" rel="noopener">
          👁 Preview PDF
        </a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Review Comments (SHOULD scope) -->
    <?php if (in_array($role, ['admin', 'super_admin', 'teacher'], true)): ?>
    <div class="card">
      <h2 class="fw-semibold mb-2">Add Review Comment</h2>
      <form method="POST" action="/rpo-portal/submissions/comment.php" data-validate>
        <input type="hidden" name="submission_id" value="<?= $id ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('submission_comment')) ?>">
        <div class="form-group">
          <label for="comment">Comment / Remarks</label>
          <textarea id="comment" name="comment" rows="3" required></textarea>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-sm">Post Comment</button>
        </div>
      </form>
    </div>
    <?php endif; ?>
  </div>

  <!-- Status History Sidebar -->
  <div class="card">
    <h2 class="fw-semibold mb-2">Status History</h2>
    <?php if (empty($history)): ?>
      <p class="text-muted text-sm">No status changes recorded yet.</p>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($history as $h): ?>
        <li class="timeline-item">
          <div class="timeline-date"><?= htmlspecialchars($h['created_at']) ?></div>
          <div class="timeline-status">
            <span class="badge badge-<?= htmlspecialchars(str_replace('_','-',$h['status'])) ?>">
              <?= htmlspecialchars(ucwords(str_replace('_',' ',$h['status']))) ?>
            </span>
          </div>
          <div class="timeline-user">by <?= htmlspecialchars($h['changed_by_name']) ?></div>
          <?php if ($h['remarks']): ?>
            <div class="timeline-remarks"><?= htmlspecialchars($h['remarks']) ?></div>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
