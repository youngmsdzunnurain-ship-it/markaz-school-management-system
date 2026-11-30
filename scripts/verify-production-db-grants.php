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

    $databaseName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $databasePattern = preg_quote($databaseName, '/');
    $grantedDml = [];
    foreach ($grants as $grantLine) {
        $line = trim((string) $grantLine);
        if (preg_match('/^GRANT\\s+USAGE\\s+ON\\s+\\*\\.\\*\\s+TO\\s+/i', $line)) {
            continue;
        }
        if (stripos($line, 'WITH GRANT OPTION') === false
            && preg_match(
                '/^GRANT\\s+((?:SELECT|INSERT|UPDATE|DELETE)(?:\\s*,\\s*(?:SELECT|INSERT|UPDATE|DELETE))*)\\s+ON\\s+`?' . $databasePattern . '`?\\.\\*\\s+TO\\s+/i',
                $line,
                $matches
            )) {
            foreach (explode(',', $matches[1]) as $privilege) {
                $grantedDml[] = strtoupper(trim($privilege));
            }
            continue;
        }
        $elevated[] = 'non-DML, global, role or non-database-scoped grant';
    }

    $missingDml = array_diff(['SELECT', 'INSERT', 'UPDATE', 'DELETE'], array_unique($grantedDml));
    if ($missingDml) {
        $elevated[] = 'missing required database-scoped DML: ' . implode(', ', $missingDml);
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
