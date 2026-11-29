<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/middleware/auth.php';

function originSecurityCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$_SERVER = ['REQUEST_METHOD' => 'GET'];
originSecurityCheck(markazRequestHasSameOriginForMutation(), 'Read-only requests remain unaffected by mutation-origin checks');

$_SERVER = [
    'REQUEST_METHOD' => 'POST',
    'HTTPS' => 'on',
    'HTTP_HOST' => 'markaz.example',
    'HTTP_ORIGIN' => 'https://markaz.example',
];
originSecurityCheck(markazRequestHasSameOriginForMutation(), 'Same-origin HTTPS mutations are accepted');

$_SERVER['HTTP_ORIGIN'] = 'https://attacker.example';
originSecurityCheck(!markazRequestHasSameOriginForMutation(), 'Cross-origin mutations are rejected');

$_SERVER = [
    'REQUEST_METHOD' => 'POST',
    'HTTPS' => 'on',
    'HTTP_HOST' => 'markaz.example',
    'HTTP_REFERER' => 'https://markaz.example/settings.html',
];
originSecurityCheck(markazRequestHasSameOriginForMutation(), 'Same-origin Referer is accepted when Origin is absent');

$_SERVER = ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'markaz.example'];
originSecurityCheck(!markazRequestHasSameOriginForMutation(), 'Mutations without Origin or Referer are rejected');

$_SERVER = [
    'REQUEST_METHOD' => 'POST',
    'REQUEST_SCHEME' => 'http',
    'HTTP_HOST' => '127.0.0.1:1883',
    'HTTP_ORIGIN' => 'http://127.0.0.1:1883',
];
originSecurityCheck(markazRequestHasSameOriginForMutation(), 'Local Termux HTTP requests preserve the configured local port');

echo "Authenticated mutation origin-security tests passed.\n";
