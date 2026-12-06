<?php
declare(strict_types=1);

/**
 * Development-server router for Termux/PHP's built-in server.
 * Start with: php -S 127.0.0.1:1883 -t public public/router.php
 *
 * Existing static assets are served by the PHP server itself. All application
 * routes pass through the same production front controller.
 */
$root = realpath(__DIR__);
if ($root === false) {
    http_response_code(500);
    exit('Server configuration error.');
}

$uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$path = parse_url($uri, PHP_URL_PATH);
if (!is_string($path) || $path === '' || str_contains($path, "\0")) {
    http_response_code(400);
    exit('Bad Request');
}

$decoded = rawurldecode($path);
if (str_contains($decoded, "\0") || str_contains($decoded, '\\') ||
    preg_match('#(?:^|/)\\.{1,2}(?:/|$)#', $decoded)) {
    http_response_code(403);
    exit('Forbidden');
}

$route = trim($decoded, '/');

// Redirect legacy page and API URLs to extensionless canonical URLs.
// 308 preserves POST/PUT/PATCH/DELETE methods and request bodies.
if (preg_match('/^(.+?)\\.html$/i', $route, $legacyPage)) {
    $query = parse_url($uri, PHP_URL_QUERY);
    header('Location: /' . $legacyPage[1] . (is_string($query) && $query !== '' ? '?' . $query : ''), true, 308);
    exit;
}
if (preg_match('/^api\\/(.+?)\\.php$/i', $route, $legacyApi)) {
    $query = parse_url($uri, PHP_URL_QUERY);
    header('Location: /api/' . $legacyApi[1] . (is_string($query) && $query !== '' ? '?' . $query : ''), true, 308);
    exit;
}

// Serve only real static files directly. PHP source is never served as a file.
$requested = $root . DIRECTORY_SEPARATOR . $route;
$real = realpath($requested);
if ($route !== '' && $real !== false &&
    str_starts_with($real, $root . DIRECTORY_SEPARATOR) &&
    is_file($real) && !preg_match('/\\.php$/i', $real)) {
    return false;
}

// Block direct PHP scripts and all other extension-bearing application paths.
if (preg_match('/\\.[a-z0-9]+(?:/|$)/i', $route)) {
    http_response_code(403);
    exit('Forbidden');
}

require $root . DIRECTORY_SEPARATOR . 'index.php';
