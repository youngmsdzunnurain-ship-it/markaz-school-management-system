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
$schema = $read('database/migrations/20261130_security_audit_events.sql');
$files = [
    'result saves' => $read('api/results/save.php'),
    'batch result saves' => $read('api/results/batch-save.php'),
    'staff account changes' => $read('api/settings/accounts.php'),
    'device controls' => $read('api/settings/account-devices.php'),
    'attendance saves' => $read('api/attendance/register.php'),
    'student creation' => $read('api/students/create.php'),
    'student updates' => $read('api/students/update.php'),
    'memorization updates' => $read('api/results/student-profile-save.php'),
    'class subject changes' => $read('api/class-subjects/save.php'),
    'password resets' => $read('api/auth/reset-password.php'),
    'lockout releases' => $read('api/settings/login-lockouts.php'),
    'website image changes' => $read('public/api/settings/website-images.php'),
    'attendance resets' => $read('api/settings/clear-attendance-data.php'),
    'academic data resets' => $read('api/settings/clear-academic-entry-data.php'),
    'admin profile changes' => $read('api/settings/admin-profile.php'),
    'Online Learning archives' => $read('api/online-class/archives.php'),
];

auditCoverageCheck(
    str_contains($helper, 'INSERT INTO markaz_activity_events')
        && str_contains($helper, 'function markazRecordActivitySafely')
        && str_contains($helper, 'MARKAZ activity audit write failed')
        && str_contains($schema, 'CREATE TABLE IF NOT EXISTS markaz_activity_events'),
    'the standalone security migration provisions the shared activity ledger and the logger safely reports failures'
);

$events = [
    'result saves' => 'result_updated',
    'batch result saves' => 'result_updated',
    'staff account changes' => 'staff_account_updated',
    'device controls' => 'account_device_blocked',
    'attendance saves' => 'attendance_register_saved',
    'student creation' => 'student_created',
    'student updates' => 'student_updated',
    'memorization updates' => 'student_memorization_portion_updated',
    'class subject changes' => 'class_subjects_updated',
    'password resets' => 'admin_password_reset_completed',
    'lockout releases' => 'account_lockout_released',
    'website image changes' => 'website_image_replacement_saved',
    'attendance resets' => 'school_daily_attendance_cleared',
    'academic data resets' => 'school_academic_entry_data_cleared',
    'admin profile changes' => 'admin_profile_updated',
    'Online Learning archives' => 'online_class_archive_created',
];
foreach ($events as $label => $event) {
    auditCoverageCheck(
        str_contains($files[$label], $event) && str_contains($files[$label], 'markazRecordActivity'),
        "{$label} must record a non-sensitive audit event"
    );
}

auditCoverageCheck(
    str_contains($files['memorization updates'], 'REQUEST_METHOD'),
    'memorization updates must be restricted to POST requests'
);
auditCoverageCheck(
    !str_contains($helper, 'password_hash') && !str_contains($helper, 'reset_token') && !str_contains($helper, 'profile_image'),
    'audit metadata must not persist passwords, reset tokens or student photo paths'
);

echo "PASS: sensitive school write actions have shared audit-event coverage.\n";
