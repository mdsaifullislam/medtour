<?php
/**
 * Action: Unified User Authentication (Login)
 * MedTour Services
 *
 * Authenticates any user role (patient, doctor, admin) through a common login flow
 * and automatically routes to their respective portal dashboard.
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/flash.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/login_throttle.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('public/login.php'));
    exit();
}

requireCsrfToken();

$identifier = trim($_POST['identifier'] ?? ($_POST['username'] ?? ($_POST['email'] ?? '')));
$password   = $_POST['password'] ?? '';
$loginPage  = url('public/login.php');

if (empty($identifier) || empty($password)) {
    setFlash('error', 'Please provide both your email/username and password.');
    header('Location: ' . $loginPage);
    exit();
}

if (loginIsThrottled($identifier)) {
    appLog('LOGIN_THROTTLED', ['identifier' => $identifier]);
    setFlash('error', 'Too many failed login attempts. Please wait 15 minutes and try again.');
    header('Location: ' . $loginPage);
    exit();
}

try {
    $pdo = getDbConnection();
    // Common user lookup by email or username (case-insensitive in standard MariaDB/MySQL collation)
    $stmt = $pdo->prepare("SELECT * FROM users WHERE (email = ? OR name = ?) LIMIT 1");
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();

    // Always run password_verify (against a dummy hash for unknown
    // identifiers) so response timing does not reveal whether an
    // account exists.
    $dummyHash = '$2y$10$oE7fx5AZmXe8.2zo9pCJUum8ROSvDuo0jwhnLseiOkiVuP7M3R3Pu';
    $passwordOk = password_verify($password, $user['password'] ?? $dummyHash);

    if ($user && $passwordOk) {
        if ((int)$user['status'] !== 1) {
            loginRecordFailure($identifier);
            setFlash('error', $user['role'] === ROLE_DOCTOR
                ? 'Your doctor account is pending administrator approval. Please wait for activation before signing in.'
                : 'This account has been deactivated. Please contact administration.');
            header('Location: ' . $loginPage);
            exit();
        }

        loginClearFailures($identifier);
        loginUser($user);
        setFlash('success', 'Welcome back, ' . e($user['name']) . '!');
        redirectByRole($user['role']);
    } else {
        loginRecordFailure($identifier);
        appLog('LOGIN_FAILED', ['identifier' => $identifier]);
        setFlash('error', 'Invalid email, username, or password.');
        header('Location: ' . $loginPage);
        exit();
    }
} catch (Exception $e) {
    appLog('LOGIN_EXCEPTION', ['error' => $e->getMessage()]);
    setFlash('error', 'A secure server error occurred. Please try again.');
    header('Location: ' . $loginPage);
    exit();
}
