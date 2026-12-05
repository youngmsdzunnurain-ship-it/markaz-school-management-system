<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/database.php';

loadEnv(dirname(__DIR__, 2) . '/.env');

define('APP_NAME', $_ENV['APP_NAME'] ?? 'MARKAZ Result Management System');
$configuredAppEnvironment = strtolower(trim((string) ($_ENV['APP_ENV'] ?? '')));
if ($configuredAppEnvironment === '') {
    // PHP's built-in server is intended for local development only. Other
    // SAPIs default to production so missing deployment configuration fails closed.
    $configuredAppEnvironment = PHP_SAPI === 'cli-server' ? 'development' : 'production';
}
if (!in_array($configuredAppEnvironment, ['development', 'test', 'staging', 'production'], true)) {
    throw new RuntimeException('APP_ENV must be development, test, staging or production.');
}
define('APP_ENV', $configuredAppEnvironment);

date_default_timezone_set('Africa/Lagos');

function db(): PDO
{
    static $connection = null;

    if ($connection === null) {
        $connection = getDatabaseConnection();
    }

    return $connection;
}
