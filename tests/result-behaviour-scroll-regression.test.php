<?php
declare(strict_types=1);

function behaviourScrollCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$resultCss = file_get_contents(__DIR__ . '/../public/css/student-result.css');
$desktopFitCss = file_get_contents(__DIR__ . '/../public/css/desktop-fit.css');
$resultHtml = file_get_contents(__DIR__ . '/../public/student-result.html');
$printHtml = file_get_contents(__DIR__ . '/../public/student-result-print.html');
behaviourScrollCheck(is_string($resultCss) && is_string($desktopFitCss) && is_string($resultHtml) && is_string($printHtml), 'result stylesheets and pages exist');
behaviourScrollCheck(
    str_contains($resultCss, 'body:not(.student-portal-result-view) .report-card .behavioural-management-panel .behaviour-grid')
        && str_contains($resultCss, 'grid-template-columns: repeat(3, 220px) !important;')
        && str_contains($resultCss, 'overflow-x: auto !important;'),
    'staff result entry and print reports must retain a three-column horizontally scrollable behaviour grid'
);
behaviourScrollCheck(
    !str_contains($desktopFitCss, '@container (max-width: 560px)')
        && !str_contains($desktopFitCss, '.behavioural-management-panel .behaviour-grid { grid-template-columns: 1fr !important; }'),
    'desktop-fit must not override the staff behaviour grid with a single-column container query'
);

echo "Result behaviour scroll regression tests passed.\n";
