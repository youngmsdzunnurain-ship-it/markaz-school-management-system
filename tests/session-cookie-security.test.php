<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/middleware/session.php';

function sessionSecurityCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

putenv('MARKAZ_TRUST_PROXY_HTTPS');
$_SERVER = [];
sessionSecurityCheck(!markazSessionCookieSecure(), 'Plain HTTP local requests must not set the Secure cookie flag');

$_SERVER['HTTPS'] = 'on';
sessionSecurityCheck(markazSessionCookieSecure(), 'Direct HTTPS requests must set the Secure cookie flag');

$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = '443';
sessionSecurityCheck(markazSessionCookieSecure(), 'HTTPS detected by port 443 must set the Secure cookie flag');

$_SERVER = ['HTTP_X_FORWARDED_PROTO' => 'https'];
sessionSecurityCheck(!markazSessionCookieSecure(), 'Forwarded HTTPS headers must be ignored unless a trusted proxy is explicitly configured');

putenv('MARKAZ_TRUST_PROXY_HTTPS=1');
sessionSecurityCheck(markazSessionCookieSecure(), 'A configured trusted proxy may assert HTTPS using its forwarded protocol header');

putenv('MARKAZ_TRUST_PROXY_HTTPS');
echo "Session cookie transport-security tests passed.\n";
