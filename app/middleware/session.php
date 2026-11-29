<?php
declare(strict_types=1);

/**
 * Decide whether browser session cookies must be marked Secure.
 *
 * Direct HTTPS indicators are authoritative. Forwarded protocol headers are
 * trusted only when the deployment explicitly confirms a trusted proxy that
 * overwrites the header; arbitrary client-supplied forwarding headers are
 * otherwise ignored.
 */
function markazSessionCookieSecure(): bool
{
    $https = strtolower(trim((string) ($_SERVER['HTTPS'] ?? '')));
    if (in_array($https, ['on', '1', 'https'], true)) {
        return true;
    }

    if (strtolower(trim((string) ($_SERVER['REQUEST_SCHEME'] ?? ''))) === 'https') {
        return true;
    }

    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }

    if (getenv('MARKAZ_TRUST_PROXY_HTTPS') === '1') {
        return strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
    }

    return false;
}

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionPath = dirname(__DIR__, 2) . '/storage/sessions';

    if (!is_dir($sessionPath)) {
        mkdir($sessionPath, 0700, true);
    }

    session_save_path($sessionPath);

    session_name('MARKAZ_SESSION');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => markazSessionCookieSecure(),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    ini_set('session.use_cookies', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');

    session_start();
}


/**
 * Start an isolated session for public student result access.
 * It deliberately uses a different cookie name from staff authentication.
 */
function startStudentPortalSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionPath = dirname(__DIR__, 2) . '/storage/sessions';
    if (!is_dir($sessionPath)) {
        mkdir($sessionPath, 0700, true);
    }

    session_save_path($sessionPath);
    session_name('MARKAZ_STUDENT_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => markazSessionCookieSecure(),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    ini_set('session.use_cookies', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}
