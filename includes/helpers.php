<?php
/**
 * Application Helpers & Logging
 * MedTour Services
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Escapes string safely for HTML output (prevents XSS).
 *
 * @param mixed $value
 * @return string
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Resolves application relative URL based on script location.
 *
 * @param string $path
 * @return string
 */
function url(string $path = ''): string
{
    // Determine base URL dynamically
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    // Look for /medtour/ in script name
    $pos = strpos($scriptName, '/medtour/');
    $base = ($pos !== false) ? '/medtour' : '';
    
    $cleanPath = ltrim($path, '/');
    return $base . ($cleanPath ? '/' . $cleanPath : '');
}

/**
 * Formats date into readable string.
 *
 * @param string|null $date
 * @param string $format
 * @return string
 */
function formatDate(?string $date, string $format = 'M d, Y'): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : e($date);
}

/**
 * Formats datetime into readable string.
 *
 * @param string|null $datetime
 * @param string $format
 * @return string
 */
function formatDateTime(?string $datetime, string $format = 'M d, Y g:i A'): string
{
    if (empty($datetime)) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts ? date($format, $ts) : e($datetime);
}

/**
 * Returns formatted status badge HTML with accessible attributes.
 *
 * @param string $status
 * @return string
 */
function renderStatusBadge(string $status): string
{
    $statusLower = strtolower(trim($status));
    $classes = match($statusLower) {
        'pending'   => 'badge badge-warning',
        'approved', 'confirmed' => 'badge badge-success',
        'completed' => 'badge badge-info',
        'cancelled', 'rejected' => 'badge badge-danger',
        default     => 'badge badge-secondary',
    };

    return sprintf(
        '<span class="%s" aria-label="Status: %s">%s</span>',
        $classes,
        e(ucfirst($statusLower)),
        e(ucfirst($statusLower))
    );
}

/**
 * Generates human-readable reference number.
 *
 * @param string $prefix
 * @param int $id
 * @return string
 */
function generateReferenceNumber(string $prefix, int $id): string
{
    return sprintf('MED-%s-%05d', strtoupper($prefix), $id);
}

/**
 * General Application Logger
 * Logs authentication events, booking creations, errors, etc.
 * Sensitive data (passwords, passport numbers) is strictly stripped.
 *
 * @param string $action
 * @param array $context
 */
function appLog(string $action, array $context = []): void
{
    $logDir = LOGS_PATH;
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    // Sanitize context: remove sensitive information
    $sanitized = [];
    $sensitiveKeys = ['password', 'confirm_password', 'passport_no', 'passport_number', 'credit_card', 'cvv'];
    foreach ($context as $key => $val) {
        if (in_array(strtolower($key), $sensitiveKeys, true)) {
            $sanitized[$key] = '[REDACTED]';
        } else {
            $sanitized[$key] = is_scalar($val) ? $val : json_encode($val);
        }
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $userId = $_SESSION['user']['id'] ?? ($_SESSION['user_id'] ?? 'Guest');
    $userRole = $_SESSION['user']['role'] ?? ($_SESSION['role'] ?? 'Guest');

    $line = sprintf(
        "[%s] [%s] User:%s Role:%s Action:%s Details:%s\n",
        date('Y-m-d H:i:s'),
        $ip,
        $userId,
        $userRole,
        $action,
        json_encode($sanitized)
    );

    @file_put_contents($logDir . '/app.log', $line, FILE_APPEND);
}

/**
 * Administrator Audit Logger
 * Logs administrator actions into database admin_logs and file log.
 *
 * @param int $adminId
 * @param string $action
 */
function adminLog(int $adminId, string $action): void
{
    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, created_at) VALUES (?, ?, NOW())");
        $stmt->execute([$adminId, $action]);
    } catch (Exception $e) {
        // Fallback to file logging if DB log fails
        appLog('ADMIN_LOG_DB_ERROR', ['error' => $e->getMessage()]);
    }
    appLog('ADMIN_ACTION', ['admin_id' => $adminId, 'action' => $action]);
}

/**
 * Checks if status transition is allowed for a user role.
 *
 * @param string $role
 * @param string $currentStatus
 * @param string $targetStatus
 * @return bool
 */
function isStatusTransitionAllowed(string $role, string $currentStatus, string $targetStatus): bool
{
    $current = strtolower($currentStatus);
    $target  = strtolower($targetStatus);

    if ($current === $target) {
        return true;
    }

    return in_array($target, allowedStatusTransitions($role, $current), true);
}

/**
 * Statuses reachable from $currentStatus for a role (excluding staying
 * in the same status, which is always allowed). Single source of truth
 * for both validation and the status dropdowns, so the UI never offers
 * a transition the server will reject.
 *
 * @return string[]
 */
function allowedStatusTransitions(string $role, string $currentStatus): array
{
    $current = strtolower($currentStatus);

    if ($role === ROLE_PATIENT) {
        // Patients can only transition pending to cancelled
        return $current === 'pending' ? ['cancelled'] : [];
    }

    if ($role === ROLE_DOCTOR) {
        // Doctors can approve pending, complete approved, or cancel pending
        return match ($current) {
            'pending'  => ['approved', 'cancelled'],
            'approved' => ['completed'],
            default    => [],
        };
    }

    if ($role === ROLE_ADMIN) {
        $allowed = [
            'pending'   => ['approved', 'confirmed', 'rejected', 'cancelled'],
            'approved'  => ['completed', 'cancelled'],
            'confirmed' => ['completed', 'cancelled'],
            'rejected'  => [],
            'completed' => [],
            'cancelled' => [],
        ];
        return $allowed[$current] ?? [];
    }

    return [];
}

/**
 * Executes an UPDATE whose WHERE clause already pins the expected
 * current status (WHERE id = ? AND status = ?), so a request that read
 * the row before a concurrent status change cannot resurrect or
 * overwrite it. Returns false when the row's status no longer matches
 * what the caller validated against (stale read).
 *
 * MySQL reports *changed* rows, so a same-status update that changes
 * nothing reports 0 even though it matched; that case is confirmed by
 * re-reading the status instead of being treated as a conflict.
 * $table must be a hard-coded internal name, never user input.
 */
function executeConditionalStatusUpdate(PDOStatement $stmt, PDO $pdo, string $table, int $id, string $expectedStatus, string $newStatus): bool
{
    $stmt->execute();
    if ($stmt->rowCount() > 0) {
        return true;
    }
    if (strtolower($expectedStatus) !== strtolower($newStatus)) {
        return false;
    }
    $check = $pdo->prepare("SELECT status FROM `$table` WHERE id = ?");
    $check->execute([$id]);
    $row = $check->fetch();
    return $row !== false && strtolower((string)$row['status']) === strtolower($expectedStatus);
}

/**
 * True when another active (pending/approved) appointment overlaps the
 * 60-minute slot starting at $appointmentDate ('Y-m-d H:i:s') for this
 * doctor or patient. Call inside a transaction that has locked the
 * doctor row (then the patient row) so the check and the following
 * conditional update serialise against the create path, which takes
 * the same locks in the same order.
 */
function appointmentSlotConflict(PDO $pdo, int $doctorId, int $patientId, string $appointmentDate, int $excludeAppointmentId): bool
{
    $start = new DateTimeImmutable($appointmentDate);
    $stmt = $pdo->prepare("
        SELECT id FROM appointments
        WHERE status IN ('pending', 'approved')
          AND id <> ?
          AND (doctor_id = ? OR patient_id = ?)
          AND appointment_date < ?
          AND DATE_ADD(appointment_date, INTERVAL 60 MINUTE) > ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([
        $excludeAppointmentId,
        $doctorId,
        $patientId,
        $start->modify('+60 minutes')->format('Y-m-d H:i:s'),
        $start->format('Y-m-d H:i:s'),
    ]);
    return $stmt->fetch() !== false;
}


/**
 * Masks a passport number for list views: only the last 3 characters
 * are shown, server-side, so the full value never reaches the page.
 * Short/empty values reveal nothing.
 */
function maskPassport(?string $passport): string
{
    $value = trim((string)$passport);
    if ($value === '') {
        return '—';
    }
    // Reveal nothing for short values: last-3 of a 5-6 character
    // passport would expose half or more of it.
    if (strlen($value) <= 6) {
        return '****';
    }
    return '******' . substr($value, -3);
}

/**
 * Statuses valid for each booking type, matching the schema enums in
 * database/mt_db.sql (appointments have no confirmed/rejected, hotel
 * and transport have no approved/rejected, visa has no confirmed).
 *
 * @return string[]
 */
function allowedBookingStatuses(string $type): array
{
    return match ($type) {
        'hospital'  => ['pending', 'approved', 'completed', 'cancelled'],
        'hotel',
        'transport' => ['pending', 'confirmed', 'completed', 'cancelled'],
        'visa'      => ['pending', 'approved', 'rejected', 'completed', 'cancelled'],
        default     => [],
    };
}

/**
 * True only for a same-site absolute path. Rejects protocol-relative
 * //host, backslashes, schemes and control characters (open redirect).
 */
function isSafeLocalReturnUrl(string $url): bool
{
    if ($url === '' || $url[0] !== '/' || str_starts_with($url, '//')) {
        return false;
    }
    if (str_contains($url, '\\') || preg_match('/[\x00-\x20\x7f]/', $url)) {
        return false;
    }
    $parts = parse_url($url);
    return $parts !== false && empty($parts['scheme']) && empty($parts['host']);
}
