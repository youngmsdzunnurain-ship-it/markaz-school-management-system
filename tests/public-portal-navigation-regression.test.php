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

portalNavigationCheck(is_string($home), 'public home page is available');
portalNavigationCheck(is_string($navigation), 'public navigation script is available');

$destinations = [
    'Admin' => 'login.html',
    'Exam Officer' => 'exam-officer-login.html',
    'Teacher' => 'teacher-login.html',
    'Management' => 'management-login.html',
    'Student Check Results' => 'student-login.html',
    'Online Learning' => 'online-class-login.html',
];

foreach ($destinations as $label => $destination) {
    portalNavigationCheck(
        str_contains($home, 'href="' . $destination . '">' . $label . '</a>'),
        "{$label} portal points to its own login page"
    );
    portalNavigationCheck(
        is_file($root . '/public/' . $destination),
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

echo "PASS: public portal navigation destinations and mobile activation regression checks\n";
