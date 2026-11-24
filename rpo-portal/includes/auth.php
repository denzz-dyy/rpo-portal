<?php
/**
 * RPO Portal — Auth & Session Helpers
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ── Guards ─────────────────────────────────────────────────── */

/**
 * Redirect to login if the user is not authenticated.
 * Call at the top of every protected page.
 */
function require_auth(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: /rpo-portal/login.php');
        exit;
    }
}

/**
 * Require a specific role (or array of roles).
 * Redirects to dashboard with an error if role does not match.
 */
function require_role(string|array $roles): void {
    require_auth();
    $roles = (array) $roles;
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        $_SESSION['flash_error'] = 'You do not have permission to access that page.';
        header('Location: /rpo-portal/index.php');
        exit;
    }
}

/* ── Session Helpers ────────────────────────────────────────── */

/** True if there is an active authenticated session. */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

/** Current logged-in user's role, or null. */
function current_role(): ?string {
    return $_SESSION['role'] ?? null;
}

/** Current logged-in user's ID, or null. */
function current_user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/** Current logged-in user's display name, or Guest. */
function current_user_name(): string {
    return $_SESSION['full_name'] ?? 'Guest';
}

/** Current user's profile image filename, or null if none was uploaded. */
function current_user_photo(): ?string {
    return $_SESSION['profile_photo'] ?? null;
}

/** Return a per-purpose CSRF token, creating it when needed. */
function csrf_token(string $purpose): string {
    $key = 'csrf_' . $purpose;
    if (empty($_SESSION[$key])) {
        $_SESSION[$key] = bin2hex(random_bytes(32));
    }
    return $_SESSION[$key];
}

/** Check a submitted CSRF token for a purpose. */
function csrf_is_valid(string $purpose, ?string $token): bool {
    $key = 'csrf_' . $purpose;
    return isset($_SESSION[$key]) && is_string($token)
        && hash_equals($_SESSION[$key], $token);
}

/* ── Activity Logging ───────────────────────────────────────── */

/**
 * Record an action in the activity_log table for the current user.
 * Call this right after any meaningful create/update/approve/etc action.
 */
function log_activity(string $action_type, ?string $ref_table = null, ?int $ref_id = null): void {
    $user_id = current_user_id();
    if (!$user_id) return;
    try {
        $db = get_db();
        $stmt = $db->prepare(
            'INSERT INTO activity_log (user_id, action_type, ref_table, ref_id, created_at)
             VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$user_id, $action_type, $ref_table, $ref_id]);
    } catch (Throwable $e) {
        // Never let logging failures break the primary action.
        error_log('log_activity failed: ' . $e->getMessage());
    }
}

/* ── Notifications ──────────────────────────────────────────── */

/**
 * Send a notification to a user (e.g. "your form is ready to pick up").
 * Call this right after the action that should trigger it — usually
 * when an admin marks something as done/approved.
 */
function notify_user(int $user_id, string $title, string $message, ?string $link = null): void {
    try {
        $db = get_db();
        $stmt = $db->prepare(
            'INSERT INTO notifications (user_id, title, message, link, created_at)
             VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$user_id, $title, $message, $link]);
    } catch (Throwable $e) {
        // Never let a notification failure break the primary action.
        error_log('notify_user failed: ' . $e->getMessage());
    }
}

/** Number of unread notifications for the current user. */
function unread_notification_count(): int {
    $user_id = current_user_id();
    if (!$user_id) return 0;
    try {
        $stmt = get_db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$user_id]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('unread_notification_count failed: ' . $e->getMessage());
        return 0;
    }
}

/** Most recent notifications for the current user (read and unread), newest first. */
function recent_notifications(int $limit = 8): array {
    $user_id = current_user_id();
    if (!$user_id) return [];
    try {
        $stmt = get_db()->prepare(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . (int) $limit
        );
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('recent_notifications failed: ' . $e->getMessage());
        return [];
    }
}

/** Mark all of the current user's notifications as read. */
function mark_all_notifications_read(): void {
    $user_id = current_user_id();
    if (!$user_id) return;
    try {
        $stmt = get_db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$user_id]);
    } catch (Throwable $e) {
        error_log('mark_all_notifications_read failed: ' . $e->getMessage());
    }
}

/* ── Flash Messages ─────────────────────────────────────────── */

/** Store a flash message in the session. */
function flash(string $type, string $message): void {
    $_SESSION['flash'][$type][] = $message;
}

/**
 * Render and clear any pending flash messages.
 * Returns an HTML string with .alert divs.
 */
function render_flash(): string {
    if (empty($_SESSION['flash'])) return '';
    $html = '';
    foreach ($_SESSION['flash'] as $type => $messages) {
        $map = ['success'=>'success','error'=>'danger','warning'=>'warning','info'=>'info'];
        $cls = $map[$type] ?? 'info';
        foreach ($messages as $msg) {
            $msg  = htmlspecialchars($msg, ENT_QUOTES);
            $html .= "<div class=\"alert alert-{$cls}\" data-dismiss=\"5000\">{$msg}</div>\n";
        }
    }
    unset($_SESSION['flash']);
    return $html;
}
