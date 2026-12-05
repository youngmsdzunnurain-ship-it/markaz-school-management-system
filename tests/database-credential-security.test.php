<?php
declare(strict_types=1);

function databaseSecurityCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$appConfig = file_get_contents(__DIR__ . '/../app/config/app.php');
$dbConfig = file_get_contents(__DIR__ . '/../app/config/database.php');
$envExample = file_get_contents(__DIR__ . '/../.env.example');

databaseSecurityCheck(
    str_contains($appConfig, "PHP_SAPI === 'cli-server' ? 'development' : 'production'"),
    'The built-in local PHP server defaults to development while non-local SAPIs fail closed to production'
);
databaseSecurityCheck(
    str_contains($dbConfig, "defined('APP_ENV') && APP_ENV === 'development'")
        && str_contains($dbConfig, "$" . "isDevelopment ? 'root' : ''"),
    'The root database account is only a development fallback'
);
databaseSecurityCheck(
    str_contains($dbConfig, "strtolower($" . "username) === 'root'")
        && str_contains($dbConfig, "DB_PASSWORD")
        && str_contains($dbConfig, 'RuntimeException'),
    'Production database connections reject root and missing credentials'
);
databaseSecurityCheck(
    str_contains($envExample, 'APP_ENV=production')
        && str_contains($envExample, 'DB_USER=')
        && str_contains($envExample, 'DB_PASSWORD='),
    'The environment template documents explicit production database credentials'
);

echo "Database credential security tests passed.\n";
