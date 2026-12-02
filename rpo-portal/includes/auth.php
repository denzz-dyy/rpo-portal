<?php
/**
 * RPO Portal — Auth & Session Helpers
 */

/* ── Session hardening ──────────────────────────────────────── */

/** True when the request reached us over HTTPS (directly or via Render's proxy). */
function rpo_is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');     // reject session IDs the server never issued
    ini_set('session.use_only_cookies', '1');    // never accept IDs from the URL
    ini_set('session.use_trans_sid', '0');
    session_set_cookie_params([
        'lifetime' => 0,                         // browser-session cookie
        'path'     => '/',
        'secure'   => rpo_is_https(),            // HTTPS-only cookie in production
        'httponly' => true,                      // not readable by JavaScript
        'samesite' => 'Lax',                     // blocks cross-site POST cookies
    ]);
    session_start();

    // Idle timeout: sign out after 2 hours without activity.
    $__idle_limit = 2 * 60 * 60;
    if (!empty($_SESSION['user_id']) && isset($_SESSION['last_activity'])
        && (time() - (int) $_SESSION['last_activity']) > $__idle_limit) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash']['info'][] = 'You were signed out because of inactivity. Please log in again.';
    }
    $_SESSION['last_activity'] = time();
}

/* ── Baseline security headers ──────────────────────────────── */
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (rpo_is_https()) {
        header('Strict-Transport-Security: max-age=15552000');
    }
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
    refresh_session_user();
}

/**
 * Every few minutes, re-check the signed-in user against the database so a
 * terminated account is signed out and role changes take effect without
 * waiting for the user to log in again.
 */
function refresh_session_user(int $interval = 300): void {
    $now = time();
    if (isset($_SESSION['verified_at']) && ($now - (int) $_SESSION['verified_at']) < $interval) return;
    try {
        $stmt = get_db()->prepare('SELECT full_name, role, profile_photo, is_active FROM users WHERE id = ?');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $u = $stmt->fetch();
        if (!$u || !(int) $u['is_active']) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash']['error'][] = 'Your account is no longer active. Please contact the RPO.';
            header('Location: /rpo-portal/login.php');
            exit;
        }
        $_SESSION['full_name']     = $u['full_name'];
        $_SESSION['role']          = $u['role'];
        $_SESSION['profile_photo'] = $u['profile_photo'];
        $_SESSION['verified_at']   = $now;
    } catch (Throwable $e) {
        // If the database hiccups, keep the user signed in and try again next request.
        error_log('refresh_session_user failed: ' . $e->getMessage());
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

/** Hidden CSRF input for a form. */
function csrf_field(string $purpose): string {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrf_token($purpose), ENT_QUOTES) . '">';
}

/**
 * Guard a POST handler. On a bad/missing token, flash an error and
 * redirect (default: back to the same page) instead of processing.
 */
function csrf_require(string $purpose, ?string $redirect = null): void {
    if (csrf_is_valid($purpose, $_POST['csrf_token'] ?? null)) return;
    flash('error', 'Your session expired or the request could not be verified. Please try again.');
    header('Location: ' . ($redirect ?? ($_SERVER['REQUEST_URI'] ?? '/rpo-portal/index.php')));
    exit;
}

/* ── Upload Helpers ─────────────────────────────────────────── */

/**
 * Verify an uploaded PDF/DOCX by its real content, not just its filename.
 * Returns an error message, or null when the file is acceptable.
 */
function validate_document_upload(string $tmp_path, string $ext, int $size, int $max_bytes = 20971520): ?string {
    $ext = strtolower($ext);
    if (!in_array($ext, ['pdf', 'docx'], true)) return 'Only PDF and DOCX files are accepted.';
    if ($size <= 0)          return 'The uploaded file is empty.';
    if ($size > $max_bytes)  return 'File must be smaller than ' . (int) ($max_bytes / 1048576) . ' MB.';
    if (!is_uploaded_file($tmp_path)) return 'File upload error. Please try again.';

    $detected = (new finfo(FILEINFO_MIME_TYPE))->file($tmp_path) ?: '';
    $head     = (string) file_get_contents($tmp_path, false, null, 0, 8);

    if ($ext === 'pdf') {
        if ($detected !== 'application/pdf' || strncmp($head, '%PDF-', 5) !== 0) {
            return 'The uploaded file does not appear to be a valid PDF.';
        }
        return null;
    }

    // DOCX is a ZIP container; some finfo builds report it as plain zip.
    $docx_mimes = ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'];
    if (!in_array($detected, $docx_mimes, true) || strncmp($head, "PK\x03\x04", 4) !== 0) {
        return 'The uploaded file does not appear to be a valid DOCX.';
    }
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $ok  = $zip->open($tmp_path) === true
            && $zip->locateName('[Content_Types].xml') !== false
            && $zip->locateName('word/document.xml') !== false;
        if ($zip->numFiles ?? 0) $zip->close();
        if (!$ok) return 'The uploaded file does not appear to be a valid DOCX.';
    }
    return null;
}

/** Move an uploaded file into place and report failure instead of ignoring it. */
function save_uploaded_file(string $tmp_path, string $dest_path): bool {
    $dir = dirname($dest_path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        error_log('save_uploaded_file: cannot create ' . $dir);
        return false;
    }
    if (!@move_uploaded_file($tmp_path, $dest_path)) {
        error_log('save_uploaded_file: move failed for ' . $dest_path);
        return false;
    }
    @chmod($dest_path, 0644);
    return true;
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
