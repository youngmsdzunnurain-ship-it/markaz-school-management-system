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
/**
 * Validate browser origin for cookie-authenticated state changes.
 * Safe methods remain unaffected. If Origin is unavailable, Referer is used;
 * missing or malformed provenance fails closed for mutation requests.
 */
function markazRequestHasSameOriginForMutation(): bool
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return true;
    }

    $source = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($source === '') {
        $source = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
    }
    if ($source === '' || strtolower($source) === 'null') {
        return false;
    }

    $sourceParts = parse_url($source);
    $requestHost = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (!is_array($sourceParts)
        || empty($sourceParts['scheme'])
        || empty($sourceParts['host'])
        || isset($sourceParts['user'])
        || isset($sourceParts['pass'])
        || $requestHost === '') {
        return false;
    }

    $requestScheme = markazSessionCookieSecure() ? 'https' : 'http';
    $requestParts = parse_url($requestScheme . '://' . $requestHost);
    if (!is_array($requestParts) || empty($requestParts['host'])) {
        return false;
    }

    $sourceScheme = strtolower((string) $sourceParts['scheme']);
    if (!in_array($sourceScheme, ['http', 'https'], true)
        || $sourceScheme !== $requestScheme
        || strcasecmp((string) $sourceParts['host'], (string) $requestParts['host']) !== 0) {
        return false;
    }

    $defaultPort = $requestScheme === 'https' ? 443 : 80;
    $sourcePort = (int) ($sourceParts['port'] ?? $defaultPort);
    $requestPort = (int) ($requestParts['port'] ?? $defaultPort);

    return $sourcePort === $requestPort;
}

function markazRequireSameOriginMutation(): void
{
    if (markazRequestHasSameOriginForMutation()) {
        return;
    }

    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode([
        'success' => false,
        'message' => 'Cross-origin or unverifiable state-changing requests are not allowed. Reload MARKAZ and try again.'
    ]);
    exit;
}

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
    markazRequireSameOriginMutation();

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
    markazRequireSameOriginMutation();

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


/**
 * Start an isolated session for Online Learning students.
 * Student logins must never reuse or overwrite the staff authentication cookie.
 */
function startOnlineClassStudentSession(): void
{
    markazRequireSameOriginMutation();

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionPath = dirname(__DIR__, 2) . '/storage/sessions';
    if (!is_dir($sessionPath)) {
        mkdir($sessionPath, 0700, true);
    }

    session_save_path($sessionPath);
    session_name('MARKAZ_ONLINE_STUDENT_SESSION');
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
