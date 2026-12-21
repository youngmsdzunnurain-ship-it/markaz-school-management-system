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
require_once __DIR__ . '/../app/helpers/arabic-class-names.php';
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

$sample = markazCanonicalizeArabicClassLabels([
    'arabic_classes' => [['id' => 1, 'name' => 'Faslu Salis']],
    'classes' => [['id' => 2, 'name' => 'Faslu Khamis']],
    'students' => [['arabic_class_name' => 'Roudoh Ula', 'name' => 'Student Name']],
    'accounts' => [['name' => 'Staff Name']],
]);
arabicClassLabelCheck(
    $sample['arabic_classes'][0]['name'] === 'Faslu Thalith'
        && $sample['classes'][0]['name'] === 'Faslu khamis'
        && $sample['students'][0]['arabic_class_name'] === 'Roudoh Awal'
        && $sample['students'][0]['name'] === 'Student Name'
        && $sample['accounts'][0]['name'] === 'Staff Name',
    'the recursive normalizer canonicalises class labels without changing people names'
);


$canonicalArabicClassNames = [
    'Roudoh Awal',
    'Roudoh Thani',
    'Faslu Awal',
    'Faslu Thani',
    'Faslu Thalith',
    'Faslu Rabia',
    'Faslu khamis',
    'Faslu sadis',
];
$legacyArabicClassNames = [
    'Roudoh Ula',
    'Roudoh Sani',
    'Faslu Ula',
    'Faslu Sani',
    'Faslu Salis',
    'Faslu Khamis',
    'Faslu Sadis',
];
foreach ($canonicalArabicClassNames as $canonicalName) {
    arabicClassLabelCheck(
        markazCanonicalArabicClassName($canonicalName) === $canonicalName,
        'canonical spelling must remain exact: ' . $canonicalName
    );
}
foreach ($legacyArabicClassNames as $legacyName) {
    arabicClassLabelCheck(
        in_array(markazCanonicalArabicClassName($legacyName), $canonicalArabicClassNames, true),
        'legacy spelling must resolve to one canonical class: ' . $legacyName
    );
}
$importScript = file_get_contents(__DIR__ . '/../import_markaz_students.php');
arabicClassLabelCheck(is_string($importScript), 'initial student import script exists');
foreach ($canonicalArabicClassNames as $canonicalName) {
    arabicClassLabelCheck(
        str_contains($importScript, "'" . $canonicalName . "'"),
        'initial import must use canonical Arabic class label: ' . $canonicalName
    );
}
foreach ($legacyArabicClassNames as $legacyName) {
    arabicClassLabelCheck(
        !str_contains($importScript, "'" . $legacyName . "'"),
        'initial import must not seed legacy Arabic class label: ' . $legacyName
    );
}

echo "Arabic class label consistency regression tests passed.\n";
