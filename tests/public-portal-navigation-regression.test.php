<?php
declare(strict_types=1);

function portalNavigationCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$home = file_get_contents($root . '/public/home.html');
$navigation = file_get_contents($root . '/public/js/home.js');
$publicPortalPages = [
    'about.html', 'academics.html', 'admissions.html', 'faq.html',
    'contact.html', 'facilities.html', 'gallery.html',
];

portalNavigationCheck(is_string($home), 'public home page is available');
portalNavigationCheck(is_string($navigation), 'public navigation script is available');

$destinations = [
    'Admin' => ['/login', 'login.html'],
    'Exam Officer' => ['/exam-officer-login', 'exam-officer-login.html'],
    'Teacher' => ['/teacher-login', 'teacher-login.html'],
    'Management' => ['/management-login', 'management-login.html'],
    'Student Check Results' => ['/student-login', 'student-login.html'],
    'Online Learning' => ['/online-class-login', 'online-class-login.html'],
];

foreach ($destinations as $label => [$href, $file]) {
    portalNavigationCheck(
        str_contains($home, 'href="' . $href . '">' . $label . '</a>'),
        "{$label} portal points to its own canonical login route"
    );
    portalNavigationCheck(
        is_file($root . '/public/' . $file),
        "{$label} destination exists in the public document root"
    );
}

// Full-page navigation unloads this document. Do not hide the mobile navigation
// synchronously from the anchor's click handler before the browser activates it.
$anchorHandlerStart = strpos($navigation, "mainNav.querySelectorAll('a[href]')");
$anchorHandler = $anchorHandlerStart === false
    ? ''
    : substr($navigation, $anchorHandlerStart, 600);
portalNavigationCheck($anchorHandlerStart !== false, 'main navigation anchor handler exists');
portalNavigationCheck(
    !str_contains($anchorHandler, 'closeMobileNav()'),
    'anchor activation does not synchronously hide the mobile navigation'
);

foreach ($publicPortalPages as $page) {
    $content = file_get_contents($root . '/public/' . $page);
    portalNavigationCheck(is_string($content), "{$page} is available");
    foreach ($destinations as $label => [$href, $file]) {
        portalNavigationCheck(
            str_contains($content, 'href="' . $href . '">' . $label . '</a>'),
            "{$page}: {$label} portal is an active link to its canonical login route"
        );
    }
    portalNavigationCheck(
        !str_contains($content, 'portal-disabled'),
        "{$page}: no portal is rendered as disabled text"
    );
}

echo "PASS: public portal navigation destinations, all public-page dropdowns and mobile activation regression checks\n";
