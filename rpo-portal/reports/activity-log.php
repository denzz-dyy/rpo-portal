<?php
/**
 * RPO Portal — Activity Log (Admin only)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin']);

$page_title = 'Activity Log';
$active_nav = 'activity_log';

$db = get_db();
$user_filter   = (int) ($_GET['user_id']    ?? 0);
$action_filter = trim($_GET['action_type'] ?? '');
$module_filter = trim($_GET['module']      ?? '');
$date_from     = trim($_GET['date_from']   ?? '');
$date_to       = trim($_GET['date_to']     ?? '');

$sql = '
    SELECT al.*, u.full_name AS actor_name
    FROM activity_log al
    JOIN users u ON u.id = al.user_id
    WHERE 1=1
';
$params = [];
if ($user_filter)   { $sql .= ' AND al.user_id = ?';    $params[] = $user_filter; }
if ($action_filter) { $sql .= ' AND al.action_type = ?'; $params[] = $action_filter; }
if ($module_filter) { $sql .= ' AND al.ref_table = ?';   $params[] = $module_filter; }
if ($date_from)      { $sql .= ' AND al.created_at >= ?'; $params[] = $date_from . ' 00:00:00'; }
if ($date_to)        { $sql .= ' AND al.created_at <= ?'; $params[] = $date_to . ' 23:59:59'; }
$sql .= ' ORDER BY al.created_at DESC LIMIT 200';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$users   = $db->query('SELECT id, full_name FROM users ORDER BY full_name')->fetchAll();
$modules = $db->query('SELECT DISTINCT ref_table FROM activity_log WHERE ref_table IS NOT NULL ORDER BY ref_table')->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Activity Log</h1>
  </div>
  <a href="/rpo-portal/reports/index.php" class="btn btn-outline">← Reports</a>
</div>

<div class="card">
  <form method="GET" class="filter-bar mb-2">
    <input type="search" id="live-search" placeholder="Search by user or action…">
    <select data-filter="action_type" name="action_type_live">
      <option value="">All Actions (this page)</option>
      <option value="login">Login</option>
      <option value="submission_created">Submission Created</option>
      <option value="status_changed">Status Changed</option>
      <option value="form_uploaded">Form Uploaded</option>
      <option value="booking_requested">Booking Requested</option>
      <option value="booking_approved">Booking Approved</option>
      <option value="booking_rejected">Booking Rejected</option>
    </select>

    <select name="user_id" onchange="this.form.submit()">
      <option value="">All Users</option>
      <?php foreach ($users as $u): ?>
        <option value="<?= (int) $u['id'] ?>" <?= $user_filter === (int) $u['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($u['full_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <select name="module" onchange="this.form.submit()">
      <option value="">All Modules</option>
      <?php foreach ($modules as $m): ?>
        <option value="<?= htmlspecialchars($m) ?>" <?= $module_filter === $m ? 'selected' : '' ?>>
          <?= htmlspecialchars(ucwords(str_replace('_',' ',$m))) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" title="From date" onchange="this.form.submit()">
    <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" title="To date" onchange="this.form.submit()">

    <button type="submit" class="btn btn-outline btn-sm">Apply</button>
    <?php if ($user_filter || $action_filter || $module_filter || $date_from || $date_to): ?>
      <a href="/rpo-portal/reports/activity-log.php" class="btn btn-outline btn-sm">Clear Filters</a>
    <?php endif; ?>
  </form>

  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>Timestamp</th><th>User</th><th>Action</th><th>Record</th></tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
        <tr id="table-empty"><td colspan="4">
          <div class="empty-state"><h3>No activity recorded yet</h3></div>
        </td></tr>
        <?php else: ?>
          <?php foreach ($logs as $l): ?>
          <tr data-search="<?= htmlspecialchars($l['actor_name'].' '.$l['action_type']) ?>"
              data-filters='<?= json_encode(['action_type'=>$l['action_type']]) ?>'>
            <td class="text-sm text-muted"><?= htmlspecialchars($l['created_at']) ?></td>
            <td><?= htmlspecialchars($l['actor_name']) ?></td>
            <td class="text-sm"><?= htmlspecialchars(ucwords(str_replace('_',' ',$l['action_type']))) ?></td>
            <td class="text-sm text-muted">
              <?= htmlspecialchars($l['ref_table'] ?? '') ?>
              <?= $l['ref_id'] ? '#'.(int)$l['ref_id'] : '' ?>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
