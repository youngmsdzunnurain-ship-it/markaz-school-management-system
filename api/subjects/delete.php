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

$input = json_decode(file_get_contents('php://input'), true);
$id = is_array($input) ? (int) ($input['id'] ?? 0) : 0;
if ($id < 1) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid subject ID.']);
    exit;
}

try {
    $archived = markazArchiveRecord(db(), 'subjects', $id, (int) ($_SESSION['admin_id'] ?? 0));
    if (!$archived) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Subject not found.']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'message' => 'Subject removed from active management. Existing class mappings and historical results are preserved.'
    ]);
} catch (Throwable $error) {
    error_log('Subject archive failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete this subject.']);
}
