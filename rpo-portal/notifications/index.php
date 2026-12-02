<?php
/**
 * RPO Portal — Notifications
 * Unread/All filter, paging, per-item mark read/unread + delete, bulk actions.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$db  = get_db();
$uid = current_user_id();

$filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';
$page   = max(1, (int) ($_GET['page'] ?? 1));
$per    = 15;

// ── Actions (all POST + CSRF) ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('notifications', '/rpo-portal/notifications/index.php');
    $action = $_POST['action'] ?? '';
    $nid    = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'mark_all') {
            mark_all_notifications_read();
            flash('success', 'All notifications marked as read.');
        } elseif ($action === 'toggle' && $nid) {
            $db->prepare('UPDATE notifications SET is_read = 1 - is_read WHERE id = ? AND user_id = ?')
               ->execute([$nid, $uid]);
        } elseif ($action === 'delete' && $nid) {
            $db->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?')->execute([$nid, $uid]);
            flash('success', 'Notification deleted.');
        } elseif ($action === 'clear_read') {
            $n = $db->prepare('DELETE FROM notifications WHERE user_id = ? AND is_read = 1');
            $n->execute([$uid]);
            flash('success', $n->rowCount() . ' read notification(s) cleared.');
        }
    } catch (Throwable $e) {
        error_log('notifications action failed: ' . $e->getMessage());
        flash('error', 'That action could not be completed. Please try again.');
    }
    $back = '/rpo-portal/notifications/index.php?filter=' . $filter . ($page > 1 ? '&page=' . $page : '');
    header('Location: ' . $back);
    exit;
}

// ── Counts + page of results ────────────────────────────────
$counts = $db->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(is_read = 0), 0) AS unread FROM notifications WHERE user_id = ?');
$counts->execute([$uid]);
$c = $counts->fetch();
$total_all = (int) $c['total'];
$total_unread = (int) $c['unread'];
$total_shown  = $filter === 'unread' ? $total_unread : $total_all;
$pages = max(1, (int) ceil($total_shown / $per));
$page  = min($page, $pages);

$sql = 'SELECT * FROM notifications WHERE user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '')
     . ' ORDER BY created_at DESC, id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per);
$stmt = $db->prepare($sql);
$stmt->execute([$uid]);
$notifications = $stmt->fetchAll();

/** "5 minutes ago" style label with the full date available as a tooltip. */
function notif_ago(string $ts): string {
    $diff = time() - strtotime($ts);
    if ($diff < 60)     return 'Just now';
    if ($diff < 3600)   return floor($diff / 60) . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' day' . (floor($diff / 86400) > 1 ? 's' : '') . ' ago';
    return date('M j, Y', strtotime($ts));
}

$page_title = 'Notifications';
$active_nav = 'notifications';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Notifications</h1>
    <p class="page-subtitle">Updates on your submissions, requests, and bookings.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($total_unread > 0): ?>
      <form method="POST">
        <?= csrf_field('notifications') ?>
        <input type="hidden" name="action" value="mark_all">
        <button type="submit" class="btn btn-outline">Mark all as read</button>
      </form>
    <?php endif; ?>
    <?php if ($total_all - $total_unread > 0): ?>
      <form method="POST" onsubmit="return confirm('Delete all notifications you have already read?');">
        <?= csrf_field('notifications') ?>
        <input type="hidden" name="action" value="clear_read">
        <button type="submit" class="btn btn-outline">Clear read</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<!-- Filter tabs -->
<div class="d-flex gap-1 mb-2" role="tablist" aria-label="Notification filter">
  <a class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-outline' ?>" href="?filter=all" role="tab" aria-selected="<?= $filter === 'all' ? 'true' : 'false' ?>">All (<?= $total_all ?>)</a>
  <a class="btn btn-sm <?= $filter === 'unread' ? 'btn-primary' : 'btn-outline' ?>" href="?filter=unread" role="tab" aria-selected="<?= $filter === 'unread' ? 'true' : 'false' ?>">Unread (<?= $total_unread ?>)</a>
</div>

<div class="card card--flush">
  <?php if (!$notifications): ?>
    <div class="empty-state">
      <?= $filter === 'unread' ? 'You\'re all caught up — no unread notifications.' : 'You have no notifications yet.' ?>
    </div>
  <?php else: foreach ($notifications as $n): ?>
    <div class="notif-page-row">
      <a class="notif-page-item <?= $n['is_read'] ? '' : 'is-unread' ?>"
         href="/rpo-portal/notifications/open.php?id=<?= (int) $n['id'] ?>">
        <span class="notif-page-item__dot" aria-label="<?= $n['is_read'] ? 'Read' : 'Unread' ?>"></span>
        <span class="notif-page-item__body">
          <span class="notif-page-item__title"><?= htmlspecialchars($n['title']) ?></span>
          <span class="notif-page-item__message"><?= htmlspecialchars($n['message']) ?></span>
          <span class="notif-page-item__time" title="<?= htmlspecialchars(date('F j, Y g:i a', strtotime($n['created_at']))) ?>"><?= htmlspecialchars(notif_ago($n['created_at'])) ?></span>
        </span>
      </a>
      <div class="notif-page-actions">
        <form method="POST">
          <?= csrf_field('notifications') ?>
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
          <button type="submit" class="btn btn-outline btn-sm"><?= $n['is_read'] ? 'Mark unread' : 'Mark read' ?></button>
        </form>
        <form method="POST" onsubmit="return confirm('Delete this notification?');">
          <?= csrf_field('notifications') ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
          <button type="submit" class="btn btn-outline btn-sm" aria-label="Delete notification">Delete</button>
        </form>
      </div>
    </div>
  <?php endforeach; endif; ?>
</div>

<?php if ($pages > 1): ?>
<div class="d-flex justify-between align-center gap-2 mt-2 flex-wrap">
  <span class="text-sm text-muted">Page <?= $page ?> of <?= $pages ?></span>
  <div class="d-flex gap-1">
    <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="?filter=<?= $filter ?>&amp;page=<?= $page - 1 ?>">← Newer</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-outline btn-sm" href="?filter=<?= $filter ?>&amp;page=<?= $page + 1 ?>">Older →</a><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
