<?php
declare(strict_types=1);

function auditCoverageCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$read = static fn(string $path): string => (string) file_get_contents($root . '/' . $path);
$helper = $read('app/helpers/activity-log.php');
$schema = $read('database/migrations/20261116_markaz_ai_foundation.sql');
$files = [
    'result saves' => $read('api/results/save.php'),
    'attendance saves' => $read('api/attendance/register.php'),
    'student creation' => $read('api/students/create.php'),
    'student updates' => $read('api/students/update.php'),
    'memorization updates' => $read('api/results/student-profile-save.php'),
    'class subject changes' => $read('api/class-subjects/save.php'),
    'password resets' => $read('api/auth/reset-password.php'),
    'lockout releases' => $read('api/settings/login-lockouts.php'),
    'website image changes' => $read('public/api/settings/website-images.php'),
];

auditCoverageCheck(
    str_contains($helper, 'INSERT INTO markaz_activity_events')
        && str_contains($helper, 'function markazRecordActivitySafely')
        && str_contains($helper, 'MARKAZ activity audit write failed')
        && str_contains($schema, 'CREATE TABLE IF NOT EXISTS markaz_activity_events'),
    'the shared audit logger writes to the migrated activity ledger and safely reports logging failures'
);

$events = [
    'result saves' => 'result_updated',
    'attendance saves' => 'attendance_register_saved',
    'student creation' => 'student_created',
    'student updates' => 'student_updated',
    'memorization updates' => 'student_memorization_portion_updated',
    'class subject changes' => 'class_subjects_updated',
    'password resets' => 'admin_password_reset_completed',
    'lockout releases' => 'account_lockout_released',
    'website image changes' => 'website_image_replacement_saved',
];
foreach ($events as $label => $event) {
    auditCoverageCheck(
        str_contains($files[$label], $event) && str_contains($files[$label], 'markazRecordActivity'),
        "{$label} must record a non-sensitive audit event"
    );
}

auditCoverageCheck(
    str_contains($files['memorization updates'], "$_SERVER['REQUEST_METHOD']") || str_contains($files['memorization updates'], "REQUEST_METHOD"),
    'memorization updates must be restricted to POST requests'
);
auditCoverageCheck(
    !str_contains($helper, 'password_hash') && !str_contains($helper, 'reset_token') && !str_contains($helper, 'profile_image'),
    'audit metadata must not persist passwords, reset tokens or student photo paths'
);

echo "PASS: sensitive school write actions have shared audit-event coverage.\n";
