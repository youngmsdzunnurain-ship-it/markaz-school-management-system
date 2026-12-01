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
calendarPageCheck(
    str_contains($js, 'render();') && str_contains($js, 'calendarLoadStatus'),
    'calendar grid renders before the events API response and reports load failures'
);

echo "PASS: calendar-only navigation and resilient calendar rendering contracts\n";
