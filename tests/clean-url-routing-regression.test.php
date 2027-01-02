<?php
declare(strict_types=1);

$router = file_get_contents(__DIR__ . '/../public/classes/Router.php');
$devRouter = file_get_contents(__DIR__ . '/../public/router.php');
$entry = file_get_contents(__DIR__ . '/../public/index.php');
$rules = file_get_contents(__DIR__ . '/../public/.htaccess');
$classRules = file_get_contents(__DIR__ . '/../public/classes/.htaccess');
$docs = file_get_contents(__DIR__ . '/../docs/clean-url-routing.md');

function routerCheck(bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
}

routerCheck(str_contains($entry, "classes/Router.php"), 'Front controller loads Router.php directly');
routerCheck(!str_contains($entry, 'autoload.php'), 'Front controller has no autoload dependency');
routerCheck(str_contains($router, "api/") && str_contains($router, ".php"), 'Router supports clean API endpoints');
routerCheck(str_contains($router, "realpath(") && str_contains($router, "str_starts_with("), 'Router confines resolved paths to allowed roots');
routerCheck(str_contains($router, ".html") && str_contains($router, "index.html"), 'Router supports HTML pages and directory index pages');
routerCheck(str_contains($router, "R=308") || str_contains($router, "true, 308"), 'Legacy URLs use method-preserving redirects');
routerCheck(str_contains($rules, 'RewriteEngine On') && str_contains($rules, 'index.php'), 'Apache dispatches clean routes to front controller');
routerCheck(str_contains($rules, 'THE_REQUEST'), 'Apache distinguishes direct PHP requests from internal rewrites');
routerCheck(str_contains($classRules, 'Require all denied'), 'Router classes are denied direct access');
$classIndexPath = __DIR__ . '/../public/classes/index.php';
$classIndex = is_file($classIndexPath) ? file_get_contents($classIndexPath) : '';
routerCheck(str_contains($classRules, 'DirectoryIndex index.php') && str_contains($classRules, 'Require all denied'), 'The classes directory has a safe PHP directory-index fallback while protecting Router.php');
routerCheck(str_contains($classIndex, "require_once __DIR__ . '/Router.php'") && str_contains($classIndex, 'new Router(dirname(__DIR__))'), 'Direct /classes directory requests dispatch through the same front-controller router');
$classesPage = file_get_contents(__DIR__ . '/../public/classes.html');
routerCheck(str_contains($classesPage, '<base href="/">'), 'Classes assets and API URLs remain rooted when Apache serves the directory fallback URL');
routerCheck(str_contains($devRouter, 'return false;') && str_contains($devRouter, 'index.php'), 'Termux router serves assets and dispatches application routes');
$extensionPattern = '#\\.[a-z0-9]+(?:/|$)#i';
routerCheck(str_contains($devRouter, "preg_match('#\\\\.") &&
    str_contains($router, "preg_match('#\\\\."),
    'Both routers use a non-conflicting regex delimiter');
routerCheck(@preg_match($extensionPattern, 'assets/site.css') === 1 &&
    @preg_match($extensionPattern, 'api/auth/login.php') === 1 &&
    @preg_match($extensionPattern, 'home') === 0,
    'Extension guard regex compiles and distinguishes extension-bearing paths');
$assetPosition = strpos($devRouter, '$assetExtensions = [');
$extensionGuardPosition = strpos($devRouter, "preg_match('#\\\\.");
routerCheck($assetPosition !== false && $extensionGuardPosition !== false &&
    $assetPosition < $extensionGuardPosition,
    'Allowed static assets are checked before extension paths are denied');
routerCheck(substr_count($devRouter, "preg_match('#\\\\.") === 1,
    'Termux router has one extension guard after the static asset allowlist');
routerCheck(str_contains($docs, 'public/router.php'), 'Termux startup instructions are documented');
echo "MARKAZ clean URL routing regression checks passed.\n";
