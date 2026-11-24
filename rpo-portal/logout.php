<?php
/**
 * RPO Portal — Logout
 * Destroys the session and sends the user back to login.
 * The no-cache headers prevent the back button from restoring protected pages.
 */
require_once __DIR__ . '/includes/auth.php';

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Location: /rpo-portal/login.php');
exit;
