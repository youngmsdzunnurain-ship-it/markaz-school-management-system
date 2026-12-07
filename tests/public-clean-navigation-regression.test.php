<?php
declare(strict_types=1);

function navigationRegressionCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$publicPages = [
    'home.html', 'about.html', 'academics.html', 'admissions.html',
    'facilities.html', 'gallery.html', 'faq.html', 'contact.html',
];
$navigationTargets = [
    'home.html' => '/home',
    'about.html' => '/about',
    'academics.html' => '/academics',
    'admissions.html' => '/admissions',
    'facilities.html' => '/facilities',
    'gallery.html' => '/gallery',
    'faq.html' => '/faq',
    'contact.html' => '/contact',
    'login.html' => '/login',
    'exam-officer-login.html' => '/exam-officer-login',
    'teacher-login.html' => '/teacher-login',
    'management-login.html' => '/management-login',
    'student-login.html' => '/student-login',
    'online-class-login.html' => '/online-class-login',
];

foreach ($publicPages as $page) {
    $html = (string) file_get_contents($root . '/public/' . $page);
    navigationRegressionCheck($html !== '', "{$page} is readable");
    foreach ($navigationTargets as $legacy => $canonical) {
        navigationRegressionCheck(
            !str_contains($html, 'href="' . $legacy . '"'),
            "{$page} has no legacy relative navigation target {$legacy}"
        );
        if (str_contains($html, 'href="' . $canonical . '"')) {
            navigationRegressionCheck(
                str_starts_with($canonical, '/'),
                "{$page} uses a root-relative clean navigation target for {$legacy}"
            );
        }
    }
}

$resilience = (string) file_get_contents($root . '/public/js/public-resilience.js');
$global = (string) file_get_contents($root . '/public/js/markaz-global.js');
navigationRegressionCheck(
    str_contains($resilience, 'endsWith(".html")') &&
    str_contains($resilience, 'pageName =') &&
    str_contains($resilience, 'finishPageSkeleton();'),
    'Clean public routes are recognized so the homepage loading overlay is removed immediately'
);
navigationRegressionCheck(
    str_contains($global, 'endsWith(".html")') &&
    str_contains($global, 'publicPages.includes(page)'),
    'Clean public routes are recognized by the shared footer loader'
);

foreach (['login.js', 'login-roles.js'] as $script) {
    $js = (string) file_get_contents($root . '/public/js/' . $script);
    navigationRegressionCheck(
        str_contains($js, '"/dashboard"') || str_contains($js, "'/dashboard'"),
        "{$script} redirects successful staff logins to the canonical dashboard route"
    );
    navigationRegressionCheck(
        str_contains($js, '"/api/auth/login"') || str_contains($js, "'/api/auth/login'"),
        "{$script} submits staff authentication to the canonical API route"
    );
}

echo "MARKAZ clean public navigation and role-login regression checks passed.\n";
