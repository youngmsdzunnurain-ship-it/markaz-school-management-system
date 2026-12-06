<?php
declare(strict_types=1);

/**
 * Termux/PHP built-in-server router.
 * Start: php -S 127.0.0.1:1883 -t public public/router.php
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

// Keep old URLs working while exposing clean canonical addresses.
if (preg_match('/^(.+?)\\.html$/i', $route, $page)) {
    $query = parse_url($uri, PHP_URL_QUERY);
    header('Location: /' . $page[1] . (is_string($query) && $query !== '' ? '?' . $query : ''), true, 308);
    exit;
}
if (preg_match('/^api\\/(.+?)\\.php$/i', $route, $api)) {
    $query = parse_url($uri, PHP_URL_QUERY);
    header('Location: /api/' . $api[1] . (is_string($query) && $query !== '' ? '?' . $query : ''), true, 308);
    exit;
}

// PHP's built-in server serves existing non-PHP assets itself.
$requested = $root . DIRECTORY_SEPARATOR . $route;
$real = $route !== '' ? realpath($requested) : false;
if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) &&
    is_file($real) && !preg_match('/\\.php$/i', $real)) {
    return false;
}

// Never expose PHP source or unknown extension-bearing files directly.
if (preg_match('/\\.[a-z0-9]+(?:/|$)/i', $route)) {
    http_response_code(403);
    exit('Forbidden');
}

require $root . DIRECTORY_SEPARATOR . 'index.php';
