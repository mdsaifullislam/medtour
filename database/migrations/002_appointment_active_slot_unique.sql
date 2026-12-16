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

-- PRE-FLIGHT (fails loudly, changes nothing): appointment_date must be
-- DATETIME. The original schema dump (database/mt_db_original.sql) has
-- it as DATE; if production still does, inserted times truncate to
-- midnight -- the 60-minute overlap check would compare against
-- midnight and this unique key would allow only one active appointment
-- per doctor per DAY. If this pre-flight fails, first run:
--
--   ALTER TABLE appointments MODIFY appointment_date DATETIME NOT NULL;
--
-- (existing rows get 00:00:00; review same-day appointments afterwards),
-- then re-run this migration.

DROP PROCEDURE IF EXISTS _mt_preflight_002;
DELIMITER //
CREATE PROCEDURE _mt_preflight_002()
BEGIN
  DECLARE v_type VARCHAR(64) DEFAULT NULL;
  SELECT DATA_TYPE INTO v_type
    FROM information_schema.columns
   WHERE table_schema = DATABASE()
     AND table_name = 'appointments'
     AND column_name = 'appointment_date';
  IF v_type IS NULL THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = '002 preflight: appointments.appointment_date not found; check you selected the right database.';
  ELSEIF v_type NOT IN ('datetime', 'timestamp') THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = '002 preflight: appointment_date is not DATETIME. Run ALTER TABLE appointments MODIFY appointment_date DATETIME NOT NULL; then re-run 002.';
  END IF;
END//
DELIMITER ;
CALL _mt_preflight_002();
DROP PROCEDURE IF EXISTS _mt_preflight_002;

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
