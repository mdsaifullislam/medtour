<?php
/**
 * Action: Update Booking Status
 * MedTour Services
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/flash.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('public/index.php'));
    exit();
}

requireLogin();
requireCsrfToken();

$user = currentUser();
$id        = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
$type      = trim($_POST['type'] ?? '');
$newStatus = strtolower(trim($_POST['status'] ?? ''));

$tableMap = [
    'hospital'  => 'appointments',
    'hotel'     => 'hotel_bookings',
    'transport' => 'transport_bookings',
    'visa'      => 'visa_bookings',
];

if (!$id || !isset($tableMap[$type])) {
    setFlash('error', 'Invalid booking reference or type specified.');
    redirectByRole($user['role']);
}

$table = $tableMap[$type];
$pdo = getDbConnection();

// Fetch target booking
$stmt = $pdo->prepare("SELECT * FROM `$table` WHERE id = ?");
$stmt->execute([$id]);
$booking = $stmt->fetch();

if (!$booking) {
    setFlash('error', 'The requested record could not be found.');
    redirectByRole($user['role']);
}

$currentStatus = strtolower($booking['status'] ?? 'pending');

if (!in_array($newStatus, allowedBookingStatuses($type), true)) {
    setFlash('error', 'Status ' . e(ucfirst($newStatus)) . ' is not valid for ' . e($type) . ' bookings.');
    redirectByRole($user['role']);
}

// Authorization & Permission Checks
$allowed = false;
$role = $user['role'];

if ($role === ROLE_ADMIN) {
    // Admin has full authorized access to lifecycle updates
    $allowed = isStatusTransitionAllowed(ROLE_ADMIN, $currentStatus, $newStatus);
} elseif ($role === ROLE_DOCTOR && $type === 'hospital') {
    // Doctor can only update their own appointments
    $doctorId = currentDoctorId();
    if ((int)$booking['doctor_id'] === $doctorId) {
        $allowed = isStatusTransitionAllowed(ROLE_DOCTOR, $currentStatus, $newStatus);
    } else {
        appLog('UNAUTHORIZED_DOCTOR_ACCESS', ['user_id' => $user['id'], 'appointment_id' => $id]);
    }
} elseif ($role === ROLE_PATIENT) {
    // Patients can only cancel their own pending bookings
    $patientId = currentPatientId();
    if ((int)$booking['patient_id'] === $patientId && $currentStatus === 'pending' && $newStatus === 'cancelled') {
        $allowed = true;
    } else {
        appLog('UNAUTHORIZED_PATIENT_ACCESS', ['user_id' => $user['id'], 'booking_id' => $id, 'type' => $type]);
    }
}

if (!$allowed) {
    setFlash('error', 'You do not have permission to transition this record from ' . e(ucfirst($currentStatus)) . ' to ' . e(ucfirst($newStatus)) . '.');
    if ($role === ROLE_ADMIN) {
        header('Location: ' . url("admin/{$type}_bookings.php"));
    } elseif ($role === ROLE_DOCTOR) {
        header('Location: ' . url('doctor/appointments.php'));
    } else {
        header('Location: ' . url('patient/bookings.php'));
    }
    exit();
}

try {
    // Transitioning an appointment into an active status re-validates
    // the slot under the same doctor-then-patient locks the create
    // path takes, so approving one of two legacy overlapping pendings
    // cannot double-book. Every path updates conditionally on the
    // status this request validated against: a stale read (e.g. the
    // patient cancelled and the slot was rebooked in between) matches
    // zero rows instead of resurrecting the appointment.
    $needsSlotCheck = $type === 'hospital'
        && in_array($newStatus, ['pending', 'approved'], true)
        && $newStatus !== $currentStatus;

    if ($needsSlotCheck) {
        $pdo->beginTransaction();
        $lockDoc = $pdo->prepare("SELECT id FROM doctors WHERE id = ? FOR UPDATE");
        $lockDoc->execute([(int)$booking['doctor_id']]);
        $lockDoc->fetch();
        $lockPat = $pdo->prepare("SELECT id FROM patients WHERE id = ? FOR UPDATE");
        $lockPat->execute([(int)$booking['patient_id']]);
        $lockPat->fetch();

        if (appointmentSlotConflict($pdo, (int)$booking['doctor_id'], (int)$booking['patient_id'], (string)$booking['appointment_date'], $id)) {
            $pdo->rollBack();
            setFlash('error', 'That time slot overlaps another active appointment. Cancel the conflicting appointment first.');
            header('Location: ' . url($role === ROLE_DOCTOR ? 'doctor/appointments.php' : "admin/{$type}_bookings.php"));
            exit();
        }
    }

    $stmtUp = $pdo->prepare("UPDATE `$table` SET status = ? WHERE id = ? AND status = ?");
    $stmtUp->bindValue(1, $newStatus);
    $stmtUp->bindValue(2, $id, PDO::PARAM_INT);
    $stmtUp->bindValue(3, $booking['status']);
    $updated = executeConditionalStatusUpdate($stmtUp, $pdo, $table, $id, $currentStatus, $newStatus);

    if (!$updated) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('error', 'This record was changed by someone else in the meantime. Please review its current status and try again.');
        if ($role === ROLE_ADMIN) {
            header('Location: ' . url("admin/{$type}_bookings.php"));
        } elseif ($role === ROLE_DOCTOR) {
            header('Location: ' . url('doctor/appointments.php'));
        } else {
            header('Location: ' . url('patient/bookings.php'));
        }
        exit();
    }

    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    $ref = $booking['reference_no'] ?? "#{$id}";

    if ($role === ROLE_ADMIN) {
        adminLog($user['id'], "Updated {$type} booking {$ref} status from '{$currentStatus}' to '{$newStatus}'");
    } else {
        appLog('BOOKING_STATUS_UPDATED', [
            'user_id' => $user['id'],
            'role'    => $role,
            'type'    => $type,
            'id'      => $id,
            'old'     => $currentStatus,
            'new'     => $newStatus,
        ]);
    }

    setFlash('success', ucfirst($type) . " booking {$ref} status successfully updated to <strong>" . e(ucfirst($newStatus)) . "</strong>.");

    // Redirect to appropriate return URL
    $returnUrl = trim($_POST['return_url'] ?? '');
    if (isSafeLocalReturnUrl($returnUrl)) {
        header('Location: ' . $returnUrl);
    } elseif ($role === ROLE_ADMIN) {
        header('Location: ' . url("admin/{$type}_bookings.php"));
    } elseif ($role === ROLE_DOCTOR) {
        header('Location: ' . url('doctor/appointments.php'));
    } else {
        header('Location: ' . url('patient/bookings.php'));
    }
    exit();
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // With migration 002 applied, losing an exact-slot race surfaces as
    // the active-slot unique key; report that as a slot conflict, not
    // a generic database error. Other 23000s stay generic + logged.
    if ($e instanceof PDOException && $e->getCode() === '23000'
        && str_contains((string)($e->errorInfo[2] ?? $e->getMessage()), 'uq_appointments_active_doctor_slot')) {
        setFlash('error', 'That time slot is already booked by another active appointment.');
        redirectByRole($role);
    }
    appLog('BOOKING_UPDATE_ERROR', ['error' => $e->getMessage()]);
    setFlash('error', 'Database error updating booking status.');
    redirectByRole($role);
}
