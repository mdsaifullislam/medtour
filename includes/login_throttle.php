<?php
/**
 * Login throttling (file-based, no schema change)
 * MedTour Services
 *
 * Tracks failed login attempts per IP + identifier in the system temp
 * directory. After LOGIN_MAX_ATTEMPTS failures inside the window,
 * further attempts are refused until the window passes. A successful
 * login clears the counter. This is a lightweight brake on password
 * guessing for a single-server deployment; a multi-server deployment
 * should move this state to the database or a shared cache.
 */

define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_WINDOW_SECONDS', 900); // 15 minutes

function loginThrottleFile(string $identifier): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = hash('sha256', $ip . '|' . strtolower(trim($identifier)));
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'medtour_login_' . $key . '.json';
}

/** @return int[] timestamps of recent failures */
function loginThrottleFailures(string $identifier): array
{
    $file = loginThrottleFile($identifier);
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string)@file_get_contents($file), true);
    $failures = is_array($data['failures'] ?? null) ? $data['failures'] : [];
    $cutoff = time() - LOGIN_WINDOW_SECONDS;
    return array_values(array_filter($failures, fn($t) => is_int($t) && $t > $cutoff));
}

function loginIsThrottled(string $identifier): bool
{
    return count(loginThrottleFailures($identifier)) >= LOGIN_MAX_ATTEMPTS;
}

function loginRecordFailure(string $identifier): void
{
    $failures = loginThrottleFailures($identifier);
    $failures[] = time();
    @file_put_contents(
        loginThrottleFile($identifier),
        json_encode(['failures' => $failures]),
        LOCK_EX
    );
}

function loginClearFailures(string $identifier): void
{
    @unlink(loginThrottleFile($identifier));
}
