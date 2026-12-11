<?php
/**
 * Database Migration Runner & Verification (CLI ONLY)
 *
 * Usage:
 *   MEDTOUR_ADMIN_PASSWORD='choose-a-strong-password' php database/migrate.php
 *
 * - Refuses to run under a web server: this script must never be reachable
 *   over HTTP (it can create/reset the admin account).
 * - The admin password comes from the MEDTOUR_ADMIN_PASSWORD environment
 *   variable; there is no hardcoded/default password.
 * - An existing admin's password is only reset when
 *   MEDTOUR_ADMIN_RESET_PASSWORD=1 is also set.
 * - DB connection settings can be overridden with DB_HOST / DB_USER /
 *   DB_PASS / DB_NAME environment variables.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: this script can only be run from the command line.\n");
}

$adminPassword = getenv('MEDTOUR_ADMIN_PASSWORD') ?: '';
if (strlen($adminPassword) < 12) {
    fwrite(STDERR, "Set MEDTOUR_ADMIN_PASSWORD to a password of at least 12 characters.\n");
    exit(1);
}

$conn = new mysqli(
    getenv('DB_HOST') ?: 'localhost',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') ?: '',
    getenv('DB_NAME') ?: 'mt_db'
);
if ($conn->connect_error) {
    fwrite(STDERR, "Connection error: " . $conn->connect_error . "\n");
    exit(1);
}
$conn->set_charset("utf8mb4");

// Check admin user
$res = $conn->query("SELECT id, name, email, role, password FROM users WHERE email = 'admin@medtour.com'");
$admin = $res ? $res->fetch_assoc() : null;

if (!$admin) {
    $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, 'admin', 1)");
    $name = 'System Administrator';
    $email = 'admin@medtour.com';
    $stmt->bind_param("sss", $name, $email, $hash);
    $stmt->execute();
    echo "Admin created successfully!\n";
} elseif (getenv('MEDTOUR_ADMIN_RESET_PASSWORD') === '1') {
    $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->bind_param("si", $hash, $admin['id']);
    $stmt->execute();
    echo "Admin password reset from MEDTOUR_ADMIN_PASSWORD.\n";
} else {
    echo "Admin already exists; password left unchanged (set MEDTOUR_ADMIN_RESET_PASSWORD=1 to reset).\n";
}

// Verify tables and columns
$tables = ['hotels', 'appointments', 'hotel_bookings', 'transport_bookings', 'visa_bookings'];
foreach ($tables as $t) {
    $c = $conn->query("SELECT COUNT(*) as cnt FROM `$t`")->fetch_assoc()['cnt'];
    echo "Table $t rows: $c\n";
}

$conn->close();
