<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/student-portal-access.php';
require_once __DIR__ . '/../../app/helpers/student-photos.php';

header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Vary: Cookie');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$studentId = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
if (!$studentId || $studentId < 1) {
    http_response_code(404);
    exit;
}

$portalScope = studentPortalResultScope();
if ($portalScope !== null) {
    if ((int) ($portalScope['student_id'] ?? 0) !== (int) $studentId) {
        http_response_code(404);
        exit;
    }
} elseif (isset($_GET['class_id']) || isset($_GET['class_type'])) {
    requireResultStaff();
} else {
    requireAdminOrManagementPermission('students');
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT id, profile_image, class_id,
            COALESCE(NULLIF(arabic_class_id, 0), arabia_class_id) AS arabic_class_id
     FROM students WHERE id = ? LIMIT 1'
);
$stmt->execute([(int) $studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$student || empty($student['profile_image'])) {
    http_response_code(404);
    exit;
}

if ($portalScope !== null) {
    if ((int) $student['class_id'] !== (int) ($portalScope['class_id'] ?? 0)) {
        http_response_code(404);
        exit;
    }
} elseif (currentAdminRole() === 'teacher') {
    $classType = (string) ($_GET['class_type'] ?? 'conventional');
    $classId = $classType === 'arabic'
        ? (int) ($student['arabic_class_id'] ?? 0)
        : (int) ($student['class_id'] ?? 0);
    if (!in_array($classType, ['conventional', 'arabic'], true) || $classId < 1) {
        http_response_code(404);
        exit;
    }
    $assignment = $pdo->prepare(
        'SELECT 1 FROM teacher_assignments
         WHERE account_id = ? AND class_type = ? AND class_id = ?
           AND is_active = 1 LIMIT 1'
    );
    $assignment->execute([(int) ($_SESSION['admin_id'] ?? 0), $classType, $classId]);
    if (!$assignment->fetchColumn()) {
        http_response_code(404);
        exit;
    }
}

$file = markazResolvePrivateStudentPhoto((string) $student['profile_image']);
if ($file === null) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . (string) filesize($file));
header('Content-Disposition: inline; filename="student-photo.jpg"');
readfile($file);
exit;
