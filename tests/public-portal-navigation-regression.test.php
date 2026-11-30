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
        preg_match('~<a\\b[^>]*href=["\\'](?:\\./)?' . preg_quote($destination, '~') . '["\\'][^>]*>\\s*' . preg_quote($label, '~') . '\\s*</a>~i', $home) === 1,
        "{$label} portal points to its own login page"
    );
    portalNavigationCheck(
        is_file($root . '/public/' . $destination),
        "{$label} destination exists in the public document root"
    );
}

// A full-page navigation unloads the current document. Hiding the mobile nav
// synchronously inside the anchor click handler can interfere with link activation
// on mobile browsers, so only the dropdown toggle should change nav visibility.
portalNavigationCheck(
    preg_match('/mainNav\\.querySelectorAll\\([\'"]a\\[href\\][\'"]\\)\\.forEach\\(link => \\{[\\s\\S]*?addEventListener\\([\'"]click[\'"], \\(\\) => \\{[\\s\\S]*?closeMobileNav\\(\\)/', $navigation) !== 1,
    'portal anchor activation is not synchronously hidden by the mobile-nav handler'
);

echo "PASS: public portal navigation destinations and mobile activation regression checks\\n";
