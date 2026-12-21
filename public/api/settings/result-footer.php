<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../../../app/config/app.php';
require_once __DIR__ . '/../../../app/middleware/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$keys = [
    'class_teacher_signature' => 'result_footer_class_teacher_signature',
    'director_signature' => 'result_footer_director_signature',
    'class_teacher_image' => 'result_footer_class_teacher_image',
    'director_image' => 'result_footer_director_image',
    'result_date' => 'result_footer_signature_date'
];

function resultFooterJsonError(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function resultFooterStoreSignature(?string $dataUrl, string $role): ?string
{
    if ($dataUrl === null || $dataUrl === '') {
        return null;
    }

    if (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
        resultFooterJsonError(422, 'Signature must be a transparent PNG image.');
    }

    $binary = base64_decode($matches[1], true);
    if ($binary === false || strlen($binary) > 1572864) {
        resultFooterJsonError(422, 'Signature image is invalid or exceeds 1.5MB.');
    }

    $image = @getimagesizefromstring($binary);
    if (
        $image === false ||
        ($image['mime'] ?? '') !== 'image/png' ||
        (int) $image[0] < 2 ||
        (int) $image[1] < 2 ||
        (int) $image[0] > 1800 ||
        (int) $image[1] > 700
    ) {
        resultFooterJsonError(422, 'Signature image dimensions or format are not supported.');
    }

    $directory = dirname(__DIR__, 2) . '/uploads/signatures';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create signature storage directory.');
    }

    $filename = $role . '-' . bin2hex(random_bytes(16)) . '.png';
    $destination = $directory . '/' . $filename;

    // Avoid LOCK_EX: Android shared storage does not support PHP exclusive locks.
    $bytesWritten = file_put_contents($destination, $binary);
    if ($bytesWritten !== strlen($binary)) {
        @unlink($destination);
        throw new RuntimeException('Unable to save signature image.');
    }

    return 'uploads/signatures/' . $filename;
}

function resultFooterDeleteStoredSignature(?string $relativePath): void
{
    if (!$relativePath || !preg_match('~^uploads/signatures/(class_teacher|director)-[a-f0-9]{32}\.png$~', $relativePath)) {
        return;
    }

    $file = dirname(__DIR__, 2) . '/' . $relativePath;
    if (is_file($file)) {
        @unlink($file);
    }
}

try {
    if ($method === 'GET') {
        requireLogin();
    } elseif ($method === 'POST') {
        requireSeniorAdmin();
    } else {
        resultFooterJsonError(405, 'Method not allowed.');
    }

    $pdo = db();
    $settingKeys = array_values($keys);
    $placeholders = implode(',', array_fill(0, count($settingKeys), '?'));
    $currentStmt = $pdo->prepare(
        "SELECT setting_key, setting_value
         FROM markaz_app_settings
         WHERE setting_key IN ($placeholders)"
    );
    $currentStmt->execute($settingKeys);
    $currentRows = $currentStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    if ($method === 'GET') {
        $settings = [
            'class_teacher_signature' => (string) ($currentRows[$keys['class_teacher_signature']] ?? ''),
            'director_signature' => (string) ($currentRows[$keys['director_signature']] ?? ''),
            'class_teacher_signature_image' => (string) ($currentRows[$keys['class_teacher_image']] ?? ''),
            'director_signature_image' => (string) ($currentRows[$keys['director_image']] ?? ''),
            'result_signature_date' => (string) ($currentRows[$keys['result_date']] ?? '')
        ];
        echo json_encode(['success' => true, 'settings' => $settings], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        resultFooterJsonError(400, 'Invalid request.');
    }

    $date = array_key_exists('result_signature_date', $input)
        ? trim((string) $input['result_signature_date'])
        : (string) ($currentRows[$keys['result_date']] ?? '');

    if ($date !== '') {
        $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
            resultFooterJsonError(422, 'Please enter a valid signature date.');
        }
    }

    $oldTeacherPath = (string) ($currentRows[$keys['class_teacher_image']] ?? '');
    $oldDirectorPath = (string) ($currentRows[$keys['director_image']] ?? '');
    $newFiles = [];

    try {
        $teacherPath = array_key_exists('class_teacher_signature_image', $input)
            ? resultFooterStoreSignature((string) $input['class_teacher_signature_image'], 'class_teacher')
            : ($oldTeacherPath !== '' ? $oldTeacherPath : null);
        if ($teacherPath && $teacherPath !== $oldTeacherPath) {
            $newFiles[] = $teacherPath;
        }

        $directorPath = array_key_exists('director_signature_image', $input)
            ? resultFooterStoreSignature((string) $input['director_signature_image'], 'director')
            : ($oldDirectorPath !== '' ? $oldDirectorPath : null);
        if ($directorPath && $directorPath !== $oldDirectorPath) {
            $newFiles[] = $directorPath;
        }

        $save = $pdo->prepare(
            'INSERT INTO markaz_app_settings (setting_key, setting_value)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );

        $pdo->beginTransaction();
        $save->execute([$keys['class_teacher_image'], $teacherPath ?? '']);
        $save->execute([$keys['director_image'], $directorPath ?? '']);
        if (array_key_exists('class_teacher_signature_image', $input)) {
            $save->execute([$keys['class_teacher_signature'], '']);
        }
        if (array_key_exists('director_signature_image', $input)) {
            $save->execute([$keys['director_signature'], '']);
        }
        $save->execute([$keys['result_date'], $date]);
        $pdo->commit();

        if ($teacherPath !== ($oldTeacherPath !== '' ? $oldTeacherPath : null)) {
            resultFooterDeleteStoredSignature($oldTeacherPath);
        }
        if ($directorPath !== ($oldDirectorPath !== '' ? $oldDirectorPath : null)) {
            resultFooterDeleteStoredSignature($oldDirectorPath);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Signatures and result date saved successfully.',
            'settings' => [
                'class_teacher_signature_image' => $teacherPath ?? '',
                'director_signature_image' => $directorPath ?? '',
                'result_signature_date' => $date
            ]
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($newFiles as $newFile) {
            resultFooterDeleteStoredSignature($newFile);
        }
        throw $error;
    }
} catch (Throwable $error) {
    error_log('Result footer settings API: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to process result footer settings.'
    ]);
}
