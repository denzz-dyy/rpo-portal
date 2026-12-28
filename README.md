# RPO Portal

**Research and Publication Office — Web-Based Management System**
*Course: WS101 — Web Systems and Technologies | Cor Jesu College*

---

## Overview

The RPO Portal is a PHP/MySQL web application that manages:

- **Research Submissions** — full CRUD, a 5-step submission wizard, status workflow, and history log
- **My Research** (student) — a single progress-tracking view across all of a student's submissions
- **Research Directory & Mapping** — institutional catalog of research works, browsable as a searchable card grid, organized by researcher (faculty/student, by college) and mapped to the Research Agenda and the UN Sustainable Development Goals
- **Office Forms Library** — version-controlled numbered RPO forms, presented as a searchable document-center card grid
- **Research Lab Bookings** — FullCalendar-powered calendar with today's-availability view, approval workflow, rejection reasons, and student self-cancel
- **Reports & Activity Log** — role-appropriate operational reports (6 chart panels) and a filterable audit log
- **Role-aware Dashboard** — different widgets for Student / Teacher / Admin (Super Admin included), with an activity timeline and upcoming-bookings card
- **Notifications** — actionable, in-app notifications on every submission, booking, and form-access decision

---

## Tech Stack

| Layer     | Technology                          |
|-----------|-------------------------------------|
| Front-end | HTML5, CSS3, JavaScript (ES6+)      |
| Calendar  | FullCalendar.js v6                  |
| Back-end  | PHP 8+                              |
| Database  | MySQL 8                             |
| Server    | Render                              |

---

## Project Structure

```
rpo-portal/
├── assets/
│   ├── css/style.css          # All styles, CSS custom properties
│   └── js/
│       ├── app.js             # Sidebar, live search, validation, calendar init
│       └── wizard.js          # Multi-step submission wizard behavior
├── config/
│   └── database.php           # PDO connection singleton
├── includes/
│   ├── auth.php               # Session guards, flash messages, notifications
│   ├── header.php             # <head> + sidebar (with badge counts) + topbar open
│   ├── footer.php             # Close tags + script
│   ├── directory.php          # Research Directory shared helpers (lookups, chips, tabs)
│   └── charts.php             # Shared bar-chart renderer + activity-timeline helpers
├── submissions/
│   ├── index.php              # List + search/filter
│   ├── create.php             # New submission — 5-step wizard (Basic Info → Researchers → Adviser → Documents → Review)
│   ├── my-research.php        # Student-only progress-tracking view
│   ├── view.php               # Detail + status timeline
│   ├── edit.php                # Edit form
│   └── update-status.php      # Status change handler (notifies the student on every transition)
├── directory/
│   ├── index.php              # Research Directory — card grid, filter + search
│   ├── view.php               # Single research work detail
│   ├── researchers.php        # Faculty (by college) / Student researcher directory
│   ├── mapping.php            # Research Agenda & SDG mapping summary
│   ├── manage.php             # Admin: research work list + college/agenda taxonomy
│   ├── edit.php                # Admin: add/edit a research work (authors, agenda, SDGs)
│   └── delete.php             # Admin: delete a research work
├── forms/
│   ├── index.php              # Forms library — searchable document-center card grid
│   ├── manage.php             # Upload / replace (Admin)
│   ├── requests.php           # Admin: approve/reject teacher access requests (notifies requester)
│   ├── download.php           # Protected download/preview endpoint
│   └── versions.php           # Version history
├── bookings/
│   ├── index.php              # Calendar + today's availability + student request form
│   ├── admin.php              # Admin/teacher approval queue (captures rejection reason, notifies student)
│   └── cancel.php             # Student self-cancel for their own pending/approved bookings
├── reports/
│   ├── index.php              # 6 report panels (status, category, adviser, bookings, college, SDG coverage)
│   └── activity-log.php       # Admin-only audit log, filterable by user/module/action/date
├── uploads/
│   ├── submissions/           # Uploaded research documents
│   └── forms/                 # Uploaded RPO form files
├── migrations/                # Incremental schema changes (already merged into database.sql)
├── index.php                  # Role-aware dashboard (protected)
├── login.php                  # Login page
├── logout.php                 # Session destroy
├── database.sql               # Full schema + seed data
└── README.md                  # This file
```

---

## Installation

### Prerequisites

- XAMPP / Laragon (PHP 8.1+, MySQL 8 / MariaDB 10.6+, Apache)
- Place the project folder inside `htdocs/` (XAMPP) or `www/` (Laragon)

### Steps

1. **Clone / copy** the project:
   ```
   htdocs/rpo-portal/
   ```

2. **Import the database** — one file, no separate steps needed.
   `database.sql` creates the `rpo_portal` database itself and includes
   *everything*: submissions, forms, bookings, notifications, and the
   Research Directory & Mapping feature (`colleges`, `research_agenda_items`,
   `sdgs`, `research_works`, `research_work_authors`,
   `research_work_agenda`, `research_work_sdgs`), plus seed data (sample
   colleges, the 17 SDGs, a starter Research Agenda, and demo research
   works so the directory isn't empty on first load).
   ```bash
   mysql -u root -p < database.sql
   ```
   *(In phpMyAdmin: Import tab → Choose File → `database.sql` → Go —
   no database needs to be selected first, the file creates it.)*

   > The `migrations/` folder contains the individual schema changes made
   > over the project's history, for reference — they are already merged
   > into `database.sql` above, so you do not need to run them separately
   > on a fresh install. Only use a migration file directly if you're
   > updating an **existing** database that predates that change (e.g.
   > applying `007_booking_reason_and_equipment.sql` to an install from
   > before the booking rejection-reason/equipment fields were added).

3. **Demo account passwords** are already valid, working bcrypt hashes
   (see the [Demo Credentials](#demo-credentials) table below) — no
   regeneration needed. If you ever change a password, generate a new
   hash with:
   ```bash
   php -r "echo password_hash('your-password', PASSWORD_DEFAULT) . PHP_EOL;"
   ```
   and `UPDATE users SET password_hash = '...' WHERE username = '...'`.

4. **Configure DB connection** in `config/database.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'rpo_portal');
   define('DB_USER', 'root');
   define('DB_PASS', '');        // your MySQL password
   ```

5. **Set folder permissions** (uploads must be writable):
   ```bash
   chmod -R 775 uploads/
   ```

6. **Open in browser:**
   ```
   http://localhost/rpo-portal/login.php
   ```

---

## Demo Credentials

Four roles are supported: **Super Admin** (exclusive access to Manage Accounts —
creating/terminating user accounts — plus everything Admin can do), **Admin**
(forms, research directory, bookings, reports, activity log), **Teacher**, and
**Student**.

| Role    | Username  | Password   |
|---------|-----------|------------|
| Super Admin | superadmin | superadmin123 |
| Admin   | admin     | admin123   |
| Teacher | jadmin    | teacher123 |
| Student | sstudent  | student123 |

Additional demo faculty/student accounts (seeded by `database.sql`, across
other colleges, to populate the Researcher Organization view):

| Role    | Username   | Password   |
|---------|------------|------------|
| Teacher | lgarcia    | teacher123 |
| Teacher | rbautista  | teacher123 |
| Student | ktan       | student123 |
| Student | jcruz      | student123 |

> ⚠️ Change these before any real deployment.

---

## Implemented Features

- [x] Login / logout with PHP sessions and password_hash / password_verify
- [x] Role-based redirects and page guards (Super Admin, Admin, Teacher, Student)
- [x] Flash message system
- [x] Responsive sidebar layout (mobile hamburger toggle), grouped nav sections,
      and live badge counts next to Submissions / Lab Bookings for items awaiting action
- [x] **Role-aware Dashboard** — different stat cards and widgets for Student
      (my submissions, needs-revision, approved) vs. Teacher (reviews waiting
      for me, my advisees) vs. Admin (office-wide totals); shared activity
      timeline and an upcoming-lab-bookings card for everyone; mini status/category
      charts for Teacher and Admin
- [x] **My Research** (student) — active/pending/approved/needs-revision counts
      plus a per-submission progress card, answering "what stage is my research at?"
- [x] Research submission list with live search + multi-filter
- [x] **5-step submission wizard** (Basic Info → Researchers → Adviser →
      Documents → Review & Submit) with a progress indicator, dynamic
      co-author rows, a live review summary, drag-and-drop file upload with
      validation, a submission checklist, and browser-side autosave/draft-resume
- [x] Submission detail view with status stepper + status history timeline
- [x] Status badge system for all workflow states
- [x] **Actionable notifications** — students are notified (with a direct link)
      on every submission status change (under review, needs revision, approved,
      rejected, published), every booking decision (approved/rejected, with the
      reason), and every form access-request decision
- [x] **Forms Library** — searchable document-center card grid with file-type
      badge, "Latest Version" badge, version/updated-date, and an inline preview
      option for Admin (teacher downloads remain single-use attachments)
- [x] Admin form upload (version-aware schema) + access-request approval queue
- [x] **Research Directory** — searchable/filterable card grid (author initials
      avatar, college badge, category badge, SDG/agenda chips) linking through
      to a full research profile page; filterable by college/department,
      faculty/student, individual author, Research Agenda item, SDG, year,
      and field/category, with pagination
- [x] **Researcher Organization** — Faculty Researchers grouped by college,
      Student Researchers listed separately, individual authors/co-authors
      clickable through to their work
- [x] **Research Agenda & SDG Mapping** — many-to-many links per research
      work, with a coverage summary (bars/table) of how much research maps
      to each Agenda item and each of the 17 SDGs
- [x] **Directory admin CRUD** — add/edit/delete research works with
      dynamic author rows (linked accounts or free-text co-authors) and
      Research Agenda / SDG checkboxes; only research linked to at least one
      Agenda item and/or SDG is shown in the public directory
- [x] **Lab booking calendar** (FullCalendar v6) with a "Today's Availability"
      widget, room/equipment fields on the request form, booking duration
      display, rejection reasons shown to the student, and a student-side
      Cancel action for pending/approved bookings
- [x] Admin booking approval queue with double-booking conflict check
- [x] **Reports**: Submissions by Status, by Category, by Adviser; Bookings by
      Status; Research by College; SDG/Research Agenda coverage (6 panels total)
- [x] **Activity Log** (Admin only) — filterable by user, module, action type,
      and date range, plus live text search
- [x] Full database schema with FK constraints and seed data
- [x] Prepared statements (`PDO::ATTR_EMULATE_PREPARES = false`)
- [x] College/department assignment on user accounts (Admin → Manage Accounts)

---

## Known Limitations

- Draft autosave for new submissions is browser-local (via `localStorage`) —
  it survives an accidental refresh on the same device/browser, but it is not
  a server-side saved draft, so it won't follow the student to another device.
- Password hashes in `database.sql` are demo values — regenerate before any
  real deployment (see Demo Credentials above).
- File downloads use direct paths; configure Apache to restrict `/uploads/` as needed.
- FullCalendar requires a CDN connection; bundle locally for offline use.
- The "Room / Lab" field on bookings currently offers a single lab
  (`Research Lab 1`); extend the `<select>` in `bookings/index.php` and the
  `lab_bookings.room_label` column if the office manages more than one room.

---

## Screenshots

*(Add screenshots of Login, Dashboard, My Research, Submission Wizard,
Research Directory, Forms Library, Booking Calendar, and Reports pages here
as required by the spec.)*

---

## Troubleshooting: can't log in

Copy-open `http://localhost/rpo-portal/diagnose.php` (localhost only). It checks the PHP
version (8.0+), the folder name (must be `rpo-portal`), session storage, the database
connection, the `users` columns, and each demo account's password. **Delete `diagnose.php`
before any real deployment.**

| Symptom on the login page | Usual cause |
|---|---|
| "Something went wrong..." | **MySQL is not started** in XAMPP (most common), wrong `config/database.php`, or an older DB missing `users.profile_photo` (run `migrations/001_add_user_profile_photo.sql`) |
| "Invalid credentials." | User missing, `is_active = 0`, or old/placeholder password hash — re-import `database.sql` |
| Blank page / HTTP 500 | PHP older than 8.0 |
| 404 or redirect loop | Folder not named exactly `rpo-portal` in `htdocs` |

---

## Machine Learning: Similar Research Recommender

On every research page in the Research Directory, a **Similar Research** card lists the
most related works with a match percentage and the keywords they share.
Code: `includes/recommender.php` (used by `directory/view.php`).

**How it works (content-based filtering, pure PHP — no extra install):**

1. **Prepare text** — lowercase, split into words, remove stop-words, light stemming
   (e.g. *libraries* → *library*). Short domain words such as "AI" are kept.
2. **Weight the fields** — title ×3, research field ×2, Research Agenda ×2, SDGs ×1, abstract ×1.
3. **TF-IDF vectors** — `tf = 1 + ln(count)`, `idf = ln((1 + N) / (1 + df)) + 1`.
   Rare, distinctive words count more than common ones.
4. **Cosine similarity** — vectors are L2-normalised, so similarity is their dot product
   (0 = unrelated, 1 = identical). Matches under 8% are hidden.

The model is rebuilt per request (≈13 ms for 500 works). For thousands of records, cache
`rec_build_model()` keyed by `MAX(updated_at)`. Quality improves automatically as more
research (with abstracts, agenda items and SDGs) is added to the directory.

**Limitations to mention honestly:** it matches words, not meaning (synonyms such as
"car"/"automobile" are not linked), and it needs abstracts to perform well. A natural next step
is replacing TF-IDF with sentence embeddings.

---

## AI Assistant ("RPO Assistant" chat box)

A floating chat button (bottom-right) on every page for signed-in users. It answers questions
about submissions, forms and lab bookings, and finds related research in the directory.
Code: `ai/chat.php`, `includes/chat-widget.php`, `assets/js/chat.js`, `config/ai.php`.

**Setup**

1. Create an API key at <https://console.anthropic.com/>.
2. Copy `config/ai.local.php.example` → `config/ai.local.php` and paste the key
   (or set the `ANTHROPIC_API_KEY` environment variable). `ai.local.php` is git-ignored.
3. Make sure PHP's **cURL** extension is enabled (default in XAMPP) and the server has internet access.

Until a key is configured the chat button is simply hidden.

**How it works (retrieval-augmented generation)**

1. The browser sends the conversation to `ai/chat.php` (login + CSRF token required).
2. The server uses the **same TF-IDF model** to retrieve the research works and forms most
   relevant to the question.
3. Those results are added to the prompt as reference data and sent to the Anthropic API
   (`AI_MODEL`, default `claude-haiku-5-5`; set `claude-sonnet-5-5` in `ai.local.php` for higher quality).
4. The reply is shown in the widget, with links to the related research pages.

**Safeguards**

- The API key stays on the server and is never sent to the browser.
- Limits: 15 messages per 10 minutes per login, 1,500 characters per message, last 8 turns kept.
- The system prompt restricts answers to RPO/portal topics, forbids inventing policies or
  deadlines, and treats retrieved data as data (not instructions).
- Replies are rendered with `textContent`/DOM nodes, never `innerHTML`.
- Real API errors go to the PHP error log; users only see friendly messages.

**Privacy:** questions typed into the chat box (plus the retrieved directory excerpts) are sent to
the AI provider. Add a line about this to the Data Privacy Notice and tell users not to enter
personal information.

**Cost:** each message is one small API call. Lower `AI_RATE_LIMIT` / `AI_MAX_TOKENS` in
`config/ai.php` to cap usage, and set a monthly spend limit in the API console.
