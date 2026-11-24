<?php
/**
 * RPO Portal — User Profile (all authenticated roles)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$page_title = 'My Profile';
$active_nav = '';
$db = get_db();
$userId = (int) current_user_id();
$errors = [];

$stmt = $db->prepare('SELECT id, username, email, full_name, role, profile_photo, password_hash, created_at FROM users WHERE id = ? AND is_active = 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: /rpo-portal/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid('profile_update', $_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your form session expired. Please try again.';
    } else {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $changingPassword = $newPassword !== '' || $confirmPassword !== '';
        $photo = $_FILES['profile_photo'] ?? null;
        $newPhotoName = $user['profile_photo'];

        if ($fullName === '') $errors['full_name'] = 'Full name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        if ($changingPassword) {
            if (!password_verify($currentPassword, $user['password_hash'])) $errors['current_password'] = 'Current password is incorrect.';
            if (strlen($newPassword) < 8) $errors['new_password'] = 'New password must be at least 8 characters.';
            if ($newPassword !== $confirmPassword) $errors['confirm_password'] = 'Passwords do not match.';
        }
        if ($photo && $photo['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($photo['error'] !== UPLOAD_ERR_OK || $photo['size'] > 2 * 1024 * 1024) {
                $errors['profile_photo'] = 'Choose an image smaller than 2 MB.';
            } else {
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']);
                $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!isset($extensions[$mime]) || !getimagesize($photo['tmp_name'])) {
                    $errors['profile_photo'] = 'Only JPG, PNG, and WebP images are allowed.';
                } else {
                    $newPhotoName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                }
            }
        }

        if (!$errors) {
            try {
                if ($newPhotoName !== $user['profile_photo']) {
                    $uploadDir = __DIR__ . '/../uploads/profiles/';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);
                    if (!move_uploaded_file($photo['tmp_name'], $uploadDir . $newPhotoName)) {
                        throw new RuntimeException('Unable to save the profile image.');
                    }
                }
                if ($changingPassword) {
                    $stmt = $db->prepare('UPDATE users SET full_name = ?, email = ?, profile_photo = ?, password_hash = ? WHERE id = ?');
                    $stmt->execute([$fullName, $email, $newPhotoName, password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
                } else {
                    $stmt = $db->prepare('UPDATE users SET full_name = ?, email = ?, profile_photo = ? WHERE id = ?');
                    $stmt->execute([$fullName, $email, $newPhotoName, $userId]);
                }
                $_SESSION['full_name'] = $fullName;
                $_SESSION['profile_photo'] = $newPhotoName;
                if ($newPhotoName !== $user['profile_photo'] && $user['profile_photo']) {
                    $oldPhoto = __DIR__ . '/../uploads/profiles/' . basename($user['profile_photo']);
                    if (is_file($oldPhoto)) unlink($oldPhoto);
                }
                log_activity('profile_updated', 'users', $userId);
                flash('success', 'Profile updated successfully.');
                header('Location: /rpo-portal/profile/index.php');
                exit;
            } catch (PDOException $e) {
                $errors['email'] = 'That email address is already in use.';
            } catch (RuntimeException $e) {
                $errors['profile_photo'] = $e->getMessage();
            }
        }
        $user['full_name'] = $fullName;
        $user['email'] = $email;
    }
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <span class="breadcrumb-item"><a href="/rpo-portal/index.php">Dashboard</a></span>
  <span class="breadcrumb-sep">/</span>
  <span class="breadcrumb-item active" aria-current="page">My Profile</span>
</nav>

<div class="page-header">
  <div>
    <h1 class="page-title">My Profile</h1>
    <p class="page-subtitle">Manage your account credentials, security settings, and profile details.</p>
  </div>
</div>

<?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div><?php endif; ?>

<div class="card profile-card">
  <div class="profile-card__identity">
    <?php if ($user['profile_photo']): ?>
      <img class="profile-card__avatar profile-card__avatar--image" src="/rpo-portal/uploads/profiles/<?= rawurlencode($user['profile_photo']) ?>" alt="Profile photo">
    <?php else: ?>
      <div class="profile-card__avatar"><?= htmlspecialchars(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
    <?php endif; ?>
    <div><h2><?= htmlspecialchars($user['full_name']) ?></h2><p><?= htmlspecialchars(ucfirst($user['role'])) ?> account</p></div>
  </div>
  <form method="POST" enctype="multipart/form-data" data-validate>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('profile_update')) ?>">
    <div class="form-row">
      <div class="form-group">
        <label for="full_name">Full Name <span class="required">*</span></label>
        <input type="text" id="full_name" name="full_name" required value="<?= htmlspecialchars($user['full_name']) ?>" class="<?= isset($errors['full_name']) ? 'error' : '' ?>">
        <?php if (isset($errors['full_name'])): ?><span class="field-error"><?= htmlspecialchars($errors['full_name']) ?></span><?php endif; ?>
      </div>
      <div class="form-group">
        <label for="email">Email Address <span class="required">*</span></label>
        <input type="email" id="email" name="email" required value="<?= htmlspecialchars($user['email']) ?>" class="<?= isset($errors['email']) ? 'error' : '' ?>">
        <?php if (isset($errors['email'])): ?><span class="field-error"><?= htmlspecialchars($errors['email']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="form-group">
      <label for="profile_photo">Profile Photo</label>
      <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png,image/webp">
      <span class="text-xs text-muted">JPG, PNG, or WebP; maximum file size 2 MB.</span>
      <?php if (isset($errors['profile_photo'])): ?><span class="field-error"><?= htmlspecialchars($errors['profile_photo']) ?></span><?php endif; ?>
    </div>
    <div class="form-row">
      <div class="form-group"><label>Username</label><input type="text" value="<?= htmlspecialchars($user['username']) ?>" readonly></div>
      <div class="form-group"><label>Role</label><input type="text" value="<?= htmlspecialchars(ucfirst($user['role'])) ?>" readonly></div>
    </div>
    <hr class="profile-card__rule">
    <h3 class="profile-card__section-title">Change Password <span>Optional</span></h3>
    <div class="form-row">
      <div class="form-group"><label for="current_password">Current Password</label><input type="password" id="current_password" name="current_password" autocomplete="current-password" class="<?= isset($errors['current_password']) ? 'error' : '' ?>"><?php if (isset($errors['current_password'])): ?><span class="field-error"><?= htmlspecialchars($errors['current_password']) ?></span><?php endif; ?></div>
      <div class="form-group"><label for="new_password">New Password</label><input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password" class="<?= isset($errors['new_password']) ? 'error' : '' ?>"><?php if (isset($errors['new_password'])): ?><span class="field-error"><?= htmlspecialchars($errors['new_password']) ?></span><?php endif; ?></div>
      <div class="form-group"><label for="confirm_password">Confirm New Password</label><input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password" class="<?= isset($errors['confirm_password']) ? 'error' : '' ?>"><?php if (isset($errors['confirm_password'])): ?><span class="field-error"><?= htmlspecialchars($errors['confirm_password']) ?></span><?php endif; ?></div>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save Changes</button></div>
  </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
