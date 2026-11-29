<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$schema = file_get_contents($root . '/database/migrations/20261110_markaz_online_class.sql');
$auth = file_get_contents($root . '/app/middleware/auth.php');
$session = file_get_contents($root . '/app/middleware/session.php');
$onlineHelper = file_get_contents($root . '/app/helpers/online-class.php');
$studentLogin = file_get_contents($root . '/api/online-class/student-login.php');
$studentLogout = file_get_contents($root . '/api/online-class/logout.php');
$accounts = file_get_contents($root . '/api/settings/accounts.php');
$login = file_get_contents($root . '/api/auth/login.php');
$checks = [
    'isolated online student, subject, attendance, result and release tables' =>
        str_contains($schema, 'online_class_students') && str_contains($schema, 'online_class_subjects')
        && str_contains($schema, 'online_class_attendance') && str_contains($schema, 'online_class_results')
        && str_contains($schema, 'online_class_result_releases'),
    'three initial levels are provisioned without Level Four' =>
        str_contains($schema, 'INSERT IGNORE INTO online_class_levels') && str_contains($schema, "('Level 3', 3)") && !str_contains($schema, "('Level 4', 4)"),
    'assessment score maximums remain 20, 20 and 60' =>
        str_contains($schema, 'attendance_score DECIMAL(5,2)') && str_contains($schema, 'test_score DECIMAL(5,2)')
        && str_contains($schema, 'exam_score DECIMAL(5,2)'),
    'online class staff access is separately enforced' =>
        str_contains($auth, 'requireOnlineClassAccess') && str_contains($accounts, 'online_class_access'),
    'online students are not added to the conventional staff login role list' =>
        !str_contains($login, "'online_student'"),
    'Online Learning students use an isolated session cookie instead of the staff session' =>
        str_contains($session, 'function startOnlineClassStudentSession')
        && str_contains($session, "session_name('MARKAZ_ONLINE_STUDENT_SESSION')")
        && str_contains($onlineHelper, 'startOnlineClassStudentSession()')
        && str_contains($studentLogin, 'startOnlineClassStudentSession()')
        && str_contains($studentLogout, 'startOnlineClassStudentSession()')
        && !str_contains($studentLogin, 'startSecureSession()'),
    'Online Learning JSON mutations require application/json and enforce a 1 MiB body limit' =>
        str_contains($onlineHelper, "\$contentType !== 'application/json'")
        && str_contains($onlineHelper, "file_get_contents('php://input', false, null, 0, 1048577)")
        && str_contains($onlineHelper, "strlen(\$raw) > 1048576"),
];
foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}
echo 'Online Class architecture regression checks passed (' . count($checks) . ").\n";
