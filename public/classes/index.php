<?php
declare(strict_types=1);

// Apache directory-index fallback for hosts where the root .htaccess rewrite
// is unavailable. Reuse the same router and page allowlist as public/index.php.
require_once __DIR__ . '/Router.php';

$router = new Router(dirname(__DIR__));
$router->handle();
