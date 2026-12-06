<?php
declare(strict_types=1);

function publicUiCheck(bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$publicPages = [
    'home.html',
    'about.html',
    'academics.html',
    'admissions.html',
    'facilities.html',
    'gallery.html',
    'faq.html',
    'contact.html',
];

$requiredFooterClasses = [
    'footer-main',
    'footer-brand-link',
    'footer-links',
    'footer-contact',
    'footer-bottom-inner',
    'mailto:markazilquran@gmail.com',
    'tel:+2348073191275',
    'tel:+2348070955833',
    'tel:+2347048657955',
    'Find us on Google Maps',
];

foreach ($publicPages as $page) {
    $path = __DIR__ . '/../public/' . $page;
    $html = is_file($path) ? (string) file_get_contents($path) : '';
    publicUiCheck($html !== '', "{$page} exists and is readable");
    publicUiCheck(substr_count(strtolower($html), '<footer') === 1 &&
        substr_count(strtolower($html), '</footer>') === 1,
        "{$page} has exactly one complete footer");
    $footer = preg_match('/<footer\\b[\\s\\S]*?<\\/footer>/i', $html, $matches) === 1
        ? $matches[0]
        : '';
    foreach ($requiredFooterClasses as $class) {
        publicUiCheck(preg_match('/class="[^"]*\\b' . preg_quote($class, '/') . '\\b[^"]*"/', $footer) === 1,
            "{$page} footer includes {$class}");
    }
    foreach ([
        'mailto:markazilquran@gmail.com',
        'tel:+2348073191275',
        'tel:+2348070955833',
        'tel:+2347048657955',
        'Find us on Google Maps',
    ] as $part) {
        publicUiCheck(str_contains($footer, $part),
            "{$page} footer includes {$part}");
    }
}

$homeCss = (string) file_get_contents(__DIR__ . '/../public/css/home.css');
$homeJs = (string) file_get_contents(__DIR__ . '/../public/js/home.js');

publicUiCheck(
    preg_match('/@media\\s*\\(min-width:\\s*821px\\)[^{]*\\{[^}]*\\.nav-group:hover\\s*>\\s*\\.nav-dropdown/s', $homeCss) === 1,
    'Explore dropdown opens on hover on desktop'
);
publicUiCheck(
    str_contains($homeCss, '.portal-menu:hover .portal-dropdown'),
    'Portal dropdown opens on hover on desktop'
);
publicUiCheck(
    str_contains($homeJs, "window.matchMedia('(max-width: 820px)')"),
    'Dropdown click toggles remain available for mobile navigation'
);
publicUiCheck(
    str_contains($homeJs, "exploreSummary.addEventListener('click'") &&
    str_contains($homeJs, 'event.preventDefault()'),
    'Desktop Explore click does not leave its dropdown stuck open'
);

echo "MARKAZ public footer and navigation regression checks passed.\\n";
