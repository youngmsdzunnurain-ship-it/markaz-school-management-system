<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/login-lockout.php';
require_once __DIR__ . '/../../app/helpers/activity-log.php';

header('Content-Type: application/json; charset=utf-8');
requireSeniorAdmin();

$pdo = db();

try {
    markazEnsureLoginLockoutSchema($pdo);
} catch (Throwable $error) {
    error_log('Login lockout schema check failed: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Apply the required security database migration before managing account locks.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query(
        "SELECT id, role, identifier, failed_attempts, locked_until,
                GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), locked_until)) AS remaining_seconds
         FROM login_lockouts
         WHERE locked_until IS NOT NULL AND locked_until > NOW()
         ORDER BY locked_until ASC"
    );

    echo json_encode(['success' => true, 'accounts' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);

if (!$id || ($input['action'] ?? '') !== 'unlock') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid unlock request.']);
    exit;
}

$target = $pdo->prepare('SELECT role FROM login_lockouts WHERE id = ? AND locked_until IS NOT NULL LIMIT 1');
$target->execute([$id]);
$targetRole = $target->fetchColumn();
$stmt = $pdo->prepare('DELETE FROM login_lockouts WHERE id = ? AND locked_until IS NOT NULL');
$stmt->execute([$id]);
if ($stmt->rowCount() > 0) {
    markazRecordActivitySafely(
        $pdo,
        (int) ($_SESSION['admin_id'] ?? 0),
        currentAdminRole(),
        'account_lockout_released',
        'login_lockout',
        (int) $id,
        ['target_role' => (string) $targetRole]
    );
}

echo json_encode([
    'success' => true,
    'message' => $stmt->rowCount() ? 'Account unlocked successfully.' : 'No active lockout found for that account.'
]);
