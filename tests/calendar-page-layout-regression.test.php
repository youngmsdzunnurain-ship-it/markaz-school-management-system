<?php
declare(strict_types=1);

function calendarPageCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$html = file_get_contents($root . '/public/school-calendar.html');
$js = file_get_contents($root . '/public/js/school-calendar.js');

calendarPageCheck(is_string($html), 'calendar page exists');
calendarPageCheck(
    !str_contains($html, 'href="./attendance.html"') && !str_contains($html, 'href="./staff-chat.html"'),
    'calendar sidebar contains no unrelated Attendance or Staff Chat navigation'
);
calendarPageCheck(
    str_contains($html, 'id="calendarLoadStatus"'),
    'calendar page exposes a visible event-loading status region'
);
$loadStart = strpos($js, 'async function load(){');
$requestAt = strpos($js, 'await request(api+', $loadStart === false ? 0 : $loadStart);
$renderAt = strpos($js, 'render();', $loadStart === false ? 0 : $loadStart);
calendarPageCheck(
    $loadStart !== false && $renderAt !== false && $requestAt !== false && $renderAt < $requestAt,
    'calendar dates render before the events API request completes'
);
calendarPageCheck(
    str_contains($js, 'Calendar dates are shown, but events could not be loaded.') &&
    str_contains($html, 'id="calendarLoadStatus"'),
    'calendar API failures are explained visibly instead of leaving a blank calendar'
);

calendarPageCheck(
    str_contains($js, 'const localDateKey=') &&
    !str_contains($js, 'toISOString().slice(0,10)'),
    'calendar date keys and API ranges use local dates without UTC day shifts'
);

echo "PASS: calendar-only navigation and resilient calendar rendering contracts\n";
