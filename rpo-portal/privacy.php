<?php
/**
 * RPO Portal — Data Privacy Notice
 *
 * Public, unauthenticated page. Explains what personal data the portal
 * collects from students/faculty and why, per RA 10173 (Data Privacy
 * Act of the Philippines) expectations for a system that stores names,
 * emails, profile photos, and research submission files.
 */
$page_title = 'Data Privacy Notice';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($page_title) ?> — RPO Portal</title>
  <link rel="icon" type="image/png" href="/rpo-portal/assets/images/logo.png">
  <link rel="stylesheet" href="/rpo-portal/assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body>
<div class="login-page">
  <div class="card" style="max-width:720px;width:100%;margin:32px auto;padding:40px;">

    <a href="/rpo-portal/login.php" class="btn btn-outline btn-sm" style="margin-bottom:24px;">&larr; Back to Login</a>

    <h1 class="page-title" style="margin-bottom:4px;">Data Privacy Notice</h1>
    <p class="text-muted text-sm" style="margin-bottom:24px;">Cor Jesu College — Research &amp; Publication Office Portal</p>

    <div style="display:flex;flex-direction:column;gap:20px;line-height:1.65;">

      <section>
        <h2 style="font-size:1.05rem;margin-bottom:6px;">What we collect</h2>
        <p>To operate the RPO Portal, we collect and store: your name, username, college email
        address, role (student/teacher/admin), college/department, an optional profile photo,
        and any content you submit through the system — research manuscripts and related files,
        submission metadata (title, authors, category, status history), lab booking requests, and
        activity/audit logs such as login timestamps and actions taken in the portal.</p>
      </section>

      <section>
        <h2 style="font-size:1.05rem;margin-bottom:6px;">Why we collect it</h2>
        <p>This information is used solely to operate core RPO functions: reviewing and tracking
        research submissions, maintaining the Research Directory and Agenda/SDG mapping, managing
        research lab bookings, distributing office forms, and maintaining an audit trail for
        accountability and dispute resolution.</p>
      </section>

      <section>
        <h2 style="font-size:1.05rem;margin-bottom:6px;">Who can see it</h2>
        <p>Your submissions and profile are visible to RPO staff/admins and, where relevant, your
        assigned adviser/teacher. Directory listings that you or your research are mapped to
        (Research Agenda items, SDGs) may be visible to other authenticated users of the portal as
        part of the public Research Directory feature. We do not share your personal data with
        parties outside Cor Jesu College.</p>
      </section>

      <section>
        <h2 style="font-size:1.05rem;margin-bottom:6px;">Retention</h2>
        <p>Submission records and activity logs are retained for as long as your account remains
        active and as needed to satisfy institutional record-keeping requirements. Uploaded files
        are stored on the college's servers and are not shared with third-party services.</p>
      </section>

      <section>
        <h2 style="font-size:1.05rem;margin-bottom:6px;">Your rights</h2>
        <p>Under the Data Privacy Act of 2012 (RA 10173), you have the right to be informed, to
        access, to correct, and to reasonably object to the processing of your personal data. To
        exercise these rights or ask questions about how your data is handled, contact the
        Research &amp; Publication Office directly.</p>
      </section>

    </div>
  </div>
</div>
</body>
</html>
