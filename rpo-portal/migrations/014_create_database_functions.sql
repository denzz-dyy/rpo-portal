-- ============================================================
-- Migration 014 — Reusable Database Functions
-- Target: MariaDB 10.4.32 (local XAMPP) / MySQL 8.0+ compatible
-- NOTE: Production database engine MUST be verified separately
--       before deploying (e.g., TiDB does NOT support stored functions).
--
-- Requires: CREATE ROUTINE privilege on the target database.
-- ============================================================

DROP FUNCTION IF EXISTS fn_booking_has_conflict;
DROP FUNCTION IF EXISTS fn_is_research_mapped;

DELIMITER $$

-- ------------------------------------------------------------
-- fn_booking_has_conflict
-- Returns 1 if an approved booking exists on the same date and
-- room overlapping [p_time_start, p_time_end), excluding
-- p_exclude_id (pass NULL or 0 for a new booking request).
-- Returns 0 otherwise (including if inputs are NULL).
-- ------------------------------------------------------------
CREATE FUNCTION fn_booking_has_conflict(
    p_booking_date DATE,
    p_room_label   VARCHAR(120),
    p_time_start   TIME,
    p_time_end     TIME,
    p_exclude_id   INT UNSIGNED
)
RETURNS TINYINT(1)
NOT DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_found TINYINT(1) DEFAULT 0;

    IF p_booking_date IS NULL
       OR p_room_label IS NULL
       OR p_time_start IS NULL
       OR p_time_end IS NULL
       OR p_time_end <= p_time_start THEN
        RETURN 0;
    END IF;

    SELECT EXISTS (
        SELECT 1
        FROM lab_bookings lb
        WHERE lb.booking_date = p_booking_date
          AND lb.room_label   = p_room_label
          AND lb.status       = 'approved'
          AND (p_exclude_id IS NULL OR p_exclude_id = 0 OR lb.id <> p_exclude_id)
          AND NOT (lb.time_end <= p_time_start OR lb.time_start >= p_time_end)
    ) INTO v_found;

    RETURN v_found;
END$$

-- ------------------------------------------------------------
-- fn_is_research_mapped
-- Returns 1 if the given research work is linked to at least
-- one Research Agenda item and/or SDG; returns 0 otherwise.
-- ------------------------------------------------------------
CREATE FUNCTION fn_is_research_mapped(
    p_research_work_id INT UNSIGNED
)
RETURNS TINYINT(1)
NOT DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_mapped TINYINT(1) DEFAULT 0;

    IF p_research_work_id IS NULL OR p_research_work_id = 0 THEN
        RETURN 0;
    END IF;

    SELECT EXISTS (
        SELECT 1 FROM research_work_agenda wa
        WHERE wa.research_work_id = p_research_work_id
    ) OR EXISTS (
        SELECT 1 FROM research_work_sdgs ws
        WHERE ws.research_work_id = p_research_work_id
    ) INTO v_mapped;

    RETURN v_mapped;
END$$

DELIMITER ;
