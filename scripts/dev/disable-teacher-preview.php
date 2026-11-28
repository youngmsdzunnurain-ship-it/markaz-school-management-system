<?php
declare(strict_types=1);

/**
 * Disable only the 20 retired local teacher-preview logins.
 * Keeps audit/history references and never touches Finance staff/payroll data.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found.\n"); }
if (strtolower((string) getenv('APP_ENV')) === 'production') {
    fwrite(STDERR, "Refusing to modify preview accounts in production.\n"); exit(1);
}
require_once dirname(__DIR__, 2) . '/app/config/app.php';
$pdo = db();
$db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($db !== 'markaz_result_system') {
    fwrite(STDERR, "Refusing: expected markaz_result_system, found {$db}.\n"); exit(1);
}
$usernames = [
    "AminatYusuf01",
    "AbdulrahmanSani02",
    "HauwaBello03",
    "MusaIbrahim04",
    "ZainabAbdullahi05",
    "IbrahimLawal06",
    "FatimaSuleiman07",
    "AbubakarGarba08",
    "MaryamIsah09",
    "YusufAdamu10",
    "AishaMohammed11",
    "SulaimanAliyu12",
    "KhadijaUsman13",
    "BashirAhmed14",
    "RukayyaMusa15",
    "MustaphaDanjuma16",
    "SafiyaUmar17",
    "IsmailaYakubu18",
    "RahmatOjo19",
    "TajudeenBakare20"
];
$slots = implode(',', array_fill(0, count($usernames), '?'));
$pdo->beginTransaction();
try {
    $find = $pdo->prepare("SELECT username, is_active FROM admins WHERE username IN ({$slots}) ORDER BY username");
    $find->execute($usernames);
    $matched = $find->fetchAll(PDO::FETCH_ASSOC);
    $disable = $pdo->prepare("UPDATE admins SET is_active = 0 WHERE username IN ({$slots}) AND is_active <> 0");
    $disable->execute($usernames);
    $disabled = $disable->rowCount();
    $pdo->commit();
    echo "Matched " . count($matched) . " of 20 preview usernames; disabled {$disabled} active preview logins.\n";
    echo "Finance staff, salary profiles, attendance, payroll and audit history were not changed.\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Preview cleanup failed: {$error->getMessage()}\n"); exit(1);
}
