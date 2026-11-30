<?php
declare(strict_types=1);

function apiOwnershipCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$read = static fn(string $path): string => (string) file_get_contents($root . '/' . $path);
$resultSave = $read('api/results/save.php');
$profileSave = $read('api/results/student-profile-save.php');
$studentScope = $read('app/helpers/student-portal-access.php');
$attendanceCommon = $read('api/attendance/_common.php');
$attendanceRegister = $read('api/attendance/register.php');
$attendanceTeachers = $read('api/attendance/teachers.php');
$studentList = $read('api/students/list.php');
$studentUpdate = $read('api/students/update.php');
$photoApi = $read('api/students/photo.php');
$photoLookup = $read('api/students/photos.php');
$batchResultSave = $read('api/results/batch-save.php');
$onlineStudentResults = $read('api/online-class/student-results.php');
$onlineArchives = $read('api/online-class/archives.php');

apiOwnershipCheck(
    str_contains($resultSave, 'requireResultStaff()')
        && str_contains($resultSave, 'requireTeacherAssignment(')
        && str_contains($resultSave, 'Student does not belong to this active class.')
        && str_contains($resultSave, 'Subject is not assigned to this class.'),
    'result writes must verify staff access, teacher assignment, active student membership and class-subject ownership'
);
apiOwnershipCheck(
    str_contains($profileSave, 'Student does not belong to the assigned class.')
        && str_contains($profileSave, 'subject_id IS NULL AND is_active = 1')
        && str_contains($profileSave, 'Full Class Access'),
    'teacher memorization edits must be restricted to students in the teacher’s full-class assignment'
);
apiOwnershipCheck(
    str_contains($studentScope, 'student_id')
        && str_contains($studentScope, 'class_id')
        && str_contains($studentScope, 'expires_at')
        && str_contains($studentScope, '$scope[\'class_type\']'),
    'Student Portal access must be time-limited and bound to one student and conventional class'
);
apiOwnershipCheck(
    str_contains($attendanceCommon, 'attendanceRequireClassAccess')
        && str_contains($attendanceCommon, 'teacher_assignments')
        && str_contains($attendanceCommon, 'account_id = ?')
        && str_contains($attendanceCommon, 'class_id = ?')
        && str_contains($attendanceCommon, 'attendanceRequireSafePost'),
    'daily attendance must enforce staff permission, teacher class ownership and same-origin writes'
);
apiOwnershipCheck(
    str_contains($attendanceRegister, '$rosterIds !== $submittedIds')
        && str_contains($attendanceRegister, 'attendanceRequireClassAccess($pdo, $classType'),
    'attendance writes must reject foreign, duplicate or stale roster student IDs'
);
apiOwnershipCheck(
    str_contains($studentList, 'teacher_assignments')
        && str_contains($studentList, 'ta.account_id = ?')
        && str_contains($studentUpdate, "requireAdminOrManagementPermission('students')"),
    'student roster reads and edits must be restricted to the permitted role and assigned teacher classes'
);
apiOwnershipCheck(
    str_contains($photoApi, 'studentPortalResultScope')
        && str_contains($photoApi, 'requireResultStaff')
        && str_contains($photoApi, 'teacher_assignments')
        && str_contains($photoApi, 'markazResolvePrivateStudentPhoto')
        && str_contains($photoLookup, "requireAdminOrManagementPermission('students')"),
    'private photo delivery and batch lookup must enforce the relevant owner or staff scope'
);
apiOwnershipCheck(
    str_contains($batchResultSave, 'requireTeacherAssignment(')
        && str_contains($batchResultSave, 'students WHERE id = ?')
        && str_contains($batchResultSave, 'is_active = 1'),
    'batch result writes must verify each active student belongs to the selected class and teacher assignment'
);
apiOwnershipCheck(
    str_contains($onlineStudentResults, 'onlineClassStudentSession()')
        && str_contains($onlineStudentResults, '$studentId')
        && str_contains($onlineStudentResults, 'WHERE s.id=? AND s.is_active=1')
        && str_contains($onlineStudentResults, '$row[\'student_id\']??0)===$studentId'),
    'Online Learning result reads must derive the student owner from the isolated authenticated student session'
);
apiOwnershipCheck(
    str_contains($onlineArchives, 'requireSeniorAdmin()')
        && str_contains($onlineArchives, 'confirm_clear')
        && str_contains($onlineArchives, 'DELETE a FROM online_class_attendance')
        && str_contains($onlineArchives, 'DELETE r FROM online_class_results'),
    'Online Learning archive restore and clear operations must remain Senior Admin-only with explicit confirmation'
);
apiOwnershipCheck(
    str_contains($attendanceTeachers, 'attendanceRequireTeacherAttendanceAccess()')
        && str_contains($attendanceTeachers, 'attendanceRequireSafePost()')
        && str_contains($attendanceCommon, "requireManagementPermission('attendance')")
        && str_contains($attendanceCommon, 'Teacher attendance is available only to Admin and Management'),
    'teacher attendance writes must be limited to fully authorised Admin/Management accounts and same-origin requests'
);

echo "PASS: focused API role, ownership, class and subject authorization regressions.\n";
