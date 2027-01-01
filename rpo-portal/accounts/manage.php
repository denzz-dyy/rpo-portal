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

$roles_list = ['student' => 'Student', 'teacher' => 'Teacher', 'admin' => 'Admin', 'super_admin' => 'Super Admin'];

/** Number of active super admins (the system must always keep at least one). */
function active_super_admin_count(PDO $db): int {
    return (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND is_active = 1")->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid('account_manage', $_POST['csrf_token'] ?? null)) {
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
                    if ($e->getCode() === '23000' || (int) ($e->errorInfo[1] ?? 0) === 1062) {
                        $errors['general'] = 'That username or email address is already in use.';
                    } else {
                        error_log('accounts/manage.php create failed: ' . $e->getMessage());
                        $errors['general'] = 'Could not create the account. Please try again.';
                    }
                }
            }
        }

        if ($action === 'terminate' && !$errors) {
            $accountId = (int) ($_POST['account_id'] ?? 0);
            $target = $db->prepare('SELECT role, is_active FROM users WHERE id = ?');
            $target->execute([$accountId]);
            $t = $target->fetch();
            if ($accountId === (int) current_user_id()) {
                $errors['general'] = 'You cannot terminate your own account.';
            } elseif ($accountId < 1 || !$t) {
                $errors['general'] = 'Invalid account selected.';
            } elseif ($t['role'] === 'super_admin' && $t['is_active'] && active_super_admin_count($db) <= 1) {
                $errors['general'] = 'You cannot terminate the last active Super Admin.';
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

        if ($action === 'reactivate' && !$errors) {
            $accountId = (int) ($_POST['account_id'] ?? 0);
            $stmt = $db->prepare('UPDATE users SET is_active = 1 WHERE id = ? AND is_active = 0');
            $stmt->execute([$accountId]);
            if ($stmt->rowCount()) {
                log_activity('account_reactivated', 'users', $accountId);
                flash('success', 'Account reactivated.');
            } else {
                flash('warning', 'That account is already active or no longer exists.');
            }
            header('Location: /rpo-portal/accounts/manage.php');
            exit;
        }

        if ($action === 'change_role' && !$errors) {
            $accountId = (int) ($_POST['account_id'] ?? 0);
            $newRole   = $_POST['role'] ?? '';
            $target = $db->prepare('SELECT role, is_active FROM users WHERE id = ?');
            $target->execute([$accountId]);
            $t = $target->fetch();
            if (!$t || !isset($roles_list[$newRole])) {
                $errors['general'] = 'Invalid account or role.';
            } elseif ($accountId === (int) current_user_id()) {
                $errors['general'] = 'You cannot change your own role.';
            } elseif ($t['role'] === 'super_admin' && $newRole !== 'super_admin' && $t['is_active'] && active_super_admin_count($db) <= 1) {
                $errors['general'] = 'You cannot demote the last active Super Admin.';
            } elseif ($t['role'] === $newRole) {
                flash('info', 'That account already has this role.');
                header('Location: /rpo-portal/accounts/manage.php');
                exit;
            } else {
                $db->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $accountId]);
                log_activity('account_role_changed', 'users', $accountId);
                notify_user($accountId, 'Your role was updated', 'Your account role is now ' . $roles_list[$newRole] . '. Changes apply the next time your session refreshes.', '/rpo-portal/index.php');
                flash('success', 'Role updated to ' . $roles_list[$newRole] . '.');
                header('Location: /rpo-portal/accounts/manage.php');
                exit;
            }
        }

        if ($action === 'reset_password' && !$errors) {
            $accountId = (int) ($_POST['account_id'] ?? 0);
            $newPass   = $_POST['new_password'] ?? '';
            if (strlen($newPass) < 8) {
                $errors['general'] = 'The new password must be at least 8 characters.';
            } else {
                $stmt = $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $stmt->execute([password_hash($newPass, PASSWORD_DEFAULT), $accountId]);
                if ($stmt->rowCount()) {
                    log_activity('account_password_reset', 'users', $accountId);
                    flash('success', 'Password reset. Share the temporary password with the user securely.');
                } else {
                    flash('warning', 'No change was made — the account was not found.');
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
    <?= csrf_field('account_manage') ?>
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
          <?php foreach ($roles_list as $value => $label): ?>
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
  <div class="filter-bar mb-2">
    <input type="search" id="live-search" placeholder="Search name, username or email…" aria-label="Search accounts">
    <select data-filter="role" aria-label="Filter by role">
      <option value="">All roles</option>
      <?php foreach ($roles_list as $value => $label): ?><option value="<?= $value ?>"><?= $label ?></option><?php endforeach; ?>
    </select>
    <select data-filter="state" aria-label="Filter by status">
      <option value="">Active &amp; terminated</option>
      <option value="active">Active</option>
      <option value="terminated">Terminated</option>
    </select>
  </div>
  <div class="table-wrapper">
    <table>
      <thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>College/Department</th><th>Status</th><th>Created</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($accounts as $account): ?>
          <tr data-search="<?= htmlspecialchars($account['full_name'] . ' ' . $account['username'] . ' ' . $account['email']) ?>"
              data-filters='<?= htmlspecialchars(json_encode(['role' => $account['role'], 'state' => $account['is_active'] ? 'active' : 'terminated']), ENT_QUOTES) ?>'>
            <td class="fw-semibold"><?= htmlspecialchars($account['full_name']) ?></td>
            <td class="text-sm"><?= htmlspecialchars($account['username']) ?></td>
            <td class="text-sm"><?= htmlspecialchars($account['email']) ?></td>
            <td><span class="badge badge-pending"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $account['role']))) ?></span></td>
            <td class="text-sm"><?= htmlspecialchars($account['college_name'] ?? '—') ?></td>
            <td><span class="badge <?= $account['is_active'] ? 'badge-approved' : 'badge-cancelled' ?>"><?= $account['is_active'] ? 'Active' : 'Terminated' ?></span></td>
            <td class="text-sm text-muted"><?= htmlspecialchars($account['created_at']) ?></td>
            <td>
              <?php $isSelf = (int) $account['id'] === (int) current_user_id(); ?>
              <?php if ($isSelf): ?>
                <span class="text-xs text-muted">Current account</span>
              <?php else: ?>
                <div class="table-actions">
                  <?php if ($account['is_active']): ?>
                    <form method="POST" class="d-flex gap-1 align-center">
                      <?= csrf_field('account_manage') ?>
                      <input type="hidden" name="action" value="change_role">
                      <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                      <select name="role" aria-label="Role for <?= htmlspecialchars($account['full_name']) ?>" onchange="if(confirm('Change this account\'s role?')){this.form.submit();}else{this.value='<?= htmlspecialchars($account['role']) ?>';}">
                        <?php foreach ($roles_list as $value => $label): ?>
                          <option value="<?= $value ?>" <?= $account['role'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                      </select>
                    </form>
                    <button type="button" class="btn btn-outline btn-sm" data-reset-pw="<?= (int) $account['id'] ?>" data-name="<?= htmlspecialchars($account['full_name']) ?>">Reset password</button>
                    <form method="POST" onsubmit="return confirm('Terminate this account? The user will no longer be able to sign in.');">
                      <?= csrf_field('account_manage') ?>
                      <input type="hidden" name="action" value="terminate"><input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                      <button type="submit" class="btn btn-danger btn-sm">Terminate</button>
                    </form>
                  <?php else: ?>
                    <form method="POST">
                      <?= csrf_field('account_manage') ?>
                      <input type="hidden" name="action" value="reactivate"><input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                      <button type="submit" class="btn btn-outline btn-sm">Reactivate</button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<dialog class="rpo-dialog" id="reset-pw-dialog" aria-labelledby="reset-pw-title">
  <form method="POST" id="reset-pw-form" autocomplete="off">
    <?= csrf_field('account_manage') ?>
    <input type="hidden" name="action" value="reset_password">
    <input type="hidden" name="account_id" id="reset-pw-id" value="">
    <div class="rpo-dialog__header">
      <h2 id="reset-pw-title" class="fw-semibold">Reset password</h2>
      <button type="button" class="rpo-dialog__close" data-dialog-close aria-label="Close">&times;</button>
    </div>
    <div class="rpo-dialog__body">
      <p class="text-sm text-muted mb-2" id="reset-pw-name"></p>
      <label for="reset-pw-input" class="fw-semibold text-sm">New temporary password <span class="required">*</span></label>
      <input type="password" id="reset-pw-input" name="new_password" minlength="8" required autocomplete="new-password" style="width:100%;margin-top:6px">
      <span class="text-xs text-muted">At least 8 characters. Share it securely with the account holder.</span>
    </div>
    <div class="rpo-dialog__footer">
      <button type="button" class="btn btn-outline" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary">Reset password</button>
    </div>
  </form>
</dialog>
<script>
(function () {
  const dlg = document.getElementById('reset-pw-dialog');
  document.querySelectorAll('[data-reset-pw]').forEach(btn => btn.addEventListener('click', () => {
    document.getElementById('reset-pw-id').value = btn.dataset.resetPw;
    document.getElementById('reset-pw-name').textContent = 'Account: ' + btn.dataset.name;
    document.getElementById('reset-pw-input').value = '';
    dlg.showModal();
    document.getElementById('reset-pw-input').focus();
  }));
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
