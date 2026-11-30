<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/student-photos.php';

$apply = in_array('--apply', $argv, true);
$pdo = db();
$publicRoot = realpath(__DIR__ . '/../public');
try {
    $storageRoot = markazStudentPhotoStorageRoot($apply);
} catch (Throwable $error) {
    fwrite(STDERR, "Private student-photo storage is not ready: " . $error->getMessage() . "\\n");
    exit(1);
}
$privateRoot = ($storageRoot ?? (dirname(__DIR__) . '/app/storage/private/student-photos')) . '/migrated-legacy';

if ($publicRoot === false) {
    fwrite(STDERR, "Public document root could not be resolved.\n");
    exit(1);
}
if ($apply) {
    if (is_link($privateRoot)) {
        fwrite(STDERR, "Private migration directory cannot be a symbolic link.\n");
        exit(1);
    }
    if (!is_dir($privateRoot) && !mkdir($privateRoot, 0750) && !is_dir($privateRoot)) {
        fwrite(STDERR, "Private student-photo storage could not be created.\n");
        exit(1);
    }
    $resolvedPrivateRoot = realpath($privateRoot);
    if ($resolvedPrivateRoot === false || dirname($resolvedPrivateRoot) !== $storageRoot) {
        fwrite(STDERR, "Private migration directory resolved outside private photo storage.\n");
        exit(1);
    }
}

$rows = $pdo->query(
    "SELECT id, profile_image FROM students
     WHERE profile_image IS NOT NULL AND profile_image <> ''
     ORDER BY id"
)->fetchAll(PDO::FETCH_ASSOC);

$migrated = 0;
$skipped = 0;
$failed = 0;

foreach ($rows as $row) {
    $studentId = (int) $row['id'];
    $stored = trim((string) $row['profile_image']);
    if (str_starts_with($stored, 'private/student-photos/')) {
        if (markazResolvePrivateStudentPhoto($stored) === null) {
            fwrite(STDERR, "SKIP student {$studentId}: private photo reference is missing or invalid.\n");
            $failed++;
        } else {
            $skipped++;
        }
        continue;
    }

    if ($stored === '' || str_starts_with($stored, '/') ||
        str_contains($stored, '..') || preg_match('~^(?:https?:|data:)~i', $stored)) {
        fwrite(STDERR, "SKIP student {$studentId}: unsafe legacy path.\n");
        $failed++;
        continue;
    }

    $source = realpath($publicRoot . '/' . $stored);
    if ($source === false || !str_starts_with($source, $publicRoot . DIRECTORY_SEPARATOR) ||
        !is_file($source) || !is_readable($source)) {
        fwrite(STDERR, "SKIP student {$studentId}: legacy file is missing or outside public root.\n");
        $failed++;
        continue;
    }

    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        fwrite(STDERR, "FAIL: PHP GD is required for photo migration.\n");
        exit(1);
    }
    $info = @getimagesize($source);
    $validDimensions = is_array($info)
        && (int) ($info[0] ?? 0) > 0
        && (int) ($info[1] ?? 0) > 0
        && (int) $info[0] <= 6000
        && (int) $info[1] <= 6000
        && ((int) $info[0] * (int) $info[1]) <= 12000000;
    if (!$validDimensions) {
        fwrite(STDERR, "SKIP student {$studentId}: legacy image dimensions exceed the safe limit.\n");
        $failed++;
        continue;
    }
    $raw = @file_get_contents($source);
    $image = is_string($raw) ? @imagecreatefromstring($raw) : false;
    if (!is_array($info) || $image === false || empty($info[0]) || empty($info[1])) {
        if ($image !== false) imagedestroy($image);
        fwrite(STDERR, "SKIP student {$studentId}: legacy image cannot be decoded.\n");
        $failed++;
        continue;
    }

    $width = (int) $info[0];
    $height = (int) $info[1];
    $scale = min(1, 1600 / max($width, $height));
    $outWidth = max(1, (int) round($width * $scale));
    $outHeight = max(1, (int) round($height * $scale));
    $output = imagecreatetruecolor($outWidth, $outHeight);
    if ($output === false) {
        imagedestroy($image);
        fwrite(STDERR, "SKIP student {$studentId}: image processing failed.\n");
        $failed++;
        continue;
    }

    $white = imagecolorallocate($output, 255, 255, 255);
    imagefill($output, 0, 0, $white);
    imagecopyresampled($output, $image, 0, 0, 0, 0, $outWidth, $outHeight, $width, $height);
    imagedestroy($image);

    $filename = bin2hex(random_bytes(16)) . '.jpg';
    $destination = $privateRoot . '/' . $filename;
    $relative = 'private/student-photos/migrated-legacy/' . $filename;

    if (!$apply) {
        imagedestroy($output);
        $skipped++;
        continue;
    }

    if (!imagejpeg($output, $destination, 85)) {
        imagedestroy($output);
        fwrite(STDERR, "FAIL student {$studentId}: could not write private image.\n");
        $failed++;
        continue;
    }
    imagedestroy($output);
    @chmod($destination, 0640);

    try {
        $pdo->beginTransaction();
        $update = $pdo->prepare('UPDATE students SET profile_image = ? WHERE id = ? AND profile_image = ?');
        $update->execute([$relative, $studentId, $stored]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Student photo reference changed during migration.');
        }
        $pdo->commit();
        $migrated++;

        $remaining = $pdo->prepare('SELECT COUNT(*) FROM students WHERE profile_image = ?');
        $remaining->execute([$stored]);
        if ((int) $remaining->fetchColumn() === 0) {
            @unlink($source);
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        @unlink($destination);
        fwrite(STDERR, "FAIL student {$studentId}: {$error->getMessage()}\n");
        $failed++;
    }
}

echo ($apply ? "APPLY" : "DRY RUN") . " complete. Migrated: {$migrated}; skipped: {$skipped}; failed: {$failed}.\n";
if (!$apply) {
    echo "No database rows or public files were changed. Back up the database and public images, then rerun with --apply.\n";
}
if ($failed > 0) exit(1);
