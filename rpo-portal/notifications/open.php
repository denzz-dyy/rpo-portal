<?php
/**
 * RPO Portal — Open a single notification.
 * Marks it read (only if it belongs to the current user) and redirects
 * to its target link, or back to the notifications list.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$id = (int) ($_GET['id'] ?? 0);
$db = get_db();

$stmt = $db->prepare('SELECT * FROM notifications WHERE id = ? AND user_id = ?');
$stmt->execute([$id, current_user_id()]);
$notification = $stmt->fetch();

if ($notification) {
    if (!$notification['is_read']) {
        $db->prepare('UPDATE notifications SET is_read = 1 WHERE id = ?')->execute([$id]);
    }
    header('Location: ' . ($notification['link'] ?: '/rpo-portal/notifications/index.php'));
    exit;
}

header('Location: /rpo-portal/notifications/index.php');
exit;
