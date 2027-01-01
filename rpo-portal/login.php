<?php
/**
 * RPO Portal — Login
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// Handle user authentication and redirect
// Already logged in → go to dashboard
if (is_logged_in()) {
    header('Location: /rpo-portal/index.php');
    exit;
}

$error = '';

// Simple per-session throttle: 5 failed attempts → 60-second pause..
$max_attempts = 5;
$lock_seconds = 60;
$locked_for   = 0;
if (!empty($_SESSION['login_locked_until']) && $_SESSION['login_locked_until'] > time()) {
    $locked_for = (int) $_SESSION['login_locked_until'] - time();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if (!csrf_is_valid('login', $_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try signing in again.';
    } elseif ($locked_for > 0) {
        $error = 'Too many failed attempts. Please wait ' . $locked_for . ' seconds and try again.';
    } elseif ($identifier === '' || $password === '') {
        $error = 'Username/email and password are required.';
    } else {
        try {
            $db  = get_db();
            $sql = 'SELECT id, full_name, role, profile_photo, password_hash
                    FROM users
                    WHERE (username = ? OR email = ?) AND is_active = 1
                    LIMIT 1';
            $stmt = $db->prepare($sql);
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                unset($_SESSION['login_attempts'], $_SESSION['login_locked_until'], $_SESSION['csrf_login']);
                $_SESSION['user_id']   = (int) $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role']      = $user['role'];
                $_SESSION['profile_photo'] = $user['profile_photo'];
                $_SESSION['verified_at']   = time();
                log_activity('login', 'users', (int) $user['id']);
                header('Location: /rpo-portal/index.php');
                exit;
            } else {
                $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
                if ($_SESSION['login_attempts'] >= $max_attempts) {
                    $_SESSION['login_attempts']     = 0;
                    $_SESSION['login_locked_until'] = time() + $lock_seconds;
                    $error = 'Too many failed attempts. Please wait ' . $lock_seconds . ' seconds and try again.';
                } else {
                    $error = 'Invalid credentials. Please try again.';
                }
            }
        } catch (PDOException $e) {
            // Log the real error for debugging, but never expose infra details to the client.
            error_log('login.php DB error: ' . $e->getMessage());
            $error = 'Something went wrong. Please try again in a moment.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — RPO Portal</title>
  <link rel="icon" type="image/png" href="/rpo-portal/assets/images/logo.png">
  <link rel="stylesheet" href="/rpo-portal/assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body>
<div class="login-page">
  <div class="login-card">

    <!-- Branding Panel -->
    <div class="login-brand">
      <img src="/rpo-portal/assets/images/logo.png" alt="Cor Jesu College seal" class="login-logo">
      <div class="login-brand-eyebrow">Cor Jesu College</div>
      <h1>Research &amp; Publication Office</h1>
    </div>

    <!-- Form Panel -->
    <div class="login-form-panel">
      <h2 class="login-form-login-title">Log In</h2>
      <?= render_flash() ?>
      <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
        <!-- Username or Email Field -->
      <form method="POST" action="/rpo-portal/login.php" data-validate>
        <?= csrf_field('login') ?>
        <div class="form-group">
          <label for="identifier">Username or Email <span class="required">*</span></label>
          <div class="input-icon-wrap">
            <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
            </svg>
            <input type="text" id="identifier" name="identifier" required
                   value="<?= htmlspecialchars($_POST['identifier'] ?? '') ?>"
                   placeholder="username or email@cjc.edu.ph" autofocus>
          </div>
        </div>
        <!-- Password Field -->
        <div class="form-group">
          <label for="password">Password <span class="required">*</span></label>
          <div class="input-icon-wrap">
            <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <input type="password" id="password" name="password" required
                   placeholder="••••••••">
            <button type="button" class="input-icon-toggle" id="toggle-password" aria-label="Show password">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/><circle cx="12" cy="12" r="3"/>
              </svg>
            </button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary"<?= $locked_for > 0 ? ' disabled' : '' ?>>Sign in</button>
      </form>
        <!-- Form Footer -->
      <div class="login-form-footer">
        <span>Secured portal</span>
        <span class="login-form-footer-dot"></span>
        <a href="/rpo-portal/privacy.php">Data Privacy Notice</a>
        <span class="login-form-footer-dot"></span>
        <a href="https://www.cjc.edu.ph/" target="_blank" rel="noopener noreferrer">Cor Jesu College &copy; <?= date('Y') ?></a>
      </div>
    </div>

  </div>
</div>
<script src="/rpo-portal/assets/js/app.js"></script>
<script>
  const toggleBtn = document.getElementById('toggle-password');
  const pwdInput  = document.getElementById('password');
  if (toggleBtn && pwdInput) {
    toggleBtn.addEventListener('click', () => {
      const show = pwdInput.type === 'password';
      pwdInput.type = show ? 'text' : 'password';
      toggleBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      toggleBtn.classList.toggle('is-visible', show);
    });
  }
</script>
</body>
</html>
