<?php
declare(strict_types=1);

function normaliseImageUrl(string $url, string $baseUrl): ?string
{
    $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($url === '' || str_starts_with($url, 'data:') || str_starts_with($url, 'blob:') || str_starts_with($url, '#')) return null;
    if (preg_match('/^(javascript:|file:)/i', $url) || str_starts_with($url, '//')) return null;
    if (preg_match('/^https?:\/\//i', $url)) return $url;

    $path = parse_url($url, PHP_URL_PATH);
    if (!is_string($path) || $path === '') return null;
    $basePath = parse_url($baseUrl, PHP_URL_PATH) ?: '/';
    $directory = str_ends_with($basePath, '.css') || str_ends_with($basePath, '.html') ? dirname($basePath) : $basePath;
    $combined = str_starts_with($path, '/') ? $path : rtrim($directory, '/') . '/' . $path;
    $segments = [];
    foreach (explode('/', $combined) as $segment) {
        if ($segment === '' || $segment === '.') continue;
        if ($segment === '..') array_pop($segments);
        else $segments[] = $segment;
    }
    return '/' . implode('/', $segments);
}

function discoverImages(string $publicRoot): array
{
    $found = [];
    $add = static function (string $raw, string $base) use (&$found): void {
        $url = normaliseImageUrl($raw, $base);
        if ($url === null) return;
        $parsedUrl = parse_url($url);
        $host = strtolower((string) ($parsedUrl['host'] ?? ''));
        $urlPath = strtolower((string) ($parsedUrl['path'] ?? ''));
        if (in_array($host, ['fonts.googleapis.com', 'fonts.gstatic.com'], true) || preg_match('/\.(?:css|woff2?|ttf|eot|otf)$/i', $urlPath)) return;

        $key = hash('sha256', $url);
        $filename = strtolower(pathinfo((string) (parse_url($url, PHP_URL_PATH) ?? ''), PATHINFO_FILENAME));
        $labels = [
            'markaz-logo' => 'School logo', 'main-building' => 'Main school building',
            'main-building-1920x1080' => 'Main school building', 'second-building' => 'Second school building',
            'director-portrait' => 'Director portrait', 'gallery-young-learners' => 'Young learners gallery photo',
            'gallery-event' => 'School event gallery photo', 'gallery-graduation' => 'Graduation gallery photo'
        ];
        $label = $labels[$filename] ?? (str_starts_with($filename, 'photo-') ? 'School / facility photograph' : 'Website image');
        $found[$key] ??= ['key' => $key, 'url' => $url, 'label' => $label, 'replacement' => null];
    };

    foreach (glob($publicRoot . '/*.html') ?: [] as $file) {
        if (str_contains(basename($file), '.before')) continue;
        $html = @file_get_contents($file);
        if (!is_string($html)) continue;
        $page = '/' . basename($file);
        if (preg_match_all('/<(?:img|source)\b[^>]*\b(?:src|srcset)\s*=\s*["\']([^"\']+)["\']/i', $html, $matches)) {
            foreach ($matches[1] as $value) {
                foreach (preg_split('/\s*,\s*/', $value) as $candidate) {
                    $add(preg_split('/\s+/', trim($candidate))[0] ?? '', $page);
                }
            }
        }
        if (preg_match_all('/<link\b[^>]*\brel\s*=\s*["\'][^"\']*(?:icon|apple-touch-icon)[^"\']*["\'][^>]*\bhref\s*=\s*["\']([^"\']+)["\']/i', $html, $matches)) {
            foreach ($matches[1] as $value) $add($value, $page);
        }
        if (preg_match_all('/<link\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\'][^>]*\brel\s*=\s*["\'][^"\']*(?:icon|apple-touch-icon)[^"\']*["\']/i', $html, $matches)) {
            foreach ($matches[1] as $value) $add($value, $page);
        }
        if (preg_match_all('/<meta\b[^>]*\bcontent\s*=\s*["\']([^"\']+)["\'][^>]*>/i', $html, $metaTags)) {
            foreach ($metaTags[0] as $tag) {
                if (preg_match('/\b(?:og:image|twitter:image)\b/i', $tag) && preg_match('/\bcontent\s*=\s*["\']([^"\']+)["\']/i', $tag, $match)) $add($match[1], $page);
            }
        }
        if (preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $html, $matches)) {
            foreach ($matches[1] as $value) $add($value, $page);
        }
    }
    foreach (glob($publicRoot . '/css/*.css') ?: [] as $file) {
        if (str_contains(basename($file), '.before')) continue;
        $css = @file_get_contents($file);
        if (!is_string($css)) continue;
        if (preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $css, $matches)) {
            foreach ($matches[1] as $value) $add($value, '/css/' . basename($file));
        }
    }
    return array_values($found);
}
