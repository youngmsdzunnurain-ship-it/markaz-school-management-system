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
if (str_contains($decoded, "\0") || str_contains($decoded, '\\')) {
    http_response_code(400);
    exit('Bad Request');
}

$route = trim($decoded, '/');

// The root URL is the public homepage; /home is a legacy alias.
if ($route === 'home') {
    $query = parse_url($uri, PHP_URL_QUERY);
    header('Location: /' . (is_string($query) && $query !== '' ? '?' . $query : ''), true, 308);
    exit;
}
if ($route === '') {
    $homepage = realpath($root . DIRECTORY_SEPARATOR . 'index.html');
    if ($homepage === false || !is_file($homepage) || !str_starts_with($homepage, $root . DIRECTORY_SEPARATOR)) {
        http_response_code(500);
        exit('Homepage is unavailable.');
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') readfile($homepage);
    exit;
}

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

// Serve only an explicit allowlist of public static asset types. This keeps
// dotfiles, .htaccess files, source files and unknown extensions private.
$assetExtensions = [
    'css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'avif', 'ico',
    'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp4', 'webm', 'mp3', 'wav',
    'pdf', 'json', 'webmanifest', 'xml', 'txt', 'shtml'
];
$requested = $root . DIRECTORY_SEPARATOR . $route;
$real = $route !== '' ? realpath($requested) : false;
$extension = strtolower(pathinfo($route, PATHINFO_EXTENSION));
$basename = basename($route);
if ($real !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) &&
    is_file($real) && !str_starts_with($basename, '.') &&
    in_array($extension, $assetExtensions, true)) {
    return false;
}

// Never expose PHP source or unknown extension-bearing files directly.
if (preg_match('#\\.[a-z0-9]+(?:/|$)#i', $route)) {
    http_response_code(403);
    exit('Forbidden');
}

require $root . DIRECTORY_SEPARATOR . 'index.php';
