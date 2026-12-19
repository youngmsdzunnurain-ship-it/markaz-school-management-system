<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/activity-log.php';
require_once __DIR__ . '/../../app/helpers/student-roster-import.php';

header('Content-Type: application/json; charset=utf-8');
requireAdminOrManagementPermission('students');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    $mode = (string) ($_POST['mode'] ?? 'preview');
    if (!in_array($mode, ['preview', 'import'], true)) {
        throw new InvalidArgumentException('Invalid import action.');
    }
    $upload = $_FILES['roster_csv'] ?? null;
    if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Choose the official student CSV file first.');
    }
    if ((int) ($upload['size'] ?? 0) > 1024 * 1024) {
        throw new InvalidArgumentException('The CSV file must not exceed 1 MB.');
    }
    $rows = markazParseStudentRosterCsv((string) $upload['tmp_name']);
    if (count($rows) > 500) throw new InvalidArgumentException('A maximum of 500 student rows can be imported at once.');

    $pdo = db();
    $classes = $pdo->query('SELECT id, name FROM classes WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC);
    $arabicClasses = $pdo->query('SELECT id, name FROM arabic_classes WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC);
    $classMap = [];
    foreach ($classes as $class) {
        $key = markazRosterConventionalClassKey((string) $class['name']);
        if (array_key_exists($key, $classMap)) $classMap[$key] = null;
        else $classMap[$key] = $class;
    }
    $arabicMap = [];
    foreach ($arabicClasses as $class) {
        $key = markazExistingArabicClassKey((string) $class['name']);
        if ($key === '') continue;
        if (array_key_exists($key, $arabicMap)) $arabicMap[$key] = null;
        else $arabicMap[$key] = $class;
    }

    $existing = $pdo->query(
        "SELECT s.id, s.first_name, s.middle_name, s.last_name, s.gender, s.class_id, c.name AS class_name
         FROM students s
         LEFT JOIN classes c ON c.id = s.class_id"
    )->fetchAll(PDO::FETCH_ASSOC);
    $studentsByName = [];
    foreach ($existing as $student) {
        $key = markazRosterNameKey(implode(' ', array_filter([
            $student['first_name'] ?? '',
            $student['middle_name'] ?? '',
            $student['last_name'] ?? '',
        ])));
        $studentsByName[$key][] = $student;
    }

    $plan = [];
    $issues = [];
    $previewEntries = [];
    $counts = ['new' => 0, 'matched' => 0, 'errors' => 0];
    $usedStudentIds = [];

    foreach ($rows as $row) {
        $classKey = markazRosterConventionalClassKey($row['class']);
        $class = $classMap[$classKey] ?? null;
        $arabicKey = markazRosterArabicClassKey($row['arabic_group']);
        $arabicClass = $arabicKey === '' ? null : ($arabicMap[$arabicKey] ?? null);
        $errors = [];

        if (!$class) {
            $errors[] = array_key_exists($classKey, $classMap)
                ? 'Conventional class is ambiguous.'
                : 'Conventional class not found: ' . $row['class'];
        }
        if ($arabicKey !== '' && !$arabicClass) {
            $errors[] = array_key_exists($arabicKey, $arabicMap)
                ? 'Arabic group is ambiguous.'
                : 'Arabic group not found: ' . $row['arabic_group'];
        }

        $match = $class
            ? markazRosterAutomaticMatch($row['name_key'], (int) $class['id'], $existing, $usedStudentIds)
            : null;

        if ($match) {
            $matchId = (int) $match['id'];
            $usedStudentIds[$matchId] = true;
        }

        if ($errors) {
            $counts['errors']++;
            $issues[] = [
                'line' => $row['line'],
                'name' => trim($row['first_name'] . ' ' . $row['middle_name'] . ' ' . $row['last_name']),
                'issues' => $errors,
            ];
        } elseif ($match) {
            $counts['matched']++;
        } else {
            $counts['new']++;
        }

        $fullName = trim($row['first_name'] . ' ' . $row['middle_name'] . ' ' . $row['last_name']);
        $previewEntries[] = [
            'line' => $row['line'],
            'name' => $fullName,
            'class' => $row['class'],
            'gender' => $row['gender'],
            'arabic_group' => $row['arabic_group'] === '-' ? 'Unassigned' : $row['arabic_group'],
            'action' => $match ? 'Update existing #' . (int) $match['id'] : 'Create new student',
            'match_score' => $match ? round((float) ($match['_roster_match_score'] ?? 100), 1) : null,
        ];

        $plan[] = [
            'row' => $row,
            'class' => $class,
            'arabic_class' => $arabicClass,
            'match' => $match,
            'errors' => $errors,
        ];
    }

    if ($mode === 'preview') {
        echo json_encode([
            'success' => true,
            'mode' => 'preview',
            'total' => count($rows),
            'counts' => $counts,
            'issues' => $issues,
            'entries' => $previewEntries,
            'ready' => $counts['errors'] === 0,
            'message' => $counts['errors'] > 0
                ? 'Resolve the listed class mapping issues before importing. No database records were changed.'
                : 'Preview complete. All roster entries are listed and matched automatically where a reliable existing record was found. No manual name review is required.',
        ]);
        exit;
    }

    if ($counts['errors'] > 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Import stopped. Resolve all preview issues first.', 'counts' => $counts, 'issues' => $issues]);
        exit;
    }

    $pdo->beginTransaction();
    $inserted = 0;
    $updated = 0;
    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    $role = currentAdminRole();

    foreach ($plan as $item) {
        $row = $item['row'];
        $classId = (int) $item['class']['id'];
        $arabicId = $item['arabic_class'] ? (int) $item['arabic_class']['id'] : null;
        $gender = $row['gender'] !== '' ? $row['gender'] : ($item['match']['gender'] ?? null);

        if ($item['match']) {
            $studentId = (int) $item['match']['id'];
            $stmt = $pdo->prepare(
                'UPDATE students
                 SET first_name = ?, middle_name = ?, last_name = ?, gender = ?,
                     class_id = ?, arabic_class_id = ?, arabia_class_id = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $row['first_name'],
                $row['middle_name'] !== '' ? $row['middle_name'] : null,
                $row['last_name'],
                $gender,
                $classId,
                $arabicId,
                $arabicId,
                $studentId,
            ]);
            $updated++;
            markazRecordActivitySafely($pdo, $adminId, $role, 'student_roster_reconciled', 'student', $studentId, [
                'class_id' => $classId, 'arabic_class_id' => $arabicId,
            ]);
        } else {
            do {
                $admissionNumber = 'MZ' . random_int(100000, 999999);
                $check = $pdo->prepare('SELECT 1 FROM students WHERE admission_number = ? LIMIT 1');
                $check->execute([$admissionNumber]);
            } while ($check->fetchColumn());

            $stmt = $pdo->prepare(
                'INSERT INTO students (
                    admission_number, first_name, middle_name, last_name, gender,
                    student_type, class_id, arabic_class_id, arabia_class_id,
                    is_active, created_at, updated_at
                 ) VALUES (?, ?, ?, ?, ?, "Day Student", ?, ?, ?, 1, NOW(), NOW())'
            );
            $stmt->execute([
                $admissionNumber,
                $row['first_name'],
                $row['middle_name'] !== '' ? $row['middle_name'] : null,
                $row['last_name'],
                $gender,
                $classId,
                $arabicId,
                $arabicId,
            ]);
            $studentId = (int) $pdo->lastInsertId();
            $inserted++;
            markazRecordActivitySafely($pdo, $adminId, $role, 'student_created_from_roster', 'student', $studentId, [
                'class_id' => $classId, 'arabic_class_id' => $arabicId,
            ]);
        }
    }
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'mode' => 'import',
        'total' => count($rows),
        'inserted' => $inserted,
        'updated' => $updated,
        'message' => 'Student roster imported successfully. Existing admission numbers and linked records were preserved.',
    ]);
} catch (InvalidArgumentException $error) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Student roster import failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Student roster import failed. No partial database changes were saved.']);
}
