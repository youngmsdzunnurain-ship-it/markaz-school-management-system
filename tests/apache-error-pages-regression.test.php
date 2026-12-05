<?php
declare(strict_types=1);

$rules = file_get_contents(__DIR__ . '/../public/.htaccess');
$error403 = file_get_contents(__DIR__ . '/../public/403.shtml');
$error404 = file_get_contents(__DIR__ . '/../public/404.shtml');

function apacheErrorCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

apacheErrorCheck(str_contains($rules, 'ErrorDocument 403 /403.shtml'), 'Apache must serve the custom 403 page');
apacheErrorCheck(str_contains($rules, 'ErrorDocument 404 /404.shtml'), 'Apache must serve the custom 404 page');
apacheErrorCheck(str_contains($error403, '403') && str_contains($error403, 'permission'), '403 page must clearly explain forbidden access');
apacheErrorCheck(str_contains($error404, '404') && str_contains($error404, 'find that page'), '404 page must clearly explain missing pages');
apacheErrorCheck(str_contains($error403, 'href="/home.html"') && str_contains($error404, 'href="/home.html"'), 'Both error pages must provide a working home-page route');
apacheErrorCheck(str_contains($error403, 'noindex, nofollow') && str_contains($error404, 'noindex, nofollow'), 'Error pages must not be indexed');

echo "Apache custom error-page regression checks passed.\n";
