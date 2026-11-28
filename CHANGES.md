# RPO Portal — Security & UX update

## Security
- CSRF tokens: login, submission create/edit, status update, booking request.
- Uploads: real MIME + signature (+ DOCX structure) validation; random filenames; failed saves handled and rolled back.
- Transactions: submission create/edit/status, form upload/new version, booking approve/reject/cancel (row-locked).
- Sessions: HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode, 2h idle timeout, 5-minute re-check of account status/role.
- Files: uploads/ closed to direct access (.htaccess); manuscripts via submissions/download.php, form versions via forms/download.php?version=; SQL/MD/config blocked.
- Login: per-session throttle (5 failures -> 60s).

## Modules
- Reports: date filters, Excel (.xlsx) and CSV export, print/Save as PDF.
- Notifications: Unread/All, paging, mark read/unread, delete, clear read.
- Bookings: responsive calendar, details dialog, validation (weekdays, 08:00-17:00, max 4h, overlaps), conflict warnings, reject dialog. Lab hours are constants in includes/charts.php.
- Accounts: change role, reset password, reactivate, search; last Super Admin protected.
- AI chat: timeout, retry, clear. Integration unchanged.
- Mobile/CSS: touch targets, 16px inputs, scrollable tables, stacked headers.

## Deploy notes
- render.yaml now declares GEMINI_API_KEY (the code reads this, not ANTHROPIC_API_KEY).
- .htaccess rules need AllowOverride All (already set in docker/portal.conf).
