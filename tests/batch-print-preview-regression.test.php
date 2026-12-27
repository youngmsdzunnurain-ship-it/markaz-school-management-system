<?php
declare(strict_types=1);

function batchPrintCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$printJs = file_get_contents(__DIR__ . '/../public/js/print-results.js');
$printHtml = file_get_contents(__DIR__ . '/../public/print-results.html');
$singlePrintHtml = file_get_contents(__DIR__ . '/../public/student-result-print.html');
$printCss = file_get_contents(__DIR__ . '/../public/css/student-result-print.css');
batchPrintCheck(is_string($printJs), 'batch print script exists');
batchPrintCheck(is_string($printHtml), 'print results page exists');
batchPrintCheck(is_string($singlePrintHtml), 'individual student print page exists');
batchPrintCheck(is_string($printCss), 'shared student print stylesheet exists');
batchPrintCheck(
    str_contains($printHtml, 'print-results.js?v=20261223-watermark-vertical1'),
    'print results page must request the current batch-preview script instead of a stale cached version'
);
batchPrintCheck(
    str_contains($singlePrintHtml, 'student-result-print.css?v=20261221-batch-page-fit1')
        && str_contains($printJs, 'student-result-print.css?v=20261221-batch-page-fit1')
        && str_contains($printCss, 'justify-content: space-between !important;'),
    'individual report spacing must remain unchanged and batch printing must load the same shared print stylesheet'
);
batchPrintCheck(
    !str_contains($printJs, '<link rel="stylesheet" href="/css/app-watermark.css">')
        && str_contains($printJs, 'html,body{height:100%!important;min-height:100%!important;overflow:visible!important;background:#fff!important}')
        && str_contains($printJs, '.batch-result-page{height:100%!important;min-height:100%!important;margin:0!important;break-after:page!important;page-break-after:always!important;--k:.79')
        && str_contains($printJs, '--k:.79!important;--u:calc(1mm * var(--k));--p:calc(1pt * var(--k))!important')
        && str_contains($printJs, '.batch-result-page:has(.student-results-table tbody tr:nth-child(13)){--k:.74!important}')
        && str_contains($printJs, '.batch-result-page:not(:has(.student-results-table tbody tr:nth-child(13))) #studentReportCard .student-results-table td{padding-top:calc(1.05 * var(--u))!important;padding-bottom:calc(1.05 * var(--u))!important}')
        && !str_contains($printJs, 'calc(11in - 10mm)')
        && str_contains($printJs, '#batchResults{height:100%!important;padding:0!important}')
        && str_contains($printJs, '@media(max-height:283mm){.batch-result-page{--k:.75!important}.batch-result-page:has(.student-results-table tbody tr:nth-child(13)){--k:.71!important}}')
        && str_contains($printJs, '.batch-result-page:last-child{break-after:auto!important;page-break-after:auto!important}')
        && substr_count($printCss, '#studentReportCard::before') === 1
        && str_contains($printCss, 'background: url("../assets/images/markaz-logo.jpg") center / contain no-repeat !important;')
        && !str_contains($printJs, '.batch-result-page #studentReportCard::before{position:absolute!important;')
        && !str_contains($printJs, '.batch-result-page #studentReportCard::after'),
    'batch pages must retain the same single report-card watermark as individual printing and suppress the shared body watermark layer'
);

batchPrintCheck(
    str_contains($printJs, '.batch-result-page #studentReportCard::before{position:fixed!important;top:45%!important;left:50%!important}')
        && str_contains($printCss, 'top: 50% !important;')
        && str_contains($printCss, 'left: 50% !important;')
        && str_contains($printCss, 'width: 110% !important;'),
    'batch watermark must use the same horizontal center and size while shifting the batch watermark upward within each physical print page without changing report layout'
);

batchPrintCheck(
    str_contains($printJs, 'const uniqueStudentIds = Array.isArray(studentIds)')
        && str_contains($printJs, '.filter(id => id !== null && id !== undefined && String(id).trim() !== "")')
        && str_contains($printJs, 'for (const sid of uniqueStudentIds)')
        && str_contains($printJs, 'const matching = Array.from(new Map(')
        && str_contains($printJs, '.map(item => [studentId(item), item])'),
    'batch printing must include each distinct student ID once, even if the source student list contains duplicate records'
);

batchPrintCheck(
    strpos($printJs, 'const $ready = waitForResult(frame)') !== false
        && strpos($printJs, 'frame.src = "./student-result-print.html?"') !== false
        && strpos($printJs, 'document.body.appendChild(frame)') !== false
        && strpos($printJs, 'const $ready = waitForResult(frame)') < strpos($printJs, 'frame.src = "./student-result-print.html?"')
        && strpos($printJs, 'frame.src = "./student-result-print.html?"') < strpos($printJs, 'document.body.appendChild(frame)'),
    'the result-ready listener must be attached before iframe navigation starts'
);
batchPrintCheck(
    str_contains($printJs, 'frame.addEventListener("load", attachAndCheck)')
        && str_contains($printJs, 'observedBody !== body')
        && str_contains($printJs, 'observer.observe(body'),
    'batch print must observe the final iframe document after navigation'
);
batchPrintCheck(
    str_contains($printJs, 'batchPrintButton')
        && str_contains($printJs, 'Print / Save as PDF')
        && str_contains($printJs, 'printButton.addEventListener("click"')
        && str_contains($printJs, 'popup.print()'),
    'batch preview must expose a user-triggered print/save-as-PDF action'
);
batchPrintCheck(
    str_contains($printJs, 'result-print-blocked')
        && str_contains($printJs, 'main.student-result-page'),
    'batch output must preserve server-side eligibility and the official student result layout'
);

batchPrintCheck(
    str_contains($printJs, 'function copyLiveFormControlState(source, clone)')
        && str_contains($printJs, 'source.querySelectorAll("input, select, textarea")')
        && str_contains($printJs, 'clonedOption.selected = sourceOption.selected')
        && str_contains($printJs, 'copyLiveFormControlState(source, page)'),
    'batch preview must preserve live selected behavioural ratings and other form values when cloning each student result'
);

batchPrintCheck(
    str_contains($printJs, 'Array.from(target.querySelectorAll("img"))')
        && !str_contains($printJs, 'Array.from(target.images)'),
    'batch preview image readiness must iterate actual image elements, not an undefined images property on a main element'
);

batchPrintCheck(
    str_contains($printJs, 'class="batch-loading-screen"')
        && str_contains($printJs, 'class="batch-loading-logo"')
        && str_contains($printJs, 'animation:markazLogoLift')
        && str_contains($printJs, 'prefers-reduced-motion:reduce'),
    'batch preview must show an animated MARKAZ logo loading state and respect reduced-motion preferences'
);
batchPrintCheck(
    str_contains($printJs, 'The print dialog could not be opened:')
        && str_contains($printJs, 'toolbar.hidden = false;')
        && str_contains($printJs, 'Use your browser menu to choose Print or Save as PDF.'),
    'a rejected print dialog must restore the preview controls and show a usable fallback'
);

echo "Batch print preview regression tests passed.\n";
