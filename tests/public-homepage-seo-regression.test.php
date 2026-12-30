<?php
declare(strict_types=1);

$root = dirname(__DIR__) . '/public';
$homepage = file_get_contents($root . '/index.html');
$router = file_get_contents($root . '/classes/Router.php');
$devRouter = file_get_contents($root . '/router.php');
$rules = file_get_contents($root . '/.htaccess');
$robots = file_get_contents($root . '/robots.txt');

function publicSeoCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

publicSeoCheck(is_string($homepage) && str_contains($homepage, '<title>MARKAZ'), 'Root index.html must contain the MARKAZ homepage');
publicSeoCheck(str_contains($homepage, 'rel="canonical"') && str_contains($homepage, 'href="/"'), 'Homepage canonical URL must be the root URL');
publicSeoCheck(!preg_match('/href=["\']\/home(?:["\'?])/i', $homepage), 'Homepage navigation must use / rather than /home');
publicSeoCheck(str_contains($router, "if (\\$route === '')") && str_contains($router, "index.html"), 'Application router must serve index.html for /');
publicSeoCheck(str_contains($router, "'/home'") && str_contains($router, "308"), 'Legacy /home must permanently redirect to /');
publicSeoCheck(str_contains($devRouter, "index.html") && str_contains($devRouter, "'/home'"), 'Termux router must serve root index.html and redirect /home');
publicSeoCheck(str_contains($rules, 'RewriteRule ^home/?$ / [R=308,END]'), 'Apache must permanently redirect /home to /');
publicSeoCheck(!str_contains($rules, 'RewriteRule ^$ /home'), 'Apache must not redirect / to /home');
publicSeoCheck(str_contains($robots, 'Disallow: /login') && str_contains($robots, 'Disallow: /api/') && !str_contains($robots, 'Disallow: /'), 'robots.txt must advertise sitemap without blocking the public site');
publicSeoCheck(str_contains($robots, 'User-agent: *') && str_contains($robots, 'Allow: /'), 'robots.txt must allow public pages to be crawled');
publicSeoCheck(!preg_match('/<meta\s+name=["\']robots["\']\s+content=["\']noindex/i', $homepage), 'Homepage must remain indexable');

echo "MARKAZ public homepage and SEO regression checks passed.\n";
