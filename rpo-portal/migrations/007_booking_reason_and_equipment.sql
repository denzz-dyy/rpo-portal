-- 007_booking_reason_and_equipment.sql
-- Adds fields needed for the improved booking workflow:
--   - decision_reason: why a booking was approved/rejected (shown to the student)
--   - equipment_needed: optional equipment list requested at booking time
--   - room_label: which lab/room was booked (defaults to the main research lab)

ALTER TABLE lab_bookings
    ADD COLUMN room_label       VARCHAR(120) NOT NULL DEFAULT 'Research Lab 1' AFTER purpose,
    ADD COLUMN equipment_needed VARCHAR(255) NULL     AFTER group_members,
    ADD COLUMN decision_reason  VARCHAR(500) NULL     AFTER approved_at;
