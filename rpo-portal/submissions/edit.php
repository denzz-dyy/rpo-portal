<?php
/**
 * RPO Portal — Edit / Resubmit a Submission
 * Admin can edit any submission. Students may only edit their own
 * submission while it is in "revisions_needed" status (resubmission).
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$id   = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$role = current_role();
if (!$id) { header('Location: /rpo-portal/submissions/index.php'); exit; }

$db   = get_db();
$stmt = $db->prepare('SELECT * FROM research_submissions WHERE id = ?');
$stmt->execute([$id]);
$sub = $stmt->fetch();
if (!$sub) { http_response_code(404); die('Submission not found.'); }

$can_edit = in_array($role, ['admin', 'super_admin'], true)
    || ($role === 'student' && (int) $sub['student_id'] === current_user_id()
        && $sub['status'] === 'revisions_needed');

if (!$can_edit) {
    flash('error', 'You do not have permission to edit this submission.');
    header('Location: /rpo-portal/submissions/view.php?id=' . $id);
    exit;
}

$errors = [];
$values = $sub;

$new_saved_file = null;   // path of a file saved during this request (cleaned up on failure)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('submission_edit');

    $values['title']    = trim($_POST['title']    ?? '');
    $values['abstract'] = trim($_POST['abstract'] ?? '');
    $values['authors']  = trim($_POST['authors']  ?? '');
    $values['category'] = trim($_POST['category'] ?? '');

    if ($values['title']    === '') $errors['title']    = 'Title is required.';
    if ($values['abstract'] === '') $errors['abstract'] = 'Abstract is required.';
    if ($values['authors']  === '') $errors['authors']  = 'At least one author is required.';
    if ($values['category'] === '') $errors['category'] = 'Category is required.';

    $new_file_path = $sub['file_path'];
    $file = $_FILES['research_file'] ?? null;
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors['research_file'] = 'File upload error. Please try again.';
        } else {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($msg = validate_document_upload($file['tmp_name'], $ext, (int) $file['size'])) {
                $errors['research_file'] = $msg;
            } else {
                $upload_dir     = __DIR__ . '/../uploads/submissions/';
                $new_file_path  = bin2hex(random_bytes(16)) . '.' . $ext;
                if (save_uploaded_file($file['tmp_name'], $upload_dir . $new_file_path)) {
                    $new_saved_file = $upload_dir . $new_file_path;
                } else {
                    $new_file_path = $sub['file_path'];
                    $errors['research_file'] = 'We could not save your file on the server. Please try again.';
                }
            }
        }
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();
            // Lock and re-verify current status inside the transaction so a student
            // resubmission cannot overwrite a concurrent admin/adviser decision.
            $lock = $db->prepare('SELECT status, file_path FROM research_submissions WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $currentRow = $lock->fetch();
            if (!$currentRow) {
                $db->rollBack();
                if ($new_saved_file) @unlink($new_saved_file);
                flash('error', 'This submission no longer exists.');
                header('Location: /rpo-portal/submissions/index.php');
                exit;
            }
            if ($role === 'student' && $currentRow['status'] !== 'revisions_needed') {
                $db->rollBack();
                if ($new_saved_file) @unlink($new_saved_file);
                flash('error', 'This submission status was just updated and can no longer be resubmitted.');
                header('Location: /rpo-portal/submissions/view.php?id=' . $id);
                exit;
            }

            $old_file_path = $currentRow['file_path'];
            $effective_file = $new_saved_file ? $new_file_path : $old_file_path;

            $db->prepare('
                UPDATE research_submissions
                SET title = ?, abstract = ?, authors = ?, category = ?, file_path = ?, updated_at = NOW()
                WHERE id = ?
            ')->execute([$values['title'], $values['abstract'], $values['authors'],
                         $values['category'], $effective_file, $id]);

            // A student resubmission moves the status back to under_review.
            if ($role === 'student' && $currentRow['status'] === 'revisions_needed') {
                $db->prepare('UPDATE research_submissions SET status = "under_review" WHERE id = ?')
                   ->execute([$id]);
                $db->prepare('
                    INSERT INTO submission_status_history (submission_id, status, changed_by, remarks, created_at)
                    VALUES (?, "under_review", ?, "Resubmitted by student.", NOW())
                ')->execute([$id, current_user_id()]);
            }
            $db->commit();

            // Old file is only removed once the new one is safely committed.
            if ($new_saved_file && $old_file_path && $old_file_path !== $effective_file) {
                @unlink(__DIR__ . '/../uploads/submissions/' . basename($old_file_path));
            }

            log_activity('submission_updated', 'research_submissions', $id);
            flash('success', 'Submission updated successfully.');
            header('Location: /rpo-portal/submissions/view.php?id=' . $id);
            exit;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($new_saved_file) @unlink($new_saved_file);
            error_log('submissions/edit.php failed: ' . $e->getMessage());
            flash('error', 'Something went wrong while saving your changes. Nothing was changed — please try again.');
        }
    }
}

$page_title = 'Edit Submission';
$active_nav = 'submissions';

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Edit Submission</h1>
    <p class="page-subtitle">Update the details below and re-save.</p>
  </div>
  <a href="/rpo-portal/submissions/view.php?id=<?= $id ?>" class="btn btn-outline">← Back</a>
</div>

<div class="card">
  <form method="POST" enctype="multipart/form-data" data-validate>
    <?= csrf_field('submission_edit') ?>

    <div class="form-group">
      <label for="title">Research Title <span class="required">*</span></label>
      <input type="text" id="title" name="title" required
             class="<?= isset($errors['title']) ? 'error' : '' ?>"
             value="<?= htmlspecialchars($values['title'] ?? '') ?>">
      <?php if (isset($errors['title'])): ?>
        <span class="field-error"><?= htmlspecialchars($errors['title']) ?></span>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="category">Category <span class="required">*</span></label>
      <select id="category" name="category" required>
        <option value="thesis"         <?= $values['category']==='thesis'?'selected':'' ?>>Thesis</option>
        <option value="capstone"       <?= $values['category']==='capstone'?'selected':'' ?>>Capstone</option>
        <option value="research_paper" <?= $values['category']==='research_paper'?'selected':'' ?>>Research Paper</option>
      </select>
    </div>

    <div class="form-group">
      <label for="authors">Author(s) <span class="required">*</span></label>
      <input type="text" id="authors" name="authors" required
             class="<?= isset($errors['authors']) ? 'error' : '' ?>"
             value="<?= htmlspecialchars($values['authors'] ?? '') ?>">
      <?php if (isset($errors['authors'])): ?>
        <span class="field-error"><?= htmlspecialchars($errors['authors']) ?></span>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="abstract">Abstract <span class="required">*</span></label>
      <textarea id="abstract" name="abstract" required rows="6"
                class="<?= isset($errors['abstract']) ? 'error' : '' ?>"
        ><?= htmlspecialchars($values['abstract'] ?? '') ?></textarea>
      <?php if (isset($errors['abstract'])): ?>
        <span class="field-error"><?= htmlspecialchars($errors['abstract']) ?></span>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="research_file">Replace Research Document (optional, PDF or DOCX, max 20 MB)</label>
      <input type="file" id="research_file" name="research_file" accept=".pdf,.docx"
             class="<?= isset($errors['research_file']) ? 'error' : '' ?>">
      <?php if (isset($errors['research_file'])): ?>
        <span class="field-error"><?= htmlspecialchars($errors['research_file']) ?></span>
      <?php endif; ?>
      <p class="text-muted text-xs mt-1">Current file: <?= htmlspecialchars($sub['file_path'] ?: 'none') ?></p>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Save Changes</button>
      <a href="/rpo-portal/submissions/view.php?id=<?= $id ?>" class="btn btn-outline">Cancel</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
