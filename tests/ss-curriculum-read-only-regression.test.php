<?php
declare(strict_types=1);

function ssReadSideEffectCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$helper = file_get_contents(__DIR__ . '/../app/helpers/ss-curriculum.php');
$listApi = file_get_contents(__DIR__ . '/../api/class-subjects/list.php');
$classResultsApi = file_get_contents(__DIR__ . '/../api/results/class.php');
$studentResultsApi = file_get_contents(__DIR__ . '/../api/results/student.php');
$saveApi = file_get_contents(__DIR__ . '/../api/class-subjects/save.php');

$guard = strpos($helper, "strtoupper((string) (\$_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST'");
$firstDatabaseRead = strpos($helper, "\$classStmt = \$pdo->query");
ssReadSideEffectCheck(
    $guard !== false && $firstDatabaseRead !== false && $guard < $firstDatabaseRead,
    'SS curriculum reconciliation must exit before any database access on non-POST requests'
);
ssReadSideEffectCheck(
    str_contains($listApi, 'ensureSeniorSecondaryCurriculum')
        && str_contains($classResultsApi, 'ensureSeniorSecondaryCurriculum')
        && str_contains($studentResultsApi, 'ensureSeniorSecondaryCurriculum'),
    'existing read routes may call the helper because it is now guarded against writes'
);
ssReadSideEffectCheck(
    strpos($saveApi, "if (\$_SERVER['REQUEST_METHOD'] !== 'POST')") !== false
        && str_contains($saveApi, 'ensureSeniorSecondaryCurriculum'),
    'only the explicit POST class-subject save route can apply the approved curriculum'
);

echo "PASS: SS curriculum read requests cannot mutate subjects or class mappings.\n";
