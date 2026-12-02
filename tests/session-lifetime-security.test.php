<?php
declare(strict_types=1);

/* Idle and absolute session limits (api/app session middleware). */
$root = dirname(__DIR__);
$session = file_get_contents($root . '/app/middleware/session.php');
$htaccess = file_get_contents($root . '/public/.htaccess');

function sessionLifetimeCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

sessionLifetimeCheck(substr_count($session, 'markazEnforceSessionLimits();') === 3, 'staff, student and online-class sessions must all enforce the limits');
sessionLifetimeCheck(substr_count($session, 'markazConfigureSessionLifetime();') === 3, 'session garbage collection must be configured before every session start');
sessionLifetimeCheck(str_contains($session, 'SESSION_IDLE_MINUTES') && str_contains($session, 'SESSION_ABSOLUTE_HOURS'), 'limits must be configurable from .env');
sessionLifetimeCheck(str_contains($htaccess, '(php|js|css|html)\\.[^/]+$'), 'files such as page.php.backup2 must be blocked from the web');
sessionLifetimeCheck(str_contains($htaccess, "frame-ancestors 'self'") && str_contains($htaccess, "object-src 'none'"), 'safe Content-Security-Policy directives must be sent');

/* Behaviour: an expired session is wiped, a fresh one is kept. */
require_once $root . '/app/middleware/session.php';
$path = sys_get_temp_dir() . '/markaz-session-test-' . bin2hex(random_bytes(4));
mkdir($path, 0700, true);
ini_set('session.save_path', $path);
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
session_id('markazlifetimetest' . bin2hex(random_bytes(4)));
session_start();

$_SESSION = ['admin_id' => 7, '_markaz_started_at' => time() - 60, '_markaz_last_seen_at' => time() - 60];
@markazEnforceSessionLimits();
sessionLifetimeCheck(($_SESSION['admin_id'] ?? null) === 7, 'a recently active session must be kept');

$_SESSION = ['admin_id' => 7, '_markaz_started_at' => time() - 7200, '_markaz_last_seen_at' => time() - 7200];
@markazEnforceSessionLimits();
sessionLifetimeCheck(!isset($_SESSION['admin_id']), 'a session idle for two hours must be ended');

$_SESSION = ['admin_id' => 7, '_markaz_started_at' => time() - 13 * 3600, '_markaz_last_seen_at' => time() - 30];
@markazEnforceSessionLimits();
sessionLifetimeCheck(!isset($_SESSION['admin_id']), 'a session older than the absolute limit must be ended even if active');

echo "Session lifetime security tests passed." . PHP_EOL;
