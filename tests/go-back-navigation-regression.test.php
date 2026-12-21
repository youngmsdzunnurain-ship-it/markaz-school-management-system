<?php
declare(strict_types=1);

function goBackCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$script = file_get_contents(__DIR__ . '/../public/js/go-back.js');
goBackCheck(is_string($script), 'shared go-back script exists');
goBackCheck(
    str_contains($script, 'window.location.assign(url.href)')
        && !str_contains($script, 'window.history.back()'),
    'Go Back must navigate to its explicit destination instead of browser history'
);
goBackCheck(
    str_contains($script, 'const fallback = "/dashboard.html"')
        && str_contains($script, 'link.href = fallback'),
    'student, class and subject workspace back links must target the dashboard'
);
goBackCheck(
    str_contains($script, 'url.origin !== window.location.origin'),
    'shared navigation must reject external destinations'
);

echo "Direct dashboard back-navigation regression tests passed.\n";
