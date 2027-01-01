<?php
/**
 * RPO Portal — Create Submission (multi-step wizard)
 * Students only. Server-side handling is unchanged from the original
 * single-page form — only the presentation is a 5-step wizard now.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('student');

$page_title = 'New Submission';
$active_nav = 'submissions';

$errors = [];
$values = [];

// Process new research submissions.
// Validate the submitted information and
// handle research document uploads.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('submission_create');

    // ── Server-side validation ───────────────────────────────
    $values['title']    = trim($_POST['title']    ?? '');
    $values['abstract'] = trim($_POST['abstract'] ?? '');
    $values['authors']  = trim($_POST['authors']  ?? '');
    $values['category'] = trim($_POST['category'] ?? '');
    $values['adviser_id']= (int)($_POST['adviser_id'] ?? 0);

    if ($values['title']    === '') $errors['title']    = 'Title is required.';
    if ($values['abstract'] === '') $errors['abstract'] = 'Abstract is required.';
    if ($values['authors']  === '') $errors['authors']  = 'At least one author is required.';
    if ($values['category'] === '') $errors['category'] = 'Category is required.';

    // File validation
    $file = $_FILES['research_file'] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        $errors['research_file'] = 'Please upload your research document (PDF or DOCX).';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $errors['research_file'] = 'File upload error. Please try again.';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($msg = validate_document_upload($file['tmp_name'], $ext, (int) $file['size'])) {
            $errors['research_file'] = $msg;
        }
    }

    if (empty($errors)) {
        $db         = get_db();
        $upload_dir = __DIR__ . '/../uploads/submissions/';
        $filename   = bin2hex(random_bytes(16)) . '.' . $ext;

        if (!save_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
            $errors['research_file'] = 'We could not save your file on the server. Please try again, or contact the RPO if this keeps happening.';
        } else {
            try {
                // Submission row, status history and activity log succeed or fail together.
                $db->beginTransaction();
                $stmt = $db->prepare('
                    INSERT INTO research_submissions
                        (title, abstract, authors, category, adviser_id, student_id,
                         file_path, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, "submitted", NOW())
                ');
                $stmt->execute([
                    $values['title'], $values['abstract'], $values['authors'],
                    $values['category'], $values['adviser_id'] ?: null,
                    current_user_id(), $filename
                ]);
                $submission_id = (int) $db->lastInsertId();

                $db->prepare('
                    INSERT INTO submission_status_history (submission_id, status, changed_by, remarks, created_at)
                    VALUES (?, "submitted", ?, "Initial submission.", NOW())
                ')->execute([$submission_id, current_user_id()]);
                $db->commit();

                log_activity('submission_created', 'research_submissions', $submission_id);

                flash('success', 'Submission created successfully!');
                header('Location: /rpo-portal/submissions/index.php');
                exit;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                @unlink($upload_dir . $filename);   // don't leave an orphaned file behind
                error_log('submissions/create.php failed: ' . $e->getMessage());
                $errors['general'] = 'Something went wrong while saving your submission. Nothing was saved — please try again.';
            }
        }
    }
    if (isset($errors['general'])) flash('error', $errors['general']);
}

// ── Load advisers for dropdown ───────────────────────────────
$advisers = get_db()
    ->query("SELECT id, full_name FROM users WHERE role='teacher' AND is_active=1 ORDER BY full_name")
    ->fetchAll();

// Pre-split any previously-submitted authors string back into rows (on validation-error redisplay).
$existingAuthors = !empty($values['authors']) ? array_map('trim', explode(',', $values['authors'])) : [];

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item"><a href="/rpo-portal/submissions/index.php">Research Submissions</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">New Submission</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">New Research Submission</h1>
    <p class="page-subtitle">Submit your manuscript or capstone project for RPO evaluation and review.</p>
  </div>
  <a href="/rpo-portal/submissions/index.php" class="btn btn-outline">← Back to List</a>
</div>

<!-- Draft resume banner -->
<div class="card mb-2" id="wizard-draft-banner" style="display:none; align-items:center; justify-content:space-between; gap:12px; background: var(--color-accent-subtle); border-color: var(--color-accent);">
  <span class="text-sm fw-semibold">We found a saved draft from an earlier session. Restore it?</span>
  <div class="d-flex gap-2">
    <button type="button" id="wizard-restore-draft" class="btn btn-primary btn-sm">Restore Draft</button>
    <button type="button" id="wizard-discard-draft" class="btn btn-outline btn-sm">Discard</button>
  </div>
</div>

<!-- Step Progress -->
<div class="wizard-progress">
  <div class="wizard-progress__step">
    <div class="wizard-progress__circle">1</div>
    <div class="wizard-progress__label">Basic Information</div>
  </div>
  <div class="wizard-progress__step">
    <div class="wizard-progress__circle">2</div>
    <div class="wizard-progress__label">Researchers</div>
  </div>
  <div class="wizard-progress__step">
    <div class="wizard-progress__circle">3</div>
    <div class="wizard-progress__label">Adviser</div>
  </div>
  <div class="wizard-progress__step">
    <div class="wizard-progress__circle">4</div>
    <div class="wizard-progress__label">Documents</div>
  </div>
  <div class="wizard-progress__step">
    <div class="wizard-progress__circle">5</div>
    <div class="wizard-progress__label">Review &amp; Submit</div>
  </div>
</div>

<div class="card">
  <form method="POST" enctype="multipart/form-data" id="submission-wizard" novalidate>
    <?= csrf_field('submission_create') ?>

    <!-- STEP 1 — Basic Information -->
    <div class="wizard-step">
      <h2 class="fw-semibold mb-2">01 · Basic Information</h2>

      <div class="form-group">
        <label for="title">Research Title <span class="required">*</span></label>
        <input type="text" id="title" name="title" required
               placeholder="Enter complete research title"
               class="<?= isset($errors['title']) ? 'error' : '' ?>"
               value="<?= htmlspecialchars($values['title'] ?? '') ?>">
        <?php if (isset($errors['title'])): ?>
          <span class="field-error"><?= htmlspecialchars($errors['title']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label for="category">Category <span class="required">*</span></label>
        <select id="category" name="category" required
                class="<?= isset($errors['category']) ? 'error' : '' ?>">
          <option value="">— Select category —</option>
          <option value="thesis"         <?= ($values['category']??'')==='thesis'?'selected':'' ?>>Thesis</option>
          <option value="capstone"       <?= ($values['category']??'')==='capstone'?'selected':'' ?>>Capstone</option>
          <option value="research_paper" <?= ($values['category']??'')==='research_paper'?'selected':'' ?>>Research Paper</option>
        </select>
        <?php if (isset($errors['category'])): ?>
          <span class="field-error"><?= htmlspecialchars($errors['category']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label for="abstract">Abstract <span class="required">*</span></label>
        <textarea id="abstract" name="abstract" required rows="6"
                  placeholder="Provide a concise summary of your research, objectives, methodology, and key findings..."
                  class="<?= isset($errors['abstract']) ? 'error' : '' ?>"
          ><?= htmlspecialchars($values['abstract'] ?? '') ?></textarea>
        <?php if (isset($errors['abstract'])): ?>
          <span class="field-error"><?= htmlspecialchars($errors['abstract']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-primary" data-wizard-next>Next: Researchers →</button>
      </div>
    </div>

    <!-- STEP 2 — Researchers -->
    <div class="wizard-step">
      <h2 class="fw-semibold mb-2">02 · Researchers</h2>
      <p class="text-sm text-muted mb-2">List everyone who worked on this research. You are added automatically as the lead — add any co-authors below.</p>

      <div class="form-group">
        <label>Author(s) <span class="required">*</span></label>
        <div id="wizard-author-list">
          <?php if ($existingAuthors): foreach ($existingAuthors as $i => $name): ?>
            <div class="wizard-author-row">
              <input type="text" class="wizard-author-input" placeholder="Full name" value="<?= htmlspecialchars($name) ?>">
              <?php if ($i > 0): ?><button type="button" class="wizard-author-remove" aria-label="Remove author">&times;</button><?php endif; ?>
            </div>
          <?php endforeach; endif; ?>
        </div>
        <button type="button" id="wizard-add-author" class="btn btn-outline btn-sm mt-1">+ Add Co-author</button>
        <input type="hidden" id="authors" name="authors" value="<?= htmlspecialchars($values['authors'] ?? '') ?>">
        <?php if (isset($errors['authors'])): ?>
          <span class="field-error"><?= htmlspecialchars($errors['authors']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-outline" data-wizard-prev>← Back</button>
        <button type="button" class="btn btn-primary" data-wizard-next>Next: Adviser →</button>
      </div>
    </div>

    <!-- STEP 3 — Adviser -->
    <div class="wizard-step">
      <h2 class="fw-semibold mb-2">03 · Adviser</h2>
      <div class="form-group">
        <label for="adviser_id">Research Adviser</label>
        <select id="adviser_id" name="adviser_id">
          <option value="">— Not yet assigned / Select adviser —</option>
          <?php foreach ($advisers as $a): ?>
            <option value="<?= (int)$a['id'] ?>"
              <?= ($values['adviser_id']??0)===(int)$a['id']?'selected':'' ?>>
              <?= htmlspecialchars($a['full_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <span class="text-xs text-muted" style="margin-top:4px;display:block">You can leave this blank if an adviser hasn't been assigned yet.</span>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-outline" data-wizard-prev>← Back</button>
        <button type="button" class="btn btn-primary" data-wizard-next>Next: Documents →</button>
      </div>
    </div>

    <!-- STEP 4 — Documents -->
    <div class="wizard-step">
      <h2 class="fw-semibold mb-2">04 · Documents</h2>
      <div class="form-group">
        <label for="research_file">
          Research Manuscript File <span class="required">*</span>
        </label>
        <div class="file-upload-zone">
          <svg class="file-upload-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
            <polyline points="17 8 12 3 7 8"/>
            <line x1="12" y1="3" x2="12" y2="15"/>
          </svg>
          <span class="fw-semibold text-sm">Click to choose a file or drag and drop here</span>
          <span class="text-xs text-muted" style="margin-top:2px">Accepted formats: PDF, DOCX (Max 20 MB)</span>
          <input type="file" id="research_file" name="research_file" required
                 accept=".pdf,.docx"
                 class="<?= isset($errors['research_file']) ? 'error' : '' ?>">
        </div>

        <!-- File Selected Preview Card -->
        <div class="file-preview-card" id="research_file-preview">
          <div class="file-preview-info">
            <div class="file-preview-icon">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
              </svg>
            </div>
            <div>
              <div class="file-preview-name">filename.pdf</div>
              <div class="file-preview-size">0 KB</div>
            </div>
          </div>
          <button type="button" class="file-preview-remove" title="Remove file">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            Change
          </button>
        </div>

        <?php if (isset($errors['research_file'])): ?>
          <span class="field-error"><?= htmlspecialchars($errors['research_file']) ?></span>
        <?php endif; ?>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-outline" data-wizard-prev>← Back</button>
        <button type="button" class="btn btn-primary" data-wizard-next>Next: Review &amp; Submit →</button>
      </div>
    </div>

    <!-- STEP 5 — Review & Submit -->
    <div class="wizard-step">
      <h2 class="fw-semibold mb-2">05 · Review &amp; Submit</h2>
      <p class="text-sm text-muted mb-2">Please double-check everything below before submitting. You can go back to any step to make changes.</p>

      <div class="wizard-review-block">
        <div class="wizard-review-block__label">Title</div>
        <div class="wizard-review-block__value" id="review-title">—</div>
      </div>
      <div class="wizard-review-block">
        <div class="wizard-review-block__label">Category</div>
        <div class="wizard-review-block__value" id="review-category">—</div>
      </div>
      <div class="wizard-review-block">
        <div class="wizard-review-block__label">Abstract</div>
        <div class="wizard-review-block__value" id="review-abstract">—</div>
      </div>
      <div class="wizard-review-block">
        <div class="wizard-review-block__label">Author(s)</div>
        <div class="wizard-review-block__value" id="review-authors">—</div>
      </div>
      <div class="wizard-review-block">
        <div class="wizard-review-block__label">Adviser</div>
        <div class="wizard-review-block__value" id="review-adviser">—</div>
      </div>
      <div class="wizard-review-block">
        <div class="wizard-review-block__label">Manuscript File</div>
        <div class="wizard-review-block__value" id="review-file">—</div>
      </div>

      <div class="wizard-checklist">
        <label><input type="checkbox" required> I confirm this is my own original work and has not been submitted elsewhere.</label>
        <label><input type="checkbox" required> I have reviewed the title, abstract, and author list for accuracy.</label>
        <label><input type="checkbox" required> The uploaded file is the correct, final version of my manuscript.</label>
      </div>

      <div class="form-actions">
        <button type="button" class="btn btn-outline" data-wizard-prev>← Back</button>
        <button type="submit" class="btn btn-primary">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
          Submit Research
        </button>
      </div>

      <div class="wizard-draft-note mt-2">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        <span id="wizard-draft-saved-at">Your progress is autosaved in this browser as you type.</span>
      </div>
    </div>

  </form>
</div>

<script src="/rpo-portal/assets/js/wizard.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
