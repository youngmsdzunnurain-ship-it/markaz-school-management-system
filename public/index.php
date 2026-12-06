<?php
declare(strict_types=1);

header_remove('Content-Disposition');
require_once __DIR__ . '/classes/Router.php';

$router = new Router(__DIR__);
$router->handle();
