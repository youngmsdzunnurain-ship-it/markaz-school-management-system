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
if ($id < 1) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid student ID.']);
    exit;
}

try {
    $archived = markazArchiveRecord(db(), 'students', $id, (int) ($_SESSION['admin_id'] ?? 0));
    if (!$archived) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Student not found.']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'message' => 'Student removed from active management. Historical results, attendance and finance records are preserved.'
    ]);
} catch (Throwable $error) {
    error_log('Student archive failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete this student.']);
}
