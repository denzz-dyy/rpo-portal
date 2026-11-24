<?php
/**
 * RPO Portal — HTML <head> + sidebar open
 *
 * Usage: include at the top of every page AFTER setting $page_title
 * and $active_nav (the nav-link key, e.g. 'submissions').
 *
 * Requires auth.php and database.php to be included before this file.
 */

$page_title  = $page_title  ?? 'RPO Portal';
$active_nav  = $active_nav  ?? '';

/* ── Sidebar badge counts (small numbers beside nav items that need attention) ── */
$__nav_counts = ['submissions' => 0, 'bookings' => 0];
if (function_exists('get_db') && is_logged_in()) {
    try {
        $__db_nav = get_db();
        if (in_array(current_role(), ['admin', 'super_admin', 'teacher'], true)) {
            $__nav_counts['submissions'] = (int) $__db_nav->query(
                "SELECT COUNT(*) FROM research_submissions WHERE status IN ('submitted','under_review')"
            )->fetchColumn();
            $__nav_counts['bookings'] = (int) $__db_nav->query(
                "SELECT COUNT(*) FROM lab_bookings WHERE status='pending'"
            )->fetchColumn();
        } elseif (current_role() === 'student') {
            $stmt = $__db_nav->prepare("SELECT COUNT(*) FROM research_submissions WHERE student_id = ? AND status = 'revisions_needed'");
            $stmt->execute([current_user_id()]);
            $__nav_counts['submissions'] = (int) $stmt->fetchColumn();
        }
    } catch (Throwable $e) {
        // Sidebar counts are a convenience only — never break page render over them.
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($page_title) ?> — RPO Portal</title>

  <!-- Favicon -->
  <link rel="icon" type="image/png" href="/rpo-portal/assets/images/logo.png">

  <!-- Stylesheet -->
  <link rel="stylesheet" href="/rpo-portal/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">

  <!-- Anti-FOUC Theme Setup -->
  <script>
    (function() {
      const t = localStorage.getItem('rpo_theme');
      if (t === 'dark' || (!t && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
        document.documentElement.setAttribute('data-theme', 'dark');
      } else {
        document.documentElement.setAttribute('data-theme', 'light');
      }
    })();
  </script>

  <!-- FullCalendar (loaded only on booking calendar page via conditional below) -->
  <?php if (($active_nav ?? '') === 'bookings'): ?>
  <link  rel="stylesheet"
         href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.css">
  <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js" defer></script>
  <?php endif; ?>
</head>
<body>

<div class="app-wrapper">

  <!-- Sidebar Overlay (mobile) -->
  <div id="sidebar-overlay" class="sidebar-overlay"></div>

  <!-- ── Sidebar ──────────────────────────────────────────── -->
  <aside class="sidebar" id="sidebar">
    <a class="sidebar__logo" href="/rpo-portal/index.php" aria-label="Go to dashboard">
      <img src="/rpo-portal/assets/images/logo.png" alt="RPO Seal">
      <div>
        <span>Research &amp; Publication Office</span>
      </div>
    </a>

    <nav class="sidebar__nav">
      <div class="nav-group">
        <div class="nav-group__label">Main</div>
        <a href="/rpo-portal/index.php"
           class="nav-link <?= $active_nav === 'dashboard' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3"
               width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>
               <rect x="3" y="14" width="7" height="7"/></svg>
          Dashboard
        </a>
      </div>

      <div class="nav-group">
        <div class="nav-group__label">Research</div>
        <a href="/rpo-portal/submissions/index.php"
           class="nav-link <?= $active_nav === 'submissions' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0
               0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          Submissions
          <?php if ($__nav_counts['submissions'] > 0): ?>
            <span class="nav-link__count"><?= $__nav_counts['submissions'] > 9 ? '9+' : $__nav_counts['submissions'] ?></span>
          <?php endif; ?>
        </a>
        <?php if (current_role() === 'student'): ?>
        <a href="/rpo-portal/submissions/my-research.php"
           class="nav-link <?= $active_nav === 'my_research' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><path d="M9 11H5a2 2 0 0 0-2 2v7h6zM9 11V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v16M17 11h4v9h-4z"/></svg>
          My Research
        </a>
        <?php endif; ?>
        <a href="/rpo-portal/directory/index.php"
           class="nav-link <?= $active_nav === 'directory' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>
               <path d="M8 11h6M11 8v6"/></svg>
          Research Directory
        </a>
      </div>

      <div class="nav-group">
        <div class="nav-group__label">Office</div>
        <?php if (current_role() !== 'student'): ?>
        <a href="/rpo-portal/forms/index.php"
           class="nav-link <?= $active_nav === 'forms' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1
               2-2h14a2 2 0 0 1 2 2z"/></svg>
          Forms Library
        </a>
        <?php endif; ?>
        <a href="/rpo-portal/bookings/index.php"
           class="nav-link <?= $active_nav === 'bookings' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
               <line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/>
               <line x1="3" y1="10" x2="21" y2="10"/></svg>
          Lab Bookings
          <?php if ($__nav_counts['bookings'] > 0): ?>
            <span class="nav-link__count"><?= $__nav_counts['bookings'] > 9 ? '9+' : $__nav_counts['bookings'] ?></span>
          <?php endif; ?>
        </a>
      </div>

      <div class="nav-group">
        <div class="nav-group__label">Analytics</div>
        <a href="/rpo-portal/reports/index.php"
           class="nav-link <?= $active_nav === 'reports' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/>
               <line x1="12" y1="20" x2="12" y2="4"/>
               <line x1="6" y1="20" x2="6" y2="14"/></svg>
          Reports
        </a>
        <?php if (current_role() === 'super_admin'): ?>
        <a href="/rpo-portal/reports/activity-log.php"
           class="nav-link <?= $active_nav === 'activity_log' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><circle cx="12" cy="12" r="10"/>
               <polyline points="12 6 12 12 16 14"/></svg>
          Activity Log
        </a>
        <?php endif; ?>
      </div>

      <?php if (in_array(current_role(), ['admin', 'super_admin'], true)): ?>
      <div class="nav-group">
        <div class="nav-group__label">Admin</div>
        <a href="/rpo-portal/forms/manage.php"
           class="nav-link <?= $active_nav === 'form_manage' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><circle cx="12" cy="12" r="3"/>
               <path d="M19.07 4.93A10 10 0 0 0 4.93 19.07M19.07 4.93a10 10 0 0 1
               0 14.14"/></svg>
          Manage Forms
        </a>
        <a href="/rpo-portal/directory/manage.php"
           class="nav-link <?= $active_nav === 'directory_manage' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
               <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
          Manage Research Directory
        </a>
      </div>
      <?php endif; ?>

      <?php if (current_role() === 'super_admin'): ?>
      <div class="nav-group">
        <div class="nav-group__label">Super Admin</div>
        <a href="/rpo-portal/accounts/manage.php"
           class="nav-link <?= $active_nav === 'account_manage' ? 'active' : '' ?>">
          <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
               stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
          Manage Accounts
        </a>
      </div>
      <?php endif; ?>
    </nav>

    <div class="sidebar__footer">
      <a class="sidebar__profile-link" href="/rpo-portal/profile/index.php" aria-label="Open my profile">
        <div class="sidebar__profile-summary">
          <?php if (current_user_photo()): ?>
            <img class="sidebar__profile-photo" src="/rpo-portal/uploads/profiles/<?= rawurlencode(current_user_photo()) ?>" alt="">
          <?php else: ?>
            <span class="sidebar__profile-initial"><?= htmlspecialchars(strtoupper(substr(current_user_name(), 0, 1))) ?></span>
          <?php endif; ?>
          <div><div class="sidebar__user"><?= htmlspecialchars(current_user_name()) ?></div><span><?= htmlspecialchars(ucfirst(current_role() ?? '')) ?></span></div>
        </div>
      </a>
      <a class="sidebar__logout" href="/rpo-portal/logout.php">Log Out</a>
      <a class="sidebar__profile-link" style="font-size:0.72rem;text-align:center;padding-top:2px;" href="/rpo-portal/privacy.php">Data Privacy Notice</a>
    </div>
  </aside>

  <!-- ── Main Content ──────────────────────────────────────── -->
  <div class="main-content">
    <!-- Top Bar -->
    <header class="topbar">
      <div class="d-flex align-center gap-2">
        <button class="menu-toggle" id="menu-toggle" aria-label="Toggle menu">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none"
               stroke="currentColor" stroke-width="2">
            <line x1="3" y1="6"  x2="21" y2="6"/>
            <line x1="3" y1="12" x2="21" y2="12"/>
            <line x1="3" y1="18" x2="21" y2="18"/>
          </svg>
        </button>
      </div>
      <div class="topbar__actions">
        <!-- Theme Toggle Button -->
        <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Toggle theme" title="Toggle dark / light mode">
          <svg class="theme-toggle__icon theme-toggle__icon--sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="5"></circle>
            <line x1="12" y1="1" x2="12" y2="3"></line>
            <line x1="12" y1="21" x2="12" y2="23"></line>
            <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
            <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
            <line x1="1" y1="12" x2="3" y2="12"></line>
            <line x1="21" y1="12" x2="23" y2="12"></line>
            <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
            <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
          </svg>
          <svg class="theme-toggle__icon theme-toggle__icon--moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
          </svg>
        </button>

        <?php $unread = unread_notification_count(); ?>
        <div class="notif-bell-wrap" id="notif-bell-wrap">
          <button type="button" class="notif-bell" id="notif-bell" aria-label="Notifications">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
              <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
            </svg>
            <?php if ($unread > 0): ?>
              <span class="notif-bell__badge"><?= $unread > 9 ? '9+' : $unread ?></span>
            <?php endif; ?>
          </button>
          <div class="notif-dropdown" id="notif-dropdown">
            <div class="notif-dropdown__header">
              <span>Notifications</span>
              <?php if ($unread > 0): ?>
                <form method="POST" action="/rpo-portal/notifications/index.php">
                  <input type="hidden" name="action" value="mark_all">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('notifications')) ?>">
                  <button type="submit" class="notif-dropdown__mark-all">Mark all read</button>
                </form>
              <?php endif; ?>
            </div>
            <div class="notif-dropdown__list">
              <?php $recent = recent_notifications(6); ?>
              <?php if (!$recent): ?>
                <div class="notif-dropdown__empty">No notifications yet.</div>
              <?php else: foreach ($recent as $n): ?>
                <a class="notif-item <?= $n['is_read'] ? '' : 'is-unread' ?>"
                   href="/rpo-portal/notifications/open.php?id=<?= (int) $n['id'] ?>">
                  <div class="notif-item__title"><?= htmlspecialchars($n['title']) ?></div>
                  <div class="notif-item__message"><?= htmlspecialchars($n['message']) ?></div>
                  <div class="notif-item__time"><?= date('M j, g:i a', strtotime($n['created_at'])) ?></div>
                </a>
              <?php endforeach; endif; ?>
            </div>
            <a class="notif-dropdown__footer" href="/rpo-portal/notifications/index.php">View all notifications</a>
          </div>
        </div>
      </div>
    </header>

    <!-- Page Body Start -->
    <main class="page-body">
      <?= render_flash() ?>
