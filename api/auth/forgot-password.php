<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/app.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

function forgotResponse(): void
{
    echo json_encode([
        'success' => true,
        'message' => 'If an administrator account matches that email address, a password reset link will be sent shortly.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$email = strtolower(trim((string) ($input['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Enter a valid email address.']);
    exit;
}

try {
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_password_resets (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        admin_id BIGINT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_admin_password_reset_token (token_hash),
        KEY idx_admin_password_reset_admin (admin_id, created_at),
        KEY idx_admin_password_reset_expiry (expires_at),
        CONSTRAINT fk_admin_password_reset_admin FOREIGN KEY (admin_id)
            REFERENCES admins(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $stmt = $pdo->prepare("SELECT id, name, email FROM admins WHERE email = ? AND role = 'admin' AND is_active = 1 AND is_frozen = 0 LIMIT 1");
    $stmt->execute([$email]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$admin) {
        forgotResponse();
    }

    $rate = $pdo->prepare("SELECT COUNT(*) FROM admin_password_resets WHERE admin_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $rate->execute([(int) $admin['id']]);
    if ((int) $rate->fetchColumn() >= 5) {
        forgotResponse();
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $insert = $pdo->prepare("INSERT INTO admin_password_resets (admin_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))");
    $insert->execute([(int) $admin['id'], $tokenHash]);

    // Password-reset links must use an explicitly trusted deployment URL.
    // Never derive this security-sensitive destination from the request Host
    // header: an attacker could poison the link sent to a legitimate account.
    $configuredBaseUrl = trim((string) ($_ENV['APP_URL'] ?? getenv('APP_URL') ?: ''));
    if ($configuredBaseUrl === '') {
        throw new RuntimeException('APP_URL must be configured for password reset email.');
    }

    $baseUrl = rtrim($configuredBaseUrl, '/');
    $baseParts = parse_url($baseUrl);
    if (
        !is_array($baseParts)
        || !isset($baseParts['scheme'], $baseParts['host'])
        || !in_array(strtolower((string) $baseParts['scheme']), ['http', 'https'], true)
        || isset($baseParts['user'])
        || isset($baseParts['pass'])
        || isset($baseParts['query'])
        || isset($baseParts['fragment'])
    ) {
        throw new RuntimeException('APP_URL must be a valid absolute HTTP(S) URL without credentials, query or fragment.');
    }

    if (defined('APP_ENV') && APP_ENV === 'production'
        && strtolower((string) $baseParts['scheme']) !== 'https') {
        throw new RuntimeException('APP_URL must use HTTPS in production.');
    }

    $resetUrl = $baseUrl . '/reset-password.html#token=' . rawurlencode($token);
    require_once __DIR__ . '/../../app/services/password-reset-mailer.php';
    try {
        sendMarkazPasswordResetEmail(
            (string) $admin['email'],
            (string) $admin['name'],
            $resetUrl
        );
    } catch (Throwable $mailError) {
        $pdo->prepare("DELETE FROM admin_password_resets WHERE token_hash = ?")->execute([$tokenHash]);
        throw $mailError;
    }

    forgotResponse();
} catch (Throwable $error) {
    error_log('Admin password reset request failed: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Password reset email is temporarily unavailable. Please contact MARKAZ support.']);
}
