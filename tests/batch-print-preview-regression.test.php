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
batchPrintCheck(is_string($printJs), 'batch print script exists');
batchPrintCheck(is_string($printHtml), 'print results page exists');
batchPrintCheck(
    str_contains($printHtml, 'print-results.js?v=20261221-batch-preview1'),
    'print results page must request the current batch-preview script instead of a stale cached version'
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

echo "Batch print preview regression tests passed.\n";
