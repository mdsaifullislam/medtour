<?php
/**
 * Action: Create Hospital Appointment Booking
 * MedTour Services
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/flash.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('patient/hospital.php'));
    exit();
}

requirePatient();
requireCsrfToken();

$patientId = currentPatientId();
$errors = [];

$doctorId        = filter_var($_POST['doctor_id'] ?? '', FILTER_VALIDATE_INT);
$hospitalId      = filter_var($_POST['hospital_id'] ?? '', FILTER_VALIDATE_INT);
$appointmentDate = trim($_POST['appointment_date'] ?? '');
$appointmentTime = trim($_POST['appointment_time'] ?? '');
$notes           = trim($_POST['notes'] ?? '');

// Validation
if (!$hospitalId) {
    $errors['hospital_id'] = 'Please select a hospital.';
}
if (!$doctorId) {
    $errors['doctor_id'] = 'Please select a medical doctor.';
}
if (empty($appointmentDate)) {
    $errors['appointment_date'] = 'Appointment date is required.';
} elseif (!isValidDateString($appointmentDate)) {
    $errors['appointment_date'] = 'Please provide a valid appointment date.';
} elseif (!isDateNotInPast($appointmentDate)) {
    $errors['appointment_date'] = 'Appointment date cannot be in the past.';
}
if ($appointmentTime === '') {
    // No silent 09:00 default: the patient must pick (the form
    // pre-fills a visible time they can change).
    $errors['appointment_time'] = 'Please choose an appointment time.';
} elseif (!isValidTimeString($appointmentTime)) {
    $errors['appointment_time'] = 'Please provide a valid appointment time.';
}
if (strlen($notes) > 2000) {
    $errors['notes'] = 'Notes must be 2000 characters or fewer.';
}
// Combined date+time must not be in the past (today at an earlier time).
$appointmentAt = null;
if (!isset($errors['appointment_date']) && !isset($errors['appointment_time'])) {
    $appointmentAt = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i',
        $appointmentDate . ' ' . $appointmentTime
    );
    if ($appointmentAt === false) {
        $errors['appointment_date'] = 'Please provide a valid appointment date and time.';
    } elseif ($appointmentAt < new DateTimeImmutable('now')) {
        $errors['appointment_date'] = 'Appointment date and time cannot be in the past.';
    } elseif ($appointmentAt > new DateTimeImmutable('+1 year')) {
        // Booking horizon cap (assumption, confirm with owner): also
        // keeps absurd years out of the DATETIME column.
        $errors['appointment_date'] = 'Appointments can be booked at most one year ahead.';
    }
}

$pdo = getDbConnection();

// Verify hospital exists
if ($hospitalId) {
    $stmtH = $pdo->prepare("SELECT id FROM hospitals WHERE id = ?");
    $stmtH->execute([$hospitalId]);
    if (!$stmtH->fetch()) {
        $errors['hospital_id'] = 'The selected hospital does not exist.';
    }
}

// Verify doctor exists and optionally verify hospital relationship
if ($doctorId) {
    $stmtD = $pdo->prepare("SELECT d.id, d.hospital_id FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND u.role = 'doctor' AND u.status = 1");
    $stmtD->execute([$doctorId]);
    $doc = $stmtD->fetch();
    if (!$doc) {
        $errors['doctor_id'] = 'The selected doctor does not exist or is not currently bookable.';
    } elseif ($doc['hospital_id'] && $hospitalId && (int)$doc['hospital_id'] !== $hospitalId) {
        $errors['doctor_id'] = 'The selected doctor is affiliated with another hospital facility.';
    }
}

if (!empty($errors)) {
    setFormFlash($_POST, $errors);
    setFlash('error', 'Please resolve the appointment booking errors below.');
    header('Location: ' . url('patient/hospital.php'));
    exit();
}

// Combine date and time for DATETIME column (already strictly validated).
$datetimeStr = $appointmentAt->format('Y-m-d H:i:s');
$slotEndStr  = $appointmentAt->modify('+60 minutes')->format('Y-m-d H:i:s');

try {
    $pdo->beginTransaction();

    // Lock the doctor row so concurrent bookings for the same doctor
    // serialise here; re-check bookability under the lock.
    $stmtLock = $pdo->prepare("SELECT d.id, d.hospital_id FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND u.role = 'doctor' AND u.status = 1 FOR UPDATE");
    $stmtLock->execute([$doctorId]);
    $lockedDoc = $stmtLock->fetch();
    if (!$lockedDoc || ($lockedDoc['hospital_id'] && (int)$lockedDoc['hospital_id'] !== $hospitalId)) {
        $pdo->rollBack();
        setFormFlash($_POST, ['doctor_id' => 'The selected doctor is not currently bookable at this hospital.']);
        setFlash('error', 'Please resolve the appointment booking errors below.');
        header('Location: ' . url('patient/hospital.php'));
        exit();
    }

    // Lock the patient row too (same lock order in every request) so a
    // patient cannot race two overlapping bookings with different doctors.
    $stmtLockPatient = $pdo->prepare("SELECT id FROM patients WHERE id = ? FOR UPDATE");
    $stmtLockPatient->execute([$patientId]);
    if (!$stmtLockPatient->fetch()) {
        $pdo->rollBack();
        setFlash('error', 'Your patient profile could not be found. Please contact support.');
        header('Location: ' . url('patient/hospital.php'));
        exit();
    }

    // Re-verify the hospital inside the transaction too (it was only
    // checked before the locks, so it could have been deleted since).
    $stmtLockHospital = $pdo->prepare("SELECT id FROM hospitals WHERE id = ? FOR UPDATE");
    $stmtLockHospital->execute([$hospitalId]);
    if (!$stmtLockHospital->fetch()) {
        $pdo->rollBack();
        setFormFlash($_POST, ['hospital_id' => 'The selected hospital does not exist.']);
        setFlash('error', 'Please resolve the appointment booking errors below.');
        header('Location: ' . url('patient/hospital.php'));
        exit();
    }

    // Double-booking guard: no overlapping active (pending/approved)
    // appointment for this doctor, and none for this patient either.
    // Cancelled/completed appointments do not block. Slots are treated
    // as 60 minutes because appointments have no duration column.
    $stmtConflict = $pdo->prepare("
        SELECT id FROM appointments
        WHERE status IN ('pending', 'approved')
          AND (doctor_id = ? OR patient_id = ?)
          AND appointment_date < ?
          AND DATE_ADD(appointment_date, INTERVAL 60 MINUTE) > ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmtConflict->execute([$doctorId, $patientId, $slotEndStr, $datetimeStr]);
    if ($stmtConflict->fetch()) {
        $pdo->rollBack();
        setFormFlash($_POST, ['appointment_date' => 'That time slot is already booked. Please choose another time.']);
        setFlash('error', 'That time slot is already booked. Please choose another time.');
        header('Location: ' . url('patient/hospital.php'));
        exit();
    }

    $stmt = $pdo->prepare("INSERT INTO appointments (patient_id, doctor_id, hospital_id, appointment_date, status, notes, created_at) VALUES (?, ?, ?, ?, 'pending', ?, NOW())");
    $stmt->execute([$patientId, $doctorId, $hospitalId, $datetimeStr, $notes ?: null]);
    $appointmentId = (int)$pdo->lastInsertId();

    $refNo = generateReferenceNumber('APT', $appointmentId);
    $upStmt = $pdo->prepare("UPDATE appointments SET reference_no = ? WHERE id = ?");
    $upStmt->execute([$refNo, $appointmentId]);

    $pdo->commit();

    appLog('BOOKING_HOSPITAL_CREATED', [
        'patient_id' => $patientId,
        'appointment_id' => $appointmentId,
        'reference_no' => $refNo,
    ]);

    setFlash('success', "Appointment scheduled successfully! Reference: <strong>" . e($refNo) . "</strong>. Status: Pending confirmation.");
    header('Location: ' . url('patient/bookings.php'));
    exit();
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Unique active-slot constraint (migration 002), if applied, turns a
    // lost race into SQLSTATE 23000 instead of a duplicate booking.
    // Only that key means "slot taken": other 23000s (FK failures,
    // reference_no collisions) are real errors and fall through to the
    // generic logged path instead of being misreported as a conflict.
    if ($e instanceof PDOException && $e->getCode() === '23000'
        && str_contains((string)($e->errorInfo[2] ?? $e->getMessage()), 'uq_appointments_active_doctor_slot')) {
        setFormFlash($_POST, ['appointment_date' => 'That time slot is already booked. Please choose another time.']);
        setFlash('error', 'That time slot is already booked. Please choose another time.');
        header('Location: ' . url('patient/hospital.php'));
        exit();
    }
    appLog('BOOKING_HOSPITAL_ERROR', ['error' => $e->getMessage()]);
    setFormFlash($_POST, ['general' => 'Database error while saving appointment.']);
    setFlash('error', 'Unable to book hospital appointment. Please try again.');
    header('Location: ' . url('patient/hospital.php'));
    exit();
}
