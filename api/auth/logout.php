<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/middleware/session.php';

header('Content-Type: application/json; charset=utf-8');

startSecureSession();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$role = strtolower((string) ($_SESSION['admin_role'] ?? ''));

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'] ?? '',
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();

echo json_encode([
    'role' => $role,
    'success' => true,
    'message' => 'Logged out successfully.'
]);
