<?php
declare(strict_types=1);

function websiteImageCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$api = file_get_contents(__DIR__ . '/../public/api/settings/website-images.php');
$overrides = file_get_contents(__DIR__ . '/../public/js/website-image-overrides.js');
$storage = file_get_contents(__DIR__ . '/../app/helpers/website-image-storage.php');

websiteImageCheck(
    str_contains($api, 'realpath($candidate)') &&
    str_contains($api, '!is_file($resolved)') &&
    str_contains($api, '!is_readable($resolved)'),
    'website image replacements must be checked for real readable files before being sent to public pages'
);
$getStart = strpos($api, "if (\$method === 'GET') {");
$getEnd = $getStart === false ? false : strpos($api, 'requireSeniorAdmin();', $getStart);
$getBlock = ($getStart === false || $getEnd === false) ? '' : substr($api, $getStart, $getEnd - $getStart);
websiteImageCheck(
    str_contains($api, '$replacement = null;') &&
    str_contains($api, '!is_readable($resolved)') &&
    $getBlock !== '' &&
    !str_contains($getBlock, 'writeWebsiteImageManifest('),
    'missing or unreadable replacements are ignored and the read-only catalogue restores the original image without writing on GET'
);
websiteImageCheck(
    str_contains($storage, '@chmod($resolved, 0755)') &&
    str_contains($storage, '@chmod($destination, 0644)'),
    'managed website uploads must have web-readable directory and file permissions'
);
websiteImageCheck(
    str_contains($overrides, 'fetch(endpoint.href') &&
    str_contains($overrides, 'applyOverrides(data.images)'),
    'public pages must continue loading the shared website image catalogue'
);

echo "Public website image fallback regression tests passed.\n";
