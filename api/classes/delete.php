<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/record-archive.php';

header('Content-Type: application/json; charset=utf-8');
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST request required.']);
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$type = (string) ($_POST['class_type'] ?? 'conventional');
$table = match ($type) {
    'conventional' => 'classes',
    'arabic' => 'arabic_classes',
    default => null,
};

if ($id < 1 || $table === null) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'A valid class and class type are required.']);
    exit;
}

try {
    $archived = markazArchiveRecord(db(), $table, $id, (int) ($_SESSION['admin_id'] ?? 0));
    if (!$archived) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Class not found.']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'message' => 'Class removed from active management. Linked students and historical academic records are preserved.'
    ]);
} catch (Throwable $error) {
    error_log('Class archive failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete this class.']);
}
