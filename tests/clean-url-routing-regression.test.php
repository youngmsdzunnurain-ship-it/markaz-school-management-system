<?php
declare(strict_types=1);

$router = file_get_contents(__DIR__ . '/../public/classes/Router.php');
$entry = file_get_contents(__DIR__ . '/../public/index.php');
$rules = file_get_contents(__DIR__ . '/../public/.htaccess');
$classRules = file_get_contents(__DIR__ . '/../public/classes/.htaccess');

function routerCheck(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

routerCheck(str_contains($entry, "classes/Router.php"), 'Front controller must load Router.php directly');
routerCheck(!str_contains($entry, 'autoload.php'), 'Front controller must not depend on autoload.php');
routerCheck(str_contains($router, "api/") && str_contains($router, "'.php'"), 'Only API forwarding PHP files may execute');
routerCheck(str_contains($router, "realpath(") && str_contains($router, "str_starts_with("), 'Resolved files must remain inside their allowed roots');
routerCheck(str_contains($router, "'.html'"), 'Extensionless pages must resolve to HTML files');
routerCheck(str_contains($rules, 'RewriteEngine On') && str_contains($rules, 'index.php'), 'Apache must dispatch clean routes to the front controller');
routerCheck(str_contains($rules, 'R=308'), 'Legacy page and API URLs must use method-preserving canonical redirects');
routerCheck(str_contains($classRules, 'Require all denied'), 'Router classes must not be directly accessible');
routerCheck(str_contains($rules, 'X-Content-Type-Options') && str_contains($rules, 'Require all denied'), 'Existing Apache security rules must remain');

echo "MARKAZ clean URL routing regression checks passed.\n";
