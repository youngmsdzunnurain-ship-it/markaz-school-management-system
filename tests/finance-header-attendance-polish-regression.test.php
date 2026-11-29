<?php
declare(strict_types=1);

function financeHeaderAttendanceCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/finance.html');
$financeCss = file_get_contents($root . '/public/css/finance.css');
$financeJs = file_get_contents($root . '/public/js/finance.js');
$attendanceCss = file_get_contents($root . '/public/css/attendance.css');
$attendanceRtlCss = file_get_contents($root . '/public/css/theme/attendance.rtl.css');
$financeHelper = file_get_contents($root . '/app/helpers/finance.php');

$dashboardJs = file_get_contents($root . '/public/js/dashboard.js');
financeHeaderAttendanceCheck(str_contains($page, 'class="finance-title-group"') && !str_contains($page, 'class="topbar-actions finance-topbar-actions"'), 'Finance title stays separate and leaves the standard account area to the shared header');
financeHeaderAttendanceCheck(str_contains($dashboardJs, 'if (topbar && !document.querySelector(".topbar-actions"))') && str_contains($dashboardJs, 'topbar.appendChild(actions)'), 'the shared dashboard controller injects and manages the standard profile/avatar area');
financeHeaderAttendanceCheck(str_contains($financeCss, '.topbar>.topbar-actions{display:flex') && str_contains($financeCss, 'margin-left:auto'), 'Finance account profile remains aligned at the far right');
financeHeaderAttendanceCheck(str_contains($attendanceCss, 'background:#c8a43a;') && str_contains($attendanceCss, '.attendance-overview-layout .attendance-summary-card:nth-child(even)::after{background:#17643a;}'), 'attendance summary cards use one solid accent per card');
financeHeaderAttendanceCheck(!str_contains($attendanceCss, 'linear-gradient(90deg,#17643a,#4d9866,#c8a43a'), 'attendance summary accents no longer combine green and gold in one gradient line');
financeHeaderAttendanceCheck(str_contains($attendanceRtlCss, 'background:#c8a43a') && !str_contains($attendanceRtlCss, 'linear-gradient(-90deg,#17643a,#4d9866,#c8a43a'), 'RTL attendance accents use the same single-colour treatment');
financeHeaderAttendanceCheck(str_contains($financeCss, '.finance-overview-metrics .metric{border-top:4px solid #c8a43a}') && str_contains($financeCss, '.finance-overview-metrics .metric:nth-child(even){border-top-color:#17643a}'), 'Finance overview uses clean alternating solid card accents');
financeHeaderAttendanceCheck(str_contains($financeHelper, 'intdiv($lateSeconds + 59, 60)'), 'teacher lateness rounds up partial minutes under the no-grace policy');
$financeApi = file_get_contents($root . '/api/finance/index.php');
$financeJs = file_get_contents($root . '/public/js/finance.js');
financeHeaderAttendanceCheck(str_contains($financeApi, 'SELECT id,effective_from,lateness_rate_per_minute') && str_contains($financeApi, '!array_key_exists(\'lateness_rate_per_minute\',$input)'), 'staff edits preserve the existing profile rate when the request omits it');
financeHeaderAttendanceCheck(!str_contains($financeJs, "$('#staffLatenessRateWrap input').disabled=!enabled"), 'hiding the optional lateness-rate field does not remove its saved value from staff edit submissions');

echo "Finance header, attendance accent and payroll boundary regression checks passed.\n";
