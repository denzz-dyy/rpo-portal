<?php
/**
 * RPO Portal — Notifications
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all') {
    if (csrf_is_valid('notifications', $_POST['csrf_token'] ?? null)) {
        mark_all_notifications_read();
    }
    header('Location: /rpo-portal/notifications/index.php');
    exit;
}

$db = get_db();
$stmt = $db->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([current_user_id()]);
$notifications = $stmt->fetchAll();

$page_title = 'Notifications';
$active_nav = 'notifications';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Notifications</h1>
    <p class="page-subtitle">Updates on your submissions, requests, and bookings.</p>
  </div>
  <?php if (array_filter($notifications, fn($n) => !$n['is_read'])): ?>
    <form method="POST">
      <input type="hidden" name="action" value="mark_all">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('notifications')) ?>">
      <button type="submit" class="btn btn-outline">Mark all as read</button>
    </form>
  <?php endif; ?>
</div>

<div class="card card--flush">
  <?php if (!$notifications): ?>
    <div class="empty-state">You have no notifications yet.</div>
  <?php else: foreach ($notifications as $n): ?>
    <a class="notif-page-item <?= $n['is_read'] ? '' : 'is-unread' ?>"
       href="/rpo-portal/notifications/open.php?id=<?= (int) $n['id'] ?>">
      <span class="notif-page-item__dot"></span>
      <span class="notif-page-item__body">
        <span class="notif-page-item__title"><?= htmlspecialchars($n['title']) ?></span>
        <span class="notif-page-item__message"><?= htmlspecialchars($n['message']) ?></span>
        <span class="notif-page-item__time"><?= date('F j, Y g:i a', strtotime($n['created_at'])) ?></span>
      </span>
    </a>
  <?php endforeach; endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
