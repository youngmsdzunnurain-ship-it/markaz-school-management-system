<?php
declare(strict_types=1);

$publicRules = file_get_contents(__DIR__ . '/../public/.htaccess');
$imagesRules = file_get_contents(__DIR__ . '/../public/images/.htaccess');

function headersCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

headersCheck(str_contains($publicRules, 'X-Content-Type-Options "nosniff"'), 'Public responses must prevent MIME sniffing');
headersCheck(str_contains($publicRules, 'X-Frame-Options "SAMEORIGIN"'), 'Public pages must be protected against cross-origin framing');
headersCheck(str_contains($publicRules, 'Referrer-Policy "strict-origin-when-cross-origin"'), 'Public pages must limit cross-origin referrer disclosure');
headersCheck(str_contains($publicRules, 'Strict-Transport-Security') && str_contains($publicRules, 'env=HTTPS'), 'HSTS must be emitted only for HTTPS requests');
headersCheck(str_contains($publicRules, 'Options -Indexes'), 'Directory listings must be disabled');
headersCheck(str_contains($publicRules, 'Require all denied') && str_contains($publicRules, '\\.sql$') && str_contains($publicRules, '\\.env'), 'Sensitive exports and environment files must be denied');
headersCheck(str_contains($imagesRules, 'Require all denied') && str_contains($imagesRules, 'php[0-9]?'), 'Uploaded image directories must deny executable script files');

echo "Public security-header and access-rule tests passed.\n";
