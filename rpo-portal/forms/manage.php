<?php
/**
 * RPO Portal — Form Management (Admin only)
 * Upload, replace (version), and archive forms.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin']);

$page_title = 'Manage Forms';
$active_nav = 'form_manage';

$errors = [];
$values = [];
$db = get_db();
$editing_form = null;

// Opening a current form in edit mode is also the place to upload its next
// version. The existing file is retained in version history automatically.
$edit_id = (int) ($_GET['edit'] ?? 0);
if ($edit_id > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $edit_stmt = $db->prepare('SELECT f.*, fv.version_number FROM forms f JOIN form_versions fv ON fv.id = f.current_version_id WHERE f.id = ?');
    $edit_stmt->execute([$edit_id]);
    $editing_form = $edit_stmt->fetch();
    if (!$editing_form) {
        flash('error', 'Form not found.');
        header('Location: /rpo-portal/forms/manage.php');
        exit;
    }
    $values = [
        'form_code'   => $editing_form['form_code'],
        'name'        => $editing_form['name'],
        'category_id' => (int) $editing_form['category_id'],
    ];
}

// Process form creation and updates,
// including document uploads and version
// history management.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_is_valid('form_manage', $_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your form session expired. Please try again.';
    } elseif ($action === 'upload') {
        $values['form_code']   = strtoupper(trim($_POST['form_code']   ?? ''));
        $values['name']        = trim($_POST['name']        ?? '');
        $values['category_id'] = (int)($_POST['category_id'] ?? 0);
        $form_id               = (int)($_POST['form_id']    ?? 0); // 0 = new form

        if ($values['form_code'] === '') $errors['form_code'] = 'Form code is required.';
        if ($values['name']      === '') $errors['name']      = 'Form name is required.';
        if (!$values['category_id'])     $errors['category_id']= 'Category is required.';

        $editing_form = null;
        if ($form_id) {
            $edit_stmt = $db->prepare('SELECT f.*, fv.version_number FROM forms f JOIN form_versions fv ON fv.id = f.current_version_id WHERE f.id = ?');
            $edit_stmt->execute([$form_id]);
            $editing_form = $edit_stmt->fetch();
            if (!$editing_form) $errors['general'] = 'The form you are editing no longer exists.';
        }

        if (empty($errors)) {
            $duplicate = $db->prepare('SELECT id FROM forms WHERE form_code = ? AND id <> ?');
            $duplicate->execute([$values['form_code'], $form_id]);
            if ($duplicate->fetch()) $errors['form_code'] = 'That form code is already in use.';
        }

        $file = $_FILES['form_file'] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $errors['form_file'] = 'Please upload the form file.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors['form_file'] = 'Upload error, please try again.';
        } else {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            // Verifies the real file content (MIME + signature), not just the filename.
            if ($msg = validate_document_upload($file['tmp_name'], $ext, (int) $file['size'])) {
                $errors['form_file'] = $msg;
            }
        }

        if (empty($errors)) {
            $upload_dir = __DIR__ . '/../uploads/forms/';
            $filename   = bin2hex(random_bytes(16)) . '.' . $ext;

            if (!save_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                $errors['form_file'] = 'We could not save the file on the server. Please try again.';
            } else {
                try {
                    // Version archive + new version + form pointer are one atomic change.
                    $db->beginTransaction();
                    if ($form_id) {
                        $db->prepare('UPDATE form_versions SET is_current=0 WHERE form_id=?')
                           ->execute([$form_id]);
                        $db->prepare('INSERT INTO form_versions (form_id, version_number, file_path,
                                      uploaded_by, uploaded_at, is_current)
                                      SELECT form_id, version_number+1, ?, ?, NOW(), 1
                                      FROM form_versions WHERE form_id=? ORDER BY version_number DESC LIMIT 1')
                           ->execute([$filename, current_user_id(), $form_id]);
                        $new_ver_id = $db->lastInsertId();
                        $db->prepare('UPDATE forms SET form_code=?, name=?, category_id=?, current_version_id=? WHERE id=?')
                           ->execute([$values['form_code'], $values['name'], $values['category_id'], $new_ver_id, $form_id]);
                        $db->commit();
                        log_activity('form_updated', 'forms', $form_id);
                        $success_msg = 'New form version uploaded successfully!';
                    } else {
                        $db->prepare('INSERT INTO forms (form_code, name, category_id) VALUES (?,?,?)')
                           ->execute([$values['form_code'], $values['name'], $values['category_id']]);
                        $form_id = (int) $db->lastInsertId();
                        $db->prepare('INSERT INTO form_versions
                                      (form_id, version_number, file_path, uploaded_by, uploaded_at, is_current)
                                      VALUES (?,1,?,?,NOW(),1)')
                           ->execute([$form_id, $filename, current_user_id()]);
                        $new_ver_id = $db->lastInsertId();
                        $db->prepare('UPDATE forms SET current_version_id=? WHERE id=?')
                           ->execute([$new_ver_id, $form_id]);
                        $db->commit();
                        log_activity('form_uploaded', 'forms', $form_id);
                        $success_msg = 'Form uploaded successfully!';
                    }
                    flash('success', $success_msg);
                    header('Location: /rpo-portal/forms/manage.php');
                    exit;
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    @unlink($upload_dir . $filename);
                    error_log('forms/manage.php upload failed: ' . $e->getMessage());
                    $errors['general'] = 'The form could not be saved. Nothing was changed — please try again.';
                }
            }
        }
    }
}

$forms = $db->query('SELECT f.*, fc.name AS cat_name, fv.version_number
    FROM forms f JOIN form_categories fc ON fc.id=f.category_id
    JOIN form_versions fv ON fv.id=f.current_version_id
    ORDER BY f.form_code')->fetchAll();
$categories = get_db()->query('SELECT * FROM form_categories ORDER BY name')->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Manage Forms</h1>
  </div>
  <div class="d-flex gap-2"><a href="/rpo-portal/forms/requests.php" class="btn btn-primary">Access Requests</a><a href="/rpo-portal/forms/index.php" class="btn btn-outline">← Forms Library</a></div>
</div>

<!-- Upload Form / New Version -->
<div class="card mb-3">
  <div class="d-flex justify-between align-center gap-2 mb-2 flex-wrap">
    <div>
      <h2 class="fw-semibold"><?= $editing_form ? 'Edit Form & Upload New Version' : 'Upload New Form' ?></h2>
      <?php if ($editing_form): ?>
        <p class="text-muted text-sm">You are replacing v<?= (int) $editing_form['version_number'] ?>. Uploading a file below will create v<?= (int) $editing_form['version_number'] + 1 ?> and preserve the older version in history.</p>
      <?php endif; ?>
    </div>
    <?php if ($editing_form): ?><a href="/rpo-portal/forms/manage.php" class="btn btn-outline btn-sm">Cancel Edit</a><?php endif; ?>
  </div>
  <?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div><?php endif; ?>
  <form method="POST" enctype="multipart/form-data" data-validate>
    <input type="hidden" name="action" value="upload">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('form_manage')) ?>">
    <?php if ($editing_form): ?><input type="hidden" name="form_id" value="<?= (int) $editing_form['id'] ?>"><?php endif; ?>

    <div class="form-row">
      <div class="form-group">
        <label for="form_code">Form Code <span class="required">*</span></label>
        <input type="text" id="form_code" name="form_code" required
               placeholder="e.g. RPO Form 16.1"
               class="<?= isset($errors['form_code']) ? 'error' : '' ?>"
               value="<?= htmlspecialchars($values['form_code'] ?? '') ?>">
        <?php if (isset($errors['form_code'])): ?>
          <span class="field-error"><?= htmlspecialchars($errors['form_code']) ?></span>
        <?php endif; ?>
      </div>
      <div class="form-group">
        <label for="category_id">Stage / Category <span class="required">*</span></label>
        <select id="category_id" name="category_id" required
                class="<?= isset($errors['category_id']) ? 'error' : '' ?>">
          <option value="">— Select —</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['id'] ?>"
              <?= ($values['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['category_id'])): ?>
          <span class="field-error"><?= htmlspecialchars($errors['category_id']) ?></span>
        <?php endif; ?>
      </div>
    </div>

    <div class="form-group">
      <label for="name">Form Title <span class="required">*</span></label>
      <input type="text" id="name" name="name" required
             placeholder="e.g. IR Concept Paper Form"
             class="<?= isset($errors['name']) ? 'error' : '' ?>"
             value="<?= htmlspecialchars($values['name'] ?? '') ?>">
      <?php if (isset($errors['name'])): ?>
        <span class="field-error"><?= htmlspecialchars($errors['name']) ?></span>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="form_file">
        Form File (PDF or DOCX) <span class="required">*</span>
      </label>
      <input type="file" id="form_file" name="form_file" accept=".pdf,.docx"
             class="<?= isset($errors['form_file']) ? 'error' : '' ?>">
      <?php if (isset($errors['form_file'])): ?>
        <span class="field-error"><?= htmlspecialchars($errors['form_file']) ?></span>
      <?php endif; ?>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= $editing_form ? 'Upload v' . ((int) $editing_form['version_number'] + 1) : 'Upload Form' ?></button>
    </div>
  </form>
</div>

<!-- Existing Forms Table -->
<div class="card">
  <h2 class="fw-semibold mb-2">Current Forms</h2>
  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>Code</th><th>Title</th><th>Category</th><th>Version</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($forms)): ?>
        <tr><td colspan="5">
          <div class="empty-state"><h3>No forms yet</h3><p>Upload your first form above.</p></div>
        </td></tr>
        <?php else: ?>
          <?php foreach ($forms as $f): ?>
          <tr>
            <td class="fw-semibold"><?= htmlspecialchars($f['form_code']) ?></td>
            <td><?= htmlspecialchars($f['name']) ?></td>
            <td><?= htmlspecialchars($f['cat_name']) ?></td>
            <td class="text-muted text-sm">v<?= htmlspecialchars($f['version_number']) ?></td>
            <td>
              <div class="table-actions">
                <a href="/rpo-portal/forms/manage.php?edit=<?= (int)$f['id'] ?>"
                   class="btn btn-primary btn-sm">Edit / Add Version</a>
                <a href="/rpo-portal/forms/versions.php?id=<?= (int)$f['id'] ?>"
                   class="btn btn-outline btn-sm">Version History</a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
