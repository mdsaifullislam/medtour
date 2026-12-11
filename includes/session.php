<?php
/**
 * Central secure session bootstrap
 * MedTour Services
 *
 * Every entry point must start the session through startSecureSession()
 * so cookie flags are consistent instead of depending on php.ini:
 * HttpOnly always, SameSite=Lax, Secure whenever the request is HTTPS
 * (directly or via a trusted reverse-proxy header), and a bounded
 * lifetime (SESSION_LIFETIME when constants are loaded, else 24h).
 */

function startSecureSession(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => defined('SESSION_LIFETIME') ? SESSION_LIFETIME : 86400,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
