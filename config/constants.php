<?php
/**
 * Application Constants
 * MedTour Services
 */

if (!defined('APP_INIT')) {
    define('APP_INIT', true);
}

define('APP_NAME', 'MedTour Services');
define('APP_TAGLINE', 'World-Class Healthcare Abroad');

// Environment + database configuration.
// Credentials come from environment variables (see .env.example); there
// are no hardcoded fallback credentials. APP_ENV defaults to production,
// where a missing/empty DB_USER or DB_PASS is a fatal configuration
// error instead of silently connecting as a default account.
require_once __DIR__ . '/env.php';

define('APP_ENV', strtolower(trim(medtour_env('APP_ENV') ?? 'production')));
define('APP_IS_PRODUCTION', !in_array(APP_ENV, ['local', 'development', 'testing'], true));

// Non-secret settings fall back to local-development defaults when unset
// or explicitly blank (e.g. a half-filled .env copied from the template).
$dbHost = medtour_env('DB_HOST');
define('DB_HOST', $dbHost !== null && $dbHost !== '' ? $dbHost : 'localhost');
$dbName = medtour_env('DB_NAME');
define('DB_NAME', $dbName !== null && $dbName !== '' ? $dbName : 'mt_db');
$dbCharset = medtour_env('DB_CHARSET');
define('DB_CHARSET', $dbCharset !== null && $dbCharset !== '' ? $dbCharset : 'utf8mb4');
unset($dbHost, $dbName, $dbCharset);

$dbPort = medtour_env('DB_PORT');
$dbPort = $dbPort !== null && $dbPort !== '' ? $dbPort : '3306';
if (!ctype_digit($dbPort) || (int) $dbPort < 1 || (int) $dbPort > 65535) {
    medtour_config_fail(['DB_PORT (must be a number between 1 and 65535)']);
}
define('DB_PORT', (int) $dbPort);

$dbUser = medtour_env('DB_USER');
$dbPass = medtour_env('DB_PASS');
$missingConfig = [];
if ($dbUser === null || $dbUser === '') {
    $missingConfig[] = 'DB_USER';
}
if ($dbPass === null || ($dbPass === '' && APP_IS_PRODUCTION)) {
    // An explicitly empty password is tolerated only outside production
    // (e.g. a local XAMPP install); it must still be set deliberately.
    $missingConfig[] = 'DB_PASS';
}
if ($missingConfig !== []) {
    medtour_config_fail($missingConfig);
}
define('DB_USER', $dbUser);
define('DB_PASS', $dbPass);
unset($dbPort, $dbUser, $dbPass, $missingConfig);

/**
 * Stops the request with a clear configuration error. Variable names are
 * logged (and shown outside production); values never are.
 *
 * @param string[] $problems
 */
function medtour_config_fail(array $problems): void
{
    $message = 'MedTour configuration error: missing or invalid environment '
        . 'variable(s): ' . implode(', ', $problems)
        . '. Copy .env.example to .env and set them, or set them in the '
        . 'server environment. See README "Installation & Setup Guide".';
    error_log($message);

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo APP_IS_PRODUCTION
        ? 'Service temporarily unavailable. Please try again later.'
        : $message;
    exit();
}

// User roles
define('ROLE_PATIENT', 'patient');
define('ROLE_DOCTOR', 'doctor');
define('ROLE_ADMIN', 'admin');

// Status values
define('STATUS_PENDING', 'pending');
define('STATUS_APPROVED', 'approved');
define('STATUS_CONFIRMED', 'confirmed');
define('STATUS_COMPLETED', 'completed');
define('STATUS_CANCELLED', 'cancelled');
define('STATUS_REJECTED', 'rejected');

// File paths
define('ROOT_PATH', dirname(__DIR__));
define('CONFIG_PATH', ROOT_PATH . '/config');
define('INCLUDES_PATH', ROOT_PATH . '/includes');
define('LOGS_PATH', ROOT_PATH . '/logs');

// Session configuration
define('SESSION_LIFETIME', 86400); // 24 hours
