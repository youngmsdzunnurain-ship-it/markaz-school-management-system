<?php
declare(strict_types=1);

function resultFooterRegressionCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$footerApi = file_get_contents(__DIR__ . '/../public/api/settings/result-footer.php');
$classCompletion = file_get_contents(__DIR__ . '/../api/results/class-completion.php');
$studentResult = file_get_contents(__DIR__ . '/../api/results/student.php');
$arabicDictionary = file_get_contents(__DIR__ . '/../tools/i18n/dictionary/js2.tsv');

resultFooterRegressionCheck(
    str_contains($footerApi, '$input = json_decode(file_get_contents(\'php://input\'), true)') &&
    str_contains($footerApi, '$date = array_key_exists(\'result_signature_date\', $input)') &&
    str_contains($footerApi, 'DateTime::createFromFormat(\'!Y-m-d\', $date)'),
    'footer API must parse the submitted JSON and date before saving'
);
resultFooterRegressionCheck(
    str_contains($footerApi, 'SELECT setting_key, setting_value') &&
    str_contains($footerApi, '$currentStmt = $pdo->prepare('),
    'footer API must load current signature paths before replacing or clearing images'
);
resultFooterRegressionCheck(
    str_contains($footerApi, 'if ($method === \'GET\')') &&
    str_contains($footerApi, '\'class_teacher_signature_image\'') &&
    str_contains($footerApi, '\'director_signature_image\'') &&
    str_contains($footerApi, '\'result_signature_date\'') &&
    str_contains($footerApi, '\'settings\' => $settings'),
    'footer GET must return the same setting keys consumed by Settings and result pages'
);
resultFooterRegressionCheck(
    str_contains($footerApi, '$save->execute([$keys[\'result_date\'], $date]);') &&
    str_contains($footerApi, 'DateTime::createFromFormat(\'!Y-m-d\', $date)'),
    'footer date must be validated and persisted under the shared result date key'
);
resultFooterRegressionCheck(
    str_contains($classCompletion, 'trim((string) $value) !== \'\'') &&
    str_contains($studentResult, 'trim((string) $value) !== \'\''),
    'class and individual print eligibility must both treat whitespace-only score fields as incomplete'
);
resultFooterRegressionCheck(
    substr_count($classCompletion, 'trim((string) $value) !== \'\'') === 2 &&
    str_contains($studentResult, '$isTeacher && !$teacherHasFullClassAccess ? [] : ['),
    'class and individual print eligibility must use matching score, behaviour and teacher-assignment scopes'
);
resultFooterRegressionCheck(
    str_contains($arabicDictionary, "Roudoh Awal\tالروضة الأولى") &&
    str_contains($arabicDictionary, "Faslu khamis\tالفصل الخامس") &&
    str_contains($arabicDictionary, "Faslu sadis\tالفصل السادس") &&
    str_contains($arabicDictionary, "Faslu Salis\tالفصل الثالث"),
    'Arabic class translation labels must follow canonical spellings and correct ordinal translations'
);

echo "Result footer and print eligibility regression tests passed.\n";
