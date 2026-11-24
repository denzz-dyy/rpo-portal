<?php
/**
 * RPO Portal — Account Management (Super Admin only)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('super_admin');

$page_title = 'Manage Accounts';
$active_nav = 'account_manage';
$db = get_db();
$errors = [];
$values = [];

if (empty($_SESSION['account_csrf'])) {
    $_SESSION['account_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['account_csrf'], $token)) {
        $errors['general'] = 'Your form session expired. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create') {
            $values = [
                'full_name' => trim($_POST['full_name'] ?? ''),
                'username'  => trim($_POST['username'] ?? ''),
                'email'     => trim($_POST['email'] ?? ''),
                'role'      => $_POST['role'] ?? '',
                'college_id'=> trim($_POST['college_id'] ?? ''),
            ];
            $password = $_POST['password'] ?? '';

            if ($values['full_name'] === '') $errors['full_name'] = 'Full name is required.';
            if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $values['username'])) {
                $errors['username'] = 'Use 3–80 letters, numbers, dots, underscores, or hyphens.';
            }
            if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
            if (!in_array($values['role'], ['admin', 'teacher', 'student', 'super_admin'], true)) $errors['role'] = 'Choose a valid role.';
            if (strlen($password) < 8) $errors['password'] = 'Password must be at least 8 characters.';

            if (!$errors) {
                try {
                    $stmt = $db->prepare('INSERT INTO users (username, email, password_hash, full_name, role, college_id) VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([
                        $values['username'], $values['email'], password_hash($password, PASSWORD_DEFAULT),
                        $values['full_name'], $values['role'], $values['college_id'] !== '' ? (int) $values['college_id'] : null,
                    ]);
                    $userId = (int) $db->lastInsertId();
                    log_activity('account_created', 'users', $userId);
                    flash('success', 'Account created successfully.');
                    header('Location: /rpo-portal/accounts/manage.php');
                    exit;
                } catch (PDOException $e) {
                    $errors['general'] = 'That username or email address is already in use.';
                }
            }
        }

        if ($action === 'terminate' && !$errors) {
            $accountId = (int) ($_POST['account_id'] ?? 0);
            if ($accountId === (int) current_user_id()) {
                $errors['general'] = 'You cannot terminate your own account.';
            } elseif ($accountId < 1) {
                $errors['general'] = 'Invalid account selected.';
            } else {
                $stmt = $db->prepare('UPDATE users SET is_active = 0 WHERE id = ? AND is_active = 1');
                $stmt->execute([$accountId]);
                if ($stmt->rowCount()) {
                    log_activity('account_terminated', 'users', $accountId);
                    flash('success', 'Account terminated. The user can no longer sign in.');
                } else {
                    flash('warning', 'That account was already inactive or no longer exists.');
                }
                header('Location: /rpo-portal/accounts/manage.php');
                exit;
            }
        }
    }
}

$accounts = $db->query('SELECT u.id, u.username, u.email, u.full_name, u.role, u.is_active, u.created_at, c.name AS college_name FROM users u LEFT JOIN colleges c ON c.id = u.college_id ORDER BY u.is_active DESC, u.full_name ASC')->fetchAll();
$colleges = $db->query('SELECT * FROM colleges ORDER BY name')->fetchAll();
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Manage Accounts</h1>
  </div>
</div>

<?php if (isset($errors['general'])): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div>
<?php endif; ?>

<div class="card mb-3">
  <h2 class="fw-semibold mb-2">Create Account</h2>
  <form method="POST" data-validate>
    <input type="hidden" name="action" value="create">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['account_csrf']) ?>">
    <div class="form-row">
      <div class="form-group">
        <label for="full_name">Full Name <span class="required">*</span></label>
        <input type="text" id="full_name" name="full_name" required value="<?= htmlspecialchars($values['full_name'] ?? '') ?>" class="<?= isset($errors['full_name']) ? 'error' : '' ?>">
        <?php if (isset($errors['full_name'])): ?><span class="field-error"><?= htmlspecialchars($errors['full_name']) ?></span><?php endif; ?>
      </div>
      <div class="form-group">
        <label for="role">Role <span class="required">*</span></label>
        <select id="role" name="role" required class="<?= isset($errors['role']) ? 'error' : '' ?>">
          <option value="">— Select role —</option>
          <?php foreach (['student' => 'Student', 'teacher' => 'Teacher', 'admin' => 'Admin', 'super_admin' => 'Super Admin'] as $value => $label): ?>
            <option value="<?= $value ?>" <?= ($values['role'] ?? '') === $value ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['role'])): ?><span class="field-error"><?= htmlspecialchars($errors['role']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label for="username">Username <span class="required">*</span></label>
        <input type="text" id="username" name="username" required autocomplete="username" value="<?= htmlspecialchars($values['username'] ?? '') ?>" class="<?= isset($errors['username']) ? 'error' : '' ?>">
        <?php if (isset($errors['username'])): ?><span class="field-error"><?= htmlspecialchars($errors['username']) ?></span><?php endif; ?>
      </div>
      <div class="form-group">
        <label for="email">Email Address <span class="required">*</span></label>
        <input type="email" id="email" name="email" required autocomplete="email" value="<?= htmlspecialchars($values['email'] ?? '') ?>" class="<?= isset($errors['email']) ? 'error' : '' ?>">
        <?php if (isset($errors['email'])): ?><span class="field-error"><?= htmlspecialchars($errors['email']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="form-group">
      <label for="college_id">College / Department <span class="text-muted text-xs">(faculty &amp; students, for the Research Directory)</span></label>
      <select id="college_id" name="college_id">
        <option value="">— Not specified —</option>
        <?php foreach ($colleges as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= (string) ($values['college_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="password">Temporary Password <span class="required">*</span></label>
      <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password" class="<?= isset($errors['password']) ? 'error' : '' ?>">
      <span class="text-xs text-muted">Use at least 8 characters. Share it securely with the account holder.</span>
      <?php if (isset($errors['password'])): ?><span class="field-error"><?= htmlspecialchars($errors['password']) ?></span><?php endif; ?>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Create Account</button></div>
  </form>
</div>

<div class="card">
  <div class="d-flex justify-between align-center mb-2"><h2 class="fw-semibold">All Accounts</h2><span class="text-sm text-muted"><?= count($accounts) ?> total</span></div>
  <div class="table-wrapper">
    <table>
      <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>College/Department</th><th>Status</th><th>Created</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($accounts as $account): ?>
          <tr>
            <td class="fw-semibold"><?= htmlspecialchars($account['full_name']) ?></td>
            <td class="text-sm"><?= htmlspecialchars($account['username']) ?></td>
            <td class="text-sm"><?= htmlspecialchars($account['email']) ?></td>
            <td><span class="badge badge-pending"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $account['role']))) ?></span></td>
            <td class="text-sm"><?= htmlspecialchars($account['college_name'] ?? '—') ?></td>
            <td><span class="badge <?= $account['is_active'] ? 'badge-approved' : 'badge-cancelled' ?>"><?= $account['is_active'] ? 'Active' : 'Terminated' ?></span></td>
            <td class="text-sm text-muted"><?= htmlspecialchars($account['created_at']) ?></td>
            <td>
              <?php if ($account['is_active'] && (int) $account['id'] !== (int) current_user_id()): ?>
                <form method="POST" onsubmit="return confirm('Terminate this account? The user will no longer be able to sign in.');">
                  <input type="hidden" name="action" value="terminate"><input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['account_csrf']) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Terminate</button>
                </form>
              <?php elseif ((int) $account['id'] === (int) current_user_id()): ?>
                <span class="text-xs text-muted">Current account</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
