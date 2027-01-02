<?php
declare(strict_types=1);

function preferenceCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$theme = file_get_contents(__DIR__ . '/../public/js/theme-toggle.js');
$language = file_get_contents(__DIR__ . '/../public/js/i18n.js');
$themeCss = file_get_contents(__DIR__ . '/../public/css/dark-mode-extras.css');
$languageCss = file_get_contents(__DIR__ . '/../public/css/i18n-extras.css');

preferenceCheck(str_contains($theme, "toggle.classList.add('mk-theme-toggle-floating')"), 'Theme fallback remains available for pages without an avatar menu');
preferenceCheck(str_contains($theme, "document.querySelectorAll('.mk-theme-toggle-floating')"), 'Theme fallback is removed when a real avatar menu becomes available');
preferenceCheck(str_contains($language, "row.className = 'mk-lang-row' + (floating ? ' mk-lang-floating' : '')"), 'Language fallback remains available for pages without an avatar menu');
preferenceCheck(str_contains($language, "document.querySelectorAll('.mk-lang-floating')"), 'Language fallback is removed when a real avatar menu becomes available');
preferenceCheck(str_contains($themeCss, '.mk-theme-toggle.mk-theme-toggle {') && str_contains($languageCss, '.mk-prefs {'), 'Preference controls retain their avatar-menu styling');
preferenceCheck(str_contains($languageCss, '.mk-lang-floating {'), 'Language fallback styling remains available on pages without an avatar menu');

echo "MARKAZ staff preferences dropdown regression checks passed.\n";
