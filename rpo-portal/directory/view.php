<?php
/**
 * RPO Portal — Research Directory: View Research Work
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/directory.php';
require_once __DIR__ . '/../includes/recommender.php';
require_auth();

$id = (int) ($_GET['id'] ?? 0);
if (!$id) {
    header('Location: /rpo-portal/directory/index.php');
    exit;
}

$db = get_db();
$stmt = $db->prepare(
    'SELECT rw.*, c.name AS college_name, u.full_name AS created_by_name,
            rs.id AS linked_submission_id, rs.title AS linked_submission_title
     FROM research_works rw
     LEFT JOIN colleges c ON c.id = rw.college_id
     LEFT JOIN users u ON u.id = rw.created_by
     LEFT JOIN research_submissions rs ON rs.id = rw.submission_id
     WHERE rw.id = ?'
);
$stmt->execute([$id]);
$work = $stmt->fetch();
if (!$work) { http_response_code(404); die('Research work not found.'); }

$authors = directory_work_authors($id);
$agenda  = directory_work_agenda($id);
$sdgs    = directory_work_sdgs($id);

// ML: content-based "similar research" (TF-IDF + cosine similarity)
try {
    $similar = rec_similar_to_work($id, 5);
} catch (Throwable $e) {
    error_log('recommender failed: ' . $e->getMessage());
    $similar = [];
}

$page_title = $work['title'];
$active_nav = 'directory';

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?= htmlspecialchars($work['title']) ?></h1>
    <p class="page-subtitle">
      <?= htmlspecialchars(directory_category_label($work['category'])) ?>
      · <?= htmlspecialchars(directory_display_date($work['research_date'] ?? null, $work['research_year'])) ?>
      <?= $work['college_name'] ? '· ' . htmlspecialchars($work['college_name']) : '' ?>
    </p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a href="/rpo-portal/directory/index.php" class="btn btn-outline">← Back to Directory</a>
    <?php if (in_array(current_role(), ['admin', 'super_admin'], true)): ?>
      <a href="/rpo-portal/directory/edit.php?id=<?= $id ?>" class="btn btn-primary">Edit</a>
    <?php endif; ?>
  </div>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;align-items:start">

  <div>
    <div class="card mb-2">
      <h2 class="fw-semibold mb-2">Research Information</h2>
      <table style="font-size:.875rem">
        <tr><th style="width:180px;padding:7px 0;font-weight:600">Category</th>
            <td><?= htmlspecialchars(directory_category_label($work['category'])) ?></td></tr>
        <?php if ($work['field_category']): ?>
        <tr><th style="padding:7px 0;font-weight:600">Research Field</th>
            <td><?= htmlspecialchars($work['field_category']) ?></td></tr>
        <?php endif; ?>
        <tr><th style="padding:7px 0;font-weight:600">Publication / Research Date</th>
            <td><?= htmlspecialchars(directory_display_date($work['research_date'] ?? null, $work['research_year'])) ?></td></tr>
        <tr><th style="padding:7px 0;font-weight:600">Status</th>
            <td>
              <?php if ($work['status']): ?>
                <span class="badge <?= directory_status_badge_class($work['status']) ?>"><?= htmlspecialchars(ucfirst($work['status'])) ?></span>
              <?php else: ?>
                <span class="text-muted text-sm">Not specified</span>
              <?php endif; ?>
            </td></tr>
        <?php if (!empty($work['publication_link'])): ?>
        <tr><th style="padding:7px 0;font-weight:600">DOI</th>
            <td>
              <a href="<?= htmlspecialchars($work['publication_link']) ?>" target="_blank" rel="noopener noreferrer">
                <?= htmlspecialchars($work['publication_link']) ?>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px;margin-left:2px"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
              </a>
            </td></tr>
        <?php endif; ?>
        <tr><th style="padding:7px 0;font-weight:600">College/Department</th>
            <td><?= htmlspecialchars($work['college_name'] ?? '—') ?></td></tr>
        <?php if ($work['linked_submission_id']): ?>
        <tr><th style="padding:7px 0;font-weight:600">Linked Submission</th>
            <td><a href="/rpo-portal/submissions/view.php?id=<?= (int) $work['linked_submission_id'] ?>">
                  <?= htmlspecialchars($work['linked_submission_title']) ?>
                </a></td></tr>
        <?php endif; ?>
      </table>
    </div>

    <?php if ($work['abstract']): ?>
    <div class="card mb-2">
      <h2 class="fw-semibold mb-2">Abstract</h2>
      <p class="text-sm" style="white-space:pre-wrap"><?= htmlspecialchars($work['abstract']) ?></p>
    </div>
    <?php endif; ?>

    <div class="card mb-2">
      <h2 class="fw-semibold mb-2">Research Agenda</h2>
      <?= render_agenda_chips($agenda) ?>
    </div>

    <div class="card">
      <h2 class="fw-semibold mb-2">Sustainable Development Goals</h2>
      <?= render_sdg_chips($sdgs) ?>
    </div>
  </div>

  <!-- Authors + Similar Research Sidebar -->
  <div>
  <div class="card mb-2">
    <h2 class="fw-semibold mb-2">Individual Authors</h2>
    <?php if (empty($authors)): ?>
      <p class="text-muted text-sm">No authors recorded yet.</p>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($authors as $a): ?>
        <li class="timeline-item">
          <div class="timeline-status">
            <?= htmlspecialchars($a['author_name']) ?>
            <?php if ($a['is_lead']): ?><span class="badge badge-approved" style="margin-left:4px">Lead</span><?php endif; ?>
          </div>
          <div class="timeline-user">
            <?= $a['researcher_type'] === 'faculty' ? 'Faculty Researcher' : 'Student Researcher' ?>
            <?= $a['college_name'] ? ' · ' . htmlspecialchars($a['college_name']) : '' ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="fw-semibold mb-1">Similar Research</h2>
    <p class="text-muted text-xs mb-2">Suggested by a text-similarity model (TF-IDF + cosine) over titles, abstracts, fields, agenda and SDGs.</p>
    <?php if (empty($similar)): ?>
      <p class="text-muted text-sm">No closely related research found yet.</p>
    <?php else: ?>
      <ul class="similar-list">
        <?php foreach ($similar as $s): ?>
        <li class="similar-item">
          <a href="/rpo-portal/directory/view.php?id=<?= (int) $s['id'] ?>" class="similar-title">
            <?= htmlspecialchars($s['title']) ?>
          </a>
          <div class="similar-meta">
            <span class="badge badge-completed"><?= (int) round($s['score'] * 100) ?>% match</span>
            <span class="text-muted text-xs">
              <?= htmlspecialchars(directory_category_label($s['category'])) ?> · <?= (int) $s['year'] ?>
            </span>
          </div>
          <?php if (!empty($s['shared'])): ?>
            <div class="text-muted text-xs">Shared: <?= htmlspecialchars(implode(', ', $s['shared'])) ?></div>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
