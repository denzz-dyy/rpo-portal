-- ============================================================
-- Migration 015 — Stored Procedures for Core Workflows
-- Target: MariaDB 10.4.32 (local XAMPP) / MySQL 8.0+ compatible
-- Depends on:
--   - 013_add_performance_indexes.sql (recommended for locking speed)
--   - 014_create_database_functions.sql (fn_booking_has_conflict)
-- NOTE: Production database engine MUST be verified separately
--       before deploying (e.g., TiDB does NOT support stored procedures).
--
-- IMPORTANT:
--   - Procedures manage their OWN transactions (START TRANSACTION /
--     COMMIT / ROLLBACK). Do NOT wrap CALL in a PHP beginTransaction().
--   - Authentication, authorization, and CSRF checks MUST still be
--     enforced in PHP before calling these procedures.
-- ============================================================

DROP PROCEDURE IF EXISTS sp_decide_booking;
DROP PROCEDURE IF EXISTS sp_update_submission_status;

DELIMITER $$

-- ------------------------------------------------------------
-- sp_decide_booking
-- Handles approve / reject / cancel decisions for a lab booking.
-- Uses a per-(booking_date, room_label) advisory lock acquired
-- BEFORE START TRANSACTION and released AFTER COMMIT/ROLLBACK
-- so two concurrent reviewers cannot both approve overlapping
-- pending bookings and cannot deadlock each other.
-- ------------------------------------------------------------
CREATE PROCEDURE sp_decide_booking(
    IN  p_booking_id   INT UNSIGNED,
    IN  p_action       VARCHAR(20),
    IN  p_actor_id     INT UNSIGNED,
    IN  p_reason       VARCHAR(500),
    OUT p_new_status   VARCHAR(20),
    OUT p_student_id   INT UNSIGNED,
    OUT p_booking_date DATE,
    OUT p_time_start   TIME,
    OUT p_time_end     TIME,
    OUT p_purpose      VARCHAR(500)
)
BEGIN
    DECLARE v_room        VARCHAR(120) DEFAULT NULL;
    DECLARE v_cur_status  VARCHAR(20)  DEFAULT NULL;
    DECLARE v_peek_date   DATE         DEFAULT NULL;
    DECLARE v_peek_room   VARCHAR(120) DEFAULT NULL;
    DECLARE v_lock_name   VARCHAR(64)  DEFAULT NULL;
    DECLARE v_lock_ok     INT          DEFAULT 0;
    DECLARE v_in_tx       TINYINT(1)   DEFAULT 0;
    DECLARE v_conflict    TINYINT(1)   DEFAULT 0;
    DECLARE v_reason_trim VARCHAR(500) DEFAULT NULL;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF v_in_tx = 1 THEN
            ROLLBACK;
            SET v_in_tx = 0;
        END IF;
        IF v_lock_ok = 1 AND v_lock_name IS NOT NULL THEN
            DO RELEASE_LOCK(v_lock_name);
            SET v_lock_ok = 0;
        END IF;
        RESIGNAL;
    END;

    SET p_new_status   = NULL;
    SET p_student_id   = NULL;
    SET p_booking_date = NULL;
    SET p_time_start   = NULL;
    SET p_time_end     = NULL;
    SET p_purpose      = NULL;
    SET v_reason_trim  = NULLIF(TRIM(COALESCE(p_reason, '')), '');

    IF p_booking_id IS NULL OR p_booking_id = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Booking ID is required.';
    END IF;

    IF p_action NOT IN ('approve', 'reject', 'cancel') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid booking action.';
    END IF;

    IF p_action = 'reject' AND v_reason_trim IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Please provide a reason for rejecting this booking.';
    END IF;

    -- Non-locking peek to determine the advisory lock key.
    SELECT booking_date, room_label
      INTO v_peek_date, v_peek_room
      FROM lab_bookings
     WHERE id = p_booking_id;

    IF v_peek_date IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Booking not found.';
    END IF;

    SET v_lock_name = CONCAT('rpo_lab_', DATE_FORMAT(v_peek_date, '%Y-%m-%d'), '_', LEFT(MD5(v_peek_room), 12));
    SET v_lock_ok   = COALESCE(GET_LOCK(v_lock_name, 10), 0);

    IF v_lock_ok <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Another reviewer is currently updating this time slot. Please try again.';
    END IF;

    START TRANSACTION;
    SET v_in_tx = 1;

    -- Lock target row and verify it was not modified while waiting for the lock.
    SELECT student_id, booking_date, room_label, time_start, time_end, purpose, status
      INTO p_student_id, p_booking_date, v_room, p_time_start, p_time_end, p_purpose, v_cur_status
      FROM lab_bookings
     WHERE id = p_booking_id
       FOR UPDATE;

    IF p_student_id IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Booking not found.';
    END IF;

    IF p_booking_date <> v_peek_date OR v_room <> v_peek_room THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This booking was just rescheduled. Please refresh and try again.';
    END IF;

    IF p_action IN ('approve', 'reject') AND v_cur_status <> 'pending' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This booking is no longer pending — refresh to see its current state.';
    END IF;

    IF p_action = 'cancel' AND v_cur_status <> 'approved' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only approved bookings can be cancelled here.';
    END IF;

    IF p_action = 'approve' THEN
        SET v_conflict = fn_booking_has_conflict(p_booking_date, v_room, p_time_start, p_time_end, p_booking_id);
        IF v_conflict = 1 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot approve: that time slot conflicts with another approved booking.';
        END IF;
        SET p_new_status = 'approved';
    ELSEIF p_action = 'reject' THEN
        SET p_new_status = 'rejected';
    ELSE
        SET p_new_status = 'cancelled';
    END IF;

    UPDATE lab_bookings
       SET status          = p_new_status,
           approved_by     = p_actor_id,
           approved_at     = NOW(),
           decision_reason = v_reason_trim
     WHERE id = p_booking_id;

    COMMIT;
    SET v_in_tx = 0;

    -- Release advisory lock strictly AFTER COMMIT so waiting sessions see committed data.
    DO RELEASE_LOCK(v_lock_name);
    SET v_lock_ok = 0;
END$$

-- ------------------------------------------------------------
-- sp_update_submission_status
-- Atomically verifies the expected status (row-locked), validates
-- the workflow transition, updates research_submissions, and
-- appends the matching row to submission_status_history.
-- ------------------------------------------------------------
CREATE PROCEDURE sp_update_submission_status(
    IN  p_submission_id   INT UNSIGNED,
    IN  p_new_status      VARCHAR(40),
    IN  p_actor_id        INT UNSIGNED,
    IN  p_actor_role      VARCHAR(20),
    IN  p_expected_status VARCHAR(40),
    IN  p_remarks         TEXT,
    OUT p_student_id      INT UNSIGNED,
    OUT p_title           VARCHAR(500)
)
BEGIN
    DECLARE v_cur_status   VARCHAR(40) DEFAULT NULL;
    DECLARE v_valid        TINYINT(1)  DEFAULT 0;
    DECLARE v_in_tx        TINYINT(1)  DEFAULT 0;
    DECLARE v_remarks_trim TEXT        DEFAULT NULL;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        IF v_in_tx = 1 THEN
            ROLLBACK;
            SET v_in_tx = 0;
        END IF;
        RESIGNAL;
    END;

    SET p_student_id   = NULL;
    SET p_title        = NULL;
    SET v_remarks_trim = NULLIF(TRIM(COALESCE(p_remarks, '')), '');

    IF p_submission_id IS NULL OR p_submission_id = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission ID is required.';
    END IF;

    IF p_actor_role NOT IN ('admin', 'super_admin', 'teacher') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You do not have permission to update submission status.';
    END IF;

    IF p_new_status IN ('revisions_needed', 'rejected') AND v_remarks_trim IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Remarks are required for this decision.';
    END IF;

    START TRANSACTION;
    SET v_in_tx = 1;

    SELECT student_id, title, status
      INTO p_student_id, p_title, v_cur_status
      FROM research_submissions
     WHERE id = p_submission_id
       FOR UPDATE;

    IF p_student_id IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission not found.';
    END IF;

    IF p_expected_status IS NOT NULL AND p_expected_status <> '' AND v_cur_status <> p_expected_status THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This submission was just updated by someone else. Please review its new status.';
    END IF;

    -- Allowed workflow transitions
    IF (v_cur_status = 'submitted'        AND p_new_status = 'under_review')
       OR (v_cur_status = 'under_review'     AND p_new_status IN ('revisions_needed', 'approved'))
       OR (v_cur_status = 'revisions_needed' AND p_new_status = 'under_review')
       OR (v_cur_status = 'approved'         AND p_new_status = 'published')
       OR (p_actor_role IN ('admin', 'super_admin')
           AND v_cur_status NOT IN ('published', 'rejected')
           AND p_new_status = 'rejected') THEN
        SET v_valid = 1;
    END IF;

    IF v_valid = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'That status change is not permitted from the current status.';
    END IF;

    UPDATE research_submissions
       SET status     = p_new_status,
           updated_at = NOW()
     WHERE id = p_submission_id;

    INSERT INTO submission_status_history (submission_id, status, changed_by, remarks, created_at)
    VALUES (p_submission_id, p_new_status, p_actor_id, v_remarks_trim, NOW());

    COMMIT;
    SET v_in_tx = 0;
END$$

DELIMITER ;
