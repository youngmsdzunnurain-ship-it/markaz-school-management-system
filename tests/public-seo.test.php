<?php
declare(strict_types=1);

function publicSeoCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$pages = [
    'home.html' => [
        'title' => 'MARKAZ Gwagwalada, Abuja | Qur’an &amp; Academic Learning',
        'description' => 'Markazu Ta’lim Wa Tahfizil Qur’anil Kareem in Gwagwalada, Abuja, combines Qur’an memorisation, Islamic values and conventional academic learning.',
    ],
    'about.html' => [
        'title' => 'About MARKAZ | Qur’an &amp; Academic Learning in Gwagwalada',
        'description' => 'Learn about Markazu Ta’lim Wa Tahfizil Qur’anil Kareem, a Qur’an memorisation and academic learning centre in Gwagwalada, Abuja.',
    ],
    'academics.html' => [
        'title' => 'Academics at MARKAZ | Qur’an &amp; Conventional Education',
        'description' => 'Explore Qur’an memorisation, Islamic learning and conventional academic pathways at MARKAZ in Gwagwalada, Abuja.',
    ],
    'admissions.html' => [
        'title' => 'Admissions at MARKAZ | Gwagwalada, Abuja',
        'description' => 'Find admission guidance for MARKAZ in Gwagwalada, Abuja, where Qur’an memorisation, Islamic values and academic learning develop together.',
    ],
    'facilities.html' => [
        'title' => 'School Facilities | MARKAZ Gwagwalada',
        'description' => 'Explore MARKAZ’s learning spaces and facilities supporting Qur’an memorisation, Islamic education and academic learning in Gwagwalada, Abuja.',
    ],
    'gallery.html' => [
        'title' => 'School Gallery | MARKAZ Gwagwalada, Abuja',
        'description' => 'See school life at MARKAZ in Gwagwalada, Abuja, through photographs of Qur’an learning, academic activities and the school environment.',
    ],
    'faq.html' => [
        'title' => 'FAQs | MARKAZ Gwagwalada, Abuja',
        'description' => 'Find answers about MARKAZ, its Qur’an memorisation and academic programmes, school life and admission enquiries in Gwagwalada, Abuja.',
    ],
    'contact.html' => [
        'title' => 'Contact MARKAZ | Gwagwalada, Abuja',
        'description' => 'Contact MARKAZ in Gwagwalada, Abuja, for information about Qur’an memorisation, academic programmes and school admissions.',
    ],
];

$titles = [];
$descriptions = [];
foreach ($pages as $page => $expected) {
    $html = file_get_contents(__DIR__ . '/../public/' . $page);
    publicSeoCheck(
        preg_match('/<title>(.*?)<\\/title>/is', $html, $titleMatch) === 1,
        "{$page} must have a page title"
    );
    publicSeoCheck(
        preg_match('/<meta\\s+name="description"\\s+content="([^"]+)"/i', $html, $descriptionMatch) === 1,
        "{$page} must have a meta description"
    );
    publicSeoCheck(
        $titleMatch[1] === $expected['title'],
        "{$page} must use its approved unique SEO title"
    );
    publicSeoCheck(
        $descriptionMatch[1] === $expected['description'],
        "{$page} must use its approved page-specific description"
    );
    publicSeoCheck(
        str_contains($html, '<link rel="canonical" href="https://markazilquran.com.ng/' . ($page === 'home.html' ? '' : basename($page, '.html')) . '">'),
        "{$page} must declare its canonical production URL"
    );
    publicSeoCheck(
        str_contains($html, '<meta property="og:title" content="' . $expected['title'] . '">') &&
        str_contains($html, '<meta property="og:description" content="' . $expected['description'] . '">') &&
        str_contains($html, '<meta name="twitter:card" content="summary">'),
        "{$page} must expose matching social preview text"
    );
    $titles[] = $titleMatch[1];
    $descriptions[] = $descriptionMatch[1];
}

publicSeoCheck(count(array_unique($titles)) === count($pages), 'every public page must have a unique title');
publicSeoCheck(count(array_unique($descriptions)) === count($pages), 'every public page must have a unique description');

$home = file_get_contents(__DIR__ . '/../public/home.html');
$rootHome = file_get_contents(__DIR__ . '/../public/index.html');
publicSeoCheck(str_replace("\n    <link rel=\"canonical\" href=\"https://markazilquran.com.ng/\">", '', $rootHome) === str_replace('href="/home"', 'href="/"', $home), 'root index must preserve the complete homepage content with canonical home links');
publicSeoCheck(str_contains($rootHome, '<link rel="canonical" href="https://markazilquran.com.ng/">'), 'root homepage must use the production canonical URL');
$robots = file_get_contents(__DIR__ . '/../public/robots.txt');
publicSeoCheck(str_contains($robots, 'Sitemap: https://markazilquran.com.ng/sitemap.xml'), 'robots.txt must advertise the production sitemap');
$sitemap = file_get_contents(__DIR__ . '/../public/sitemap.xml');
publicSeoCheck(str_contains($sitemap, '<loc>https://markazilquran.com.ng/</loc>') && str_contains($sitemap, '<loc>https://markazilquran.com.ng/contact</loc>'), 'sitemap must include the public root and contact page');
foreach (['login.html', 'student-login.html', 'teacher-login.html', 'exam-officer-login.html', 'management-login.html', 'online-class-login.html', 'forgot-password.html'] as $privatePage) {
    $privateHtml = file_get_contents(__DIR__ . '/../public/' . $privatePage);
    publicSeoCheck(str_contains($privateHtml, '<meta name="robots" content="noindex, nofollow">'), "{$privatePage} must not be indexed");
}
$router = file_get_contents(__DIR__ . '/../public/classes/Router.php');
publicSeoCheck(str_contains($router, "if (\$route === 'home')") && str_contains($router, "'index.html' : $route . '.html'"), 'PHP router must redirect /home and serve index.html at root');
$termuxRouter = file_get_contents(__DIR__ . '/../public/router.php');
publicSeoCheck(str_contains($termuxRouter, 'Serve the static homepage at the document root') && str_contains($termuxRouter, "strcasecmp(\$route, 'home') === 0"), 'Termux router must serve the root homepage and redirect /home');
$apacheRules = file_get_contents(__DIR__ . '/../public/.htaccess');
publicSeoCheck(str_contains($apacheRules, 'RewriteRule ^$ index.html [END]') && str_contains($apacheRules, 'RewriteRule ^home/?$ / [R=308,END,NE]'), 'Apache must serve index.html at root and permanently redirect /home');
publicSeoCheck(
    preg_match('/<script type="application\\/ld\\+json">([\\s\\S]*?)<\\/script>/i', $home, $schemaMatch) === 1,
    'homepage must include school structured data'
);
$schema = json_decode($schemaMatch[1], true);
publicSeoCheck(
    json_last_error() === JSON_ERROR_NONE &&
    ($schema['@type'] ?? null) === 'EducationalOrganization' &&
    ($schema['name'] ?? null) === 'Markazu Ta’lim Wa Tahfizil Qur’anil Kareem' &&
    ($schema['email'] ?? null) === 'markazilquran@gmail.com' &&
    ($schema['address']['addressLocality'] ?? null) === 'Gwagwalada' &&
    ($schema['address']['addressCountry'] ?? null) === 'NG' &&
    count($schema['telephone'] ?? []) === 3,
    'school structured data must contain the verified MARKAZ identity and contact details'
);

echo "Public SEO regression tests passed.\n";
