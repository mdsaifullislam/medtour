-- Migration 002: database-level double-booking guard for appointments
-- Database: mt_db
--
-- Run manually once (phpMyAdmin / mysql CLI). NOT run automatically.
--
-- Before running: resolve any existing duplicate active appointments for
-- the same doctor at the exact same start time, or adding the unique key
-- will fail (that failure is the point -- it surfaces real duplicates):
--
--   SELECT doctor_id, appointment_date, COUNT(*) AS c
--   FROM appointments
--   WHERE status IN ('pending', 'approved')
--   GROUP BY doctor_id, appointment_date
--   HAVING c > 1;
--
-- Cancelled/completed appointments get a NULL slot key, so they never
-- block rebooking the same time. Note this guards the exact start time
-- only; the application additionally checks 60-minute overlap inside a
-- transaction (actions/create_hospital_booking.php).

SET @col_exists_slot = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'appointments' AND column_name = 'active_doctor_slot');
SET @sql_slot = IF(@col_exists_slot = 0,
  'ALTER TABLE appointments ADD COLUMN active_doctor_slot VARCHAR(64) GENERATED ALWAYS AS (CASE WHEN status IN (''pending'', ''approved'') THEN CONCAT(doctor_id, ''|'', appointment_date) ELSE NULL END) STORED',
  'SELECT 1');
PREPARE stmt_slot FROM @sql_slot;
EXECUTE stmt_slot;
DEALLOCATE PREPARE stmt_slot;

SET @uq_exists_slot = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'appointments' AND index_name = 'uq_appointments_active_doctor_slot');
SET @sql_uq_slot = IF(@uq_exists_slot = 0,
  'ALTER TABLE appointments ADD UNIQUE KEY uq_appointments_active_doctor_slot (active_doctor_slot)',
  'SELECT 1');
PREPARE stmt_uq_slot FROM @sql_uq_slot;
EXECUTE stmt_uq_slot;
DEALLOCATE PREPARE stmt_uq_slot;
