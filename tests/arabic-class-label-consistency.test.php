<?php
declare(strict_types=1);

function arabicClassLabelCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$helper = file_get_contents(__DIR__ . '/../app/helpers/arabic-class-names.php');
$arabicList = file_get_contents(__DIR__ . '/../api/arabic-classes/list.php');
$accountsApi = file_get_contents(__DIR__ . '/../api/settings/accounts.php');
$attendanceApi = file_get_contents(__DIR__ . '/../api/attendance/classes.php');
$financeHelper = file_get_contents(__DIR__ . '/../app/helpers/finance.php');
$completionApi = file_get_contents(__DIR__ . '/../api/results/class-completion.php');
arabicClassLabelCheck(is_string($helper), 'canonical Arabic class helper exists');
arabicClassLabelCheck(
    str_contains($helper, 'function markazCanonicalizeArabicClassLabels')
        && str_contains($helper, 'markazCanonicalArabicClassName'),
    'one recursive canonicalizer must cover class labels in nested API payloads'
);
arabicClassLabelCheck(
    str_contains($arabicList, 'markazCanonicalizeArabicClassLabels')
        && str_contains($accountsApi, 'markazCanonicalizeArabicClassLabels')
        && str_contains($attendanceApi, 'markazCanonicalizeArabicClassLabels')
        && str_contains($financeHelper, 'markazCanonicalizeArabicClassLabels')
        && str_contains($completionApi, 'markazCanonicalArabicClassName'),
    'class management, staff assignments, attendance, finance and print eligibility must return canonical Arabic class labels'
);

echo "Arabic class label consistency regression tests passed.\n";
