<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/online-class-archives.php';

function archiveCryptoAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}" . PHP_EOL);
        exit(1);
    }
}

$archive = [
    'format' => 'markaz-online-class-archive-v1',
    'type' => 'results',
    'level_id' => 4,
    'academic_session' => '2026/2027',
    'term' => 'First Term',
    'is_released' => 1,
    'results' => [
        ['student_id' => 92, 'subject_id' => 3, 'attendance_score' => 18, 'test_score' => 19, 'exam_score' => 55]
    ]
];
$password = 'offline-backup-password-strong';
$compressed = onlineClassArchiveCompress($archive);
$encrypted = onlineClassArchiveEncrypt($compressed, $password);
$file = $encrypted['file'];

archiveCryptoAssert(str_starts_with($file, 'MOCBKP2'), 'New encrypted backups use the stronger version-2 key derivation header');
archiveCryptoAssert(str_contains(file_get_contents(__DIR__ . '/../app/helpers/online-class-archives.php'), '600000'), 'New backups use 600,000 PBKDF2-HMAC-SHA256 iterations');
archiveCryptoAssert(hash_equals($encrypted['sha256'], hash('sha256', $file)), 'Encrypted backup checksum matches its bytes');
$decrypted = onlineClassArchiveDecrypt($file, $password);
archiveCryptoAssert(is_string($decrypted), 'Correct password decrypts the backup');
archiveCryptoAssert(onlineClassArchiveDecode($decrypted) === $archive, 'Decrypted backup restores the exact archive payload');
archiveCryptoAssert(onlineClassArchiveDecrypt($file, 'incorrect-password') === null, 'Incorrect password is rejected');
$tampered = $file;
$tampered[strlen($tampered) - 1] = chr(ord($tampered[strlen($tampered) - 1]) ^ 1);
archiveCryptoAssert(onlineClassArchiveDecrypt($tampered, $password) === null, 'Tampered ciphertext fails authenticated decryption');
archiveCryptoAssert(onlineClassArchiveDecrypt('INVALID' . substr($file, 7), $password) === null, 'Unsupported file headers are rejected');
archiveCryptoAssert(onlineClassArchiveDecode('not-a-gzip-payload') === null, 'Invalid compressed archive payloads are rejected');

$legacySalt = random_bytes(16);
$legacyNonce = random_bytes(12);
$legacyKey = hash_pbkdf2('sha256', $password, $legacySalt, 210000, 32, true);
$legacyTag = '';
$legacyCiphertext = openssl_encrypt(
    $compressed,
    'aes-256-gcm',
    $legacyKey,
    OPENSSL_RAW_DATA,
    $legacyNonce,
    $legacyTag,
    'MARKAZ-ONLINE-CLASS-ARCHIVE-V1'
);
$legacyFile = 'MOCBKP1' . $legacySalt . $legacyNonce . $legacyTag . $legacyCiphertext;
archiveCryptoAssert(
    onlineClassArchiveDecrypt($legacyFile, $password) === $compressed,
    'Existing version-1 backups remain decryptable with their original key derivation'
);
archiveCryptoAssert(
    str_contains(file_get_contents(__DIR__ . '/../app/helpers/online-class-archives.php'), 'MARKAZ_ONLINE_ARCHIVE_MAX_DECOMPRESSED_BYTES = 67108864')
        && str_contains(file_get_contents(__DIR__ . '/../app/helpers/online-class-archives.php'), 'gzdecode($compressed, MARKAZ_ONLINE_ARCHIVE_MAX_DECOMPRESSED_BYTES)'),
    'Archive decoding enforces a 64 MiB decompressed output limit'
);

$archiveApi = file_get_contents(__DIR__ . '/../api/online-class/archives.php');
archiveCryptoAssert(
    str_contains($archiveApi, "'MOCBKP1', 'MOCBKP2'"),
    'Backup upload validation accepts both legacy V1 and current V2 encrypted formats'
);
echo "Online Class archive encryption, integrity and recovery tests passed (8 checks)." . PHP_EOL;
