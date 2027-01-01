-- ============================================================
-- Migration 013 — Performance & Integrity Indexes
-- Target: MariaDB 10.4.32 (local XAMPP) / MySQL 8.0+ compatible
--
-- SAFETY:
--   - Non-destructive: adds indexes only, modifies no rows.
--   - Run ONCE on a separate local test DB first after backup.
--   - Before running, verify no duplicate (form_id, version_number)
--     rows exist in form_versions:
--       SELECT form_id, version_number, COUNT(*) AS c
--       FROM form_versions
--       GROUP BY form_id, version_number
--       HAVING c > 1;
-- ============================================================

-- Lab booking conflict checks, dashboard upcoming bookings, and calendar feeds.
-- Column order (booking_date, status, room_label) covers:
--   1) booking_date ranges/equality
--   2) (booking_date, status) lookups
--   3) (booking_date, status, room_label) overlap checks
ALTER TABLE lab_bookings
    ADD INDEX idx_lb_date_status_room (booking_date, status, room_label);

-- Dashboard counts, sidebar pending badge, and status-filtered submission lists.
ALTER TABLE research_submissions
    ADD INDEX idx_rs_status_created (status, created_at);

-- Student dashboard stats, revision badge, and student-scoped submission lists.
ALTER TABLE research_submissions
    ADD INDEX idx_rs_student_status (student_id, status);

-- Notification feed ordering (complements existing idx_notif_user_unread).
ALTER TABLE notifications
    ADD INDEX idx_notif_user_created (user_id, created_at);

-- Activity log date filtering and newest-first LIMIT queries.
ALTER TABLE activity_log
    ADD INDEX idx_al_created (created_at);

-- Prevent duplicate version numbers for the same form under concurrent uploads.
ALTER TABLE form_versions
    ADD UNIQUE KEY uq_fv_form_version (form_id, version_number);
