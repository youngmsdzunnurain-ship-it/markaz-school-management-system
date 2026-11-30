<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/config/app.php';

try {
    $pdo = db();
    $currentUser = (string) $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    $grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN);
    $grantText = implode("\n", array_map('strval', $grants));

    $forbidden = [
        'ALL PRIVILEGES',
        'CREATE',
        'ALTER',
        'DROP',
        'INDEX',
        'REFERENCES',
        'TRIGGER',
        'EVENT',
        'FILE',
        'PROCESS',
        'SUPER',
        'GRANT OPTION',
        'CREATE USER',
        'RELOAD',
        'SHUTDOWN',
        'LOCK TABLES',
        'CREATE ROUTINE',
        'ALTER ROUTINE',
        'EXECUTE',
        'CREATE TEMPORARY TABLES',
        'SHOW DATABASES',
        'REPLICATION SLAVE',
        'REPLICATION CLIENT',
    ];

    $elevated = [];
    foreach ($forbidden as $privilege) {
        if (preg_match('/(?:^|[,\\s])' . preg_quote($privilege, '/') . '(?:[,\\s]|$)/i', $grantText)) {
            $elevated[] = $privilege;
        }
    }

    if (preg_match('/\\broot\\b/i', $currentUser)) {
        $elevated[] = 'root account';
    }
    foreach ($grants as $grantLine) {
        if (stripos((string) $grantLine, 'GRANT ') === 0
            && stripos((string) $grantLine, ' ON ') === false) {
            $elevated[] = 'database role grant';
            break;
        }
    }

    if ($elevated) {
        fwrite(STDERR, "FAIL: {$currentUser} has elevated privileges: " . implode(', ', array_unique($elevated)) . "\n");
        exit(1);
    }

    echo "PASS: {$currentUser} has no detected schema, server-admin or privilege-grant permissions.\n";
    echo "Review the SHOW GRANTS output manually to confirm the account has only required database-level DML permissions.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Unable to verify production database grants: {$error->getMessage()}\n");
    exit(2);
}
