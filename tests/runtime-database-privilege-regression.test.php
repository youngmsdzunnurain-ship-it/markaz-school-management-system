<?php
declare(strict_types=1);

function runtimePrivilegeCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$runtimeFiles = [
    'api/auth/login.php',
    'api/auth/reset-password.php',
    'api/auth/forgot-password.php',
    'app/helpers/login-lockout.php',
    'api/settings/login-lockouts.php',
    'api/settings/account-devices.php',
    'app/helpers/device-activity-schema.php',
    'public/api/settings/social-links.php',
    'public/api/settings/result-footer.php',
    'public/api/settings/support-contact.php',
    'public/api/settings/website-images.php',
    'api/results/save.php',
    'api/results/batch-save.php',
    'api/results/student-profile-save.php',
    'api/attendance/register.php',
    'api/class-subjects/save.php',
    'api/students/create.php',
    'api/students/update.php',
    'api/settings/accounts.php',
];
foreach ($runtimeFiles as $path) {
    $source = (string) file_get_contents($root . '/' . $path);
    runtimePrivilegeCheck(
        !preg_match('/\\b(?:CREATE|ALTER|DROP)\\s+(?:TABLE|INDEX|DATABASE)\\b/i', $source),
        "{$path} must not require schema-changing privileges during a web request"
    );
}

$migration = (string) file_get_contents($root . '/database/migrations/20261130_security_runtime_tables.sql');
foreach (['login_lockouts', 'admin_password_resets', 'markaz_app_settings'] as $table) {
    runtimePrivilegeCheck(
        str_contains($migration, 'CREATE TABLE IF NOT EXISTS ' . $table),
        "the explicit migration must provision {$table}"
    );
}

$verifier = (string) file_get_contents($root . '/scripts/verify-production-db-grants.php');
runtimePrivilegeCheck(
    str_contains($verifier, 'SHOW GRANTS FOR CURRENT_USER')
        && str_contains($verifier, 'ALL PRIVILEGES')
        && str_contains($verifier, 'GRANT OPTION')
        && str_contains($verifier, 'PHP_SAPI'),
    'a CLI verifier must check the connected production account and reject elevated privileges'
);

$grants = (string) file_get_contents($root . '/database/production-runtime-grants.sql.example');
$grantSql = preg_replace('/^\\s*--.*$/m', '', $grants) ?? $grants;
runtimePrivilegeCheck(
    str_contains($grantSql, 'GRANT SELECT, INSERT, UPDATE, DELETE')
        && !preg_match('/\\b(?:CREATE|ALTER|DROP|GRANT OPTION|SUPER|FILE)\\b/i', $grantSql),
    'the runtime grant template must exclude schema, server-administration and privilege-escalation grants'
);

echo "PASS: runtime PHP endpoints no longer create schema objects; production grants are DML-only.\n";
