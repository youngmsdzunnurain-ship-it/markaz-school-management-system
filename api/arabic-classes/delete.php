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
    echo json_encode(['success' => false, 'message' => 'Invalid Arabic class ID.']);
    exit;
}

try {
    $archived = markazArchiveRecord(db(), 'arabic_classes', $id, (int) ($_SESSION['admin_id'] ?? 0));
    if (!$archived) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Arabic class not found.']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'message' => 'Arabic class removed from active management. Linked student and academic history is preserved.'
    ]);
} catch (Throwable $error) {
    error_log('Arabic class archive failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete this Arabic class.']);
}
