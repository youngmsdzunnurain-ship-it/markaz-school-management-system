<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/middleware/session.php';
startOnlineClassStudentSession();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
 http_response_code(405); header('Allow: POST'); header('Content-Type: application/json; charset=utf-8');
 echo json_encode(['success'=>false,'message'=>'Method not allowed.']); exit;
}
unset($_SESSION['online_student_id'], $_SESSION['online_student_name']);
session_regenerate_id(true);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success'=>true]);
