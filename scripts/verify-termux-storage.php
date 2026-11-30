<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/helpers/student-photos.php';
require_once __DIR__ . '/../app/helpers/website-image-storage.php';

try {
    $privateRoot = markazStudentPhotoStorageRoot(true);
    if ($privateRoot === null || !is_dir($privateRoot) || !is_writable($privateRoot)) {
        throw new RuntimeException('Private student-photo storage is not writable.');
    }

    $permissions = fileperms($privateRoot);
    if ($permissions === false || (($permissions & 0777) !== 0700)) {
        throw new RuntimeException('Private student-photo storage permissions must be 0700.');
    }

    $temporary = tempnam($privateRoot, '.mkls-storage-check-');
    if ($temporary === false || dirname($temporary) !== $privateRoot) {
        throw new RuntimeException('Private storage could not create a same-directory temporary file.');
    }
    $renamed = $temporary . '.renamed';
    try {
        if (file_put_contents($temporary, 'MARKAZ-PRIVATE-STORAGE-CHECK') === false
            || !rename($temporary, $renamed)
            || file_get_contents($renamed) !== 'MARKAZ-PRIVATE-STORAGE-CHECK') {
            throw new RuntimeException('Private storage same-directory rename/read-back test failed.');
        }
    } finally {
        if (is_file($temporary)) @unlink($temporary);
        if (is_file($renamed)) @unlink($renamed);
    }

    $projectRoot = dirname(__DIR__);
    $manifestDirectory = $projectRoot . '/app/storage';
    if (is_link($projectRoot . '/app') || is_link($manifestDirectory)) {
        throw new RuntimeException('The website image manifest directory cannot be a symbolic link.');
    }
    if (!is_dir($manifestDirectory) && !mkdir($manifestDirectory, 0750, true) && !is_dir($manifestDirectory)) {
        throw new RuntimeException('Website image manifest directory could not be created.');
    }

    $manifestPath = $manifestDirectory . '/.mkls-storage-check-' . bin2hex(random_bytes(6)) . '.json';
    try {
        writeWebsiteImageManifest($manifestPath, ['source-check' => 'destination-check']);
        if (readWebsiteImageManifest($manifestPath) !== ['source-check' => 'destination-check']) {
            throw new RuntimeException('Website image manifest atomic-write/read-back test failed.');
        }
    } finally {
        if (is_file($manifestPath)) @unlink($manifestPath);
        if (is_dir($manifestPath . '.lock')) @rmdir($manifestPath . '.lock');
    }

    echo "PASS: private photo storage permissions, same-directory rename and website manifest directory locking are supported.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "FAIL: " . $error->getMessage() . "\n");
    exit(1);
}
