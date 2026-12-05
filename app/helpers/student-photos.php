<?php

declare(strict_types=1);

/**
 * Resolve the private student-photo root, optionally creating its directories.
 * Every path component is checked so a symlink cannot redirect private uploads
 * into the public document root or another filesystem location.
 */
function markazStudentPhotoStorageRoot(bool $create = false): ?string
{
    $projectRoot = dirname(__DIR__, 2);
    $realProjectRoot = realpath($projectRoot);
    if ($realProjectRoot === false) {
        throw new RuntimeException('The application root could not be verified.');
    }

    $configuredPath = '';
    foreach ([
        $_ENV['MARKAZ_STUDENT_PHOTO_STORAGE_PATH'] ?? '',
        $_SERVER['MARKAZ_STUDENT_PHOTO_STORAGE_PATH'] ?? '',
        getenv('MARKAZ_STUDENT_PHOTO_STORAGE_PATH')
    ] as $configuredValue) {
        if (is_string($configuredValue) && trim($configuredValue) !== '') {
            $configuredPath = trim($configuredValue);
            break;
        }
    }
    $isAndroidSharedStorage = str_starts_with($realProjectRoot, '/storage/emulated/')
        || str_starts_with($realProjectRoot, '/sdcard/')
        || str_contains($realProjectRoot, '/storage/shared/');

    if ($configuredPath === '' && $isAndroidSharedStorage) {
        throw new RuntimeException(
            'MARKAZ_STUDENT_PHOTO_STORAGE_PATH must point to Termux private home storage; Android shared storage is not private.'
        );
    }

    if ($configuredPath !== '') {
        if ($configuredPath[0] !== DIRECTORY_SEPARATOR
            || str_contains($configuredPath, "\0")
            || str_contains($configuredPath, '//')
            || str_contains($configuredPath, "\n")
            || str_contains($configuredPath, "\r")
            || preg_match('~/(?:\\.|\\.\\.)(?:/|$)~', $configuredPath)) {
            throw new RuntimeException('MARKAZ_STUDENT_PHOTO_STORAGE_PATH must be a normalized absolute directory path.');
        }
        $target = rtrim($configuredPath, DIRECTORY_SEPARATOR);
        if ($target === '') {
            throw new RuntimeException('The configured private student-photo path is invalid.');
        }
        if ($isAndroidSharedStorage
            && (str_starts_with($target, '/storage/emulated/')
                || str_starts_with($target, '/sdcard/')
                || str_contains($target, '/storage/shared/'))) {
            throw new RuntimeException('The configured student-photo path must be outside Android shared storage.');
        }

        $paths = [];
        $current = '';
        foreach (explode(DIRECTORY_SEPARATOR, ltrim($target, DIRECTORY_SEPARATOR)) as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            $paths[] = $current;
        }
        $expected = $target;
    } else {
        $paths = [
            $realProjectRoot . '/app',
            $realProjectRoot . '/app/storage',
            $realProjectRoot . '/app/storage/private',
            $realProjectRoot . '/app/storage/private/student-photos',
        ];
        $expected = $realProjectRoot . '/app/storage/private/student-photos';
    }

    foreach ($paths as $path) {
        if (is_link($path)) {
            throw new RuntimeException('Private student-photo storage cannot contain symbolic links.');
        }
        if (!is_dir($path)) {
            if (!$create) {
                return null;
            }
            if (!mkdir($path, 0750) && !is_dir($path)) {
                throw new RuntimeException('Unable to create private student-photo storage.');
            }
            @chmod($path, 0750);
        }
    }

    $root = realpath($expected);
    $publicRoot = realpath($realProjectRoot . '/public');
    if ($root === false || $root !== $expected
        || ($publicRoot !== false
            && ($root === $publicRoot || str_starts_with($root, $publicRoot . DIRECTORY_SEPARATOR)))) {
        throw new RuntimeException('Private student-photo storage resolved inside the public document root or outside its configured path.');
    }

    @chmod($root, 0700);
    return $root;
}

/**
 * Stores student photographs outside the public document root.
 * Persisted paths are opaque relative identifiers, never public URLs.
 */
function markazStoreStudentPhoto(PDO $db, array $upload): string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Student photo upload failed.');
    }

    $tmpFile = (string) ($upload['tmp_name'] ?? '');
    $size = (int) ($upload['size'] ?? 0);
    $actualSize = $tmpFile !== '' ? @filesize($tmpFile) : false;
    if ($tmpFile === '' || $size < 1 || $size > 3 * 1024 * 1024
        || $actualSize === false || $actualSize < 1 || $actualSize > 3 * 1024 * 1024
        || !is_uploaded_file($tmpFile)) {
        throw new InvalidArgumentException('Student photo must be a valid image not exceeding 3MB.');
    }

    $imageInfo = @getimagesize($tmpFile);
    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    $mime = is_array($imageInfo) ? (string) ($imageInfo['mime'] ?? '') : '';
    $width = is_array($imageInfo) ? (int) ($imageInfo[0] ?? 0) : 0;
    $height = is_array($imageInfo) ? (int) ($imageInfo[1] ?? 0) : 0;

    if (!in_array($mime, $allowedTypes, true)
        || $width < 1
        || $height < 1
        || $width > 6000
        || $height > 6000
        || ($width * $height) > 12000000) {
        throw new InvalidArgumentException('Only valid JPG, PNG, or WebP images up to 12 megapixels are allowed.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($tmpFile);
    if (!is_string($detectedMime) || !hash_equals($mime, $detectedMime)) {
        throw new InvalidArgumentException('The uploaded photo content could not be verified.');
    }

    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        throw new RuntimeException('The server image-processing extension is required for student photos.');
    }

    $rawImage = file_get_contents($tmpFile);
    $sourceImage = is_string($rawImage) ? @imagecreatefromstring($rawImage) : false;
    if ($sourceImage === false) {
        throw new InvalidArgumentException('The uploaded photo is not a decodable image.');
    }

    // Re-encode every upload to JPEG. This strips embedded metadata and any
    // appended/polyglot payload while normalising dimensions and file type.
    $maxDimension = 1600;
    $scale = min(1, $maxDimension / max($width, $height));
    $outputWidth = max(1, (int) round($width * $scale));
    $outputHeight = max(1, (int) round($height * $scale));
    $outputImage = imagecreatetruecolor($outputWidth, $outputHeight);
    if ($outputImage === false) {
        imagedestroy($sourceImage);
        throw new RuntimeException('Unable to prepare the student photo for safe storage.');
    }

    $white = imagecolorallocate($outputImage, 255, 255, 255);
    imagefill($outputImage, 0, 0, $white);
    imagecopyresampled(
        $outputImage,
        $sourceImage,
        0,
        0,
        0,
        0,
        $outputWidth,
        $outputHeight,
        $width,
        $height
    );
    imagedestroy($sourceImage);

    $sessionStmt = $db->query(
        'SELECT id, name FROM academic_sessions WHERE is_current = 1 ORDER BY id DESC LIMIT 1'
    );
    $session = $sessionStmt->fetch(PDO::FETCH_ASSOC);
    if (!$session) {
        throw new RuntimeException('No current academic session is configured. Student photo was not saved.');
    }

    $sessionName = trim((string) ($session['name'] ?? ''));
    $sessionFolder = strtolower(trim(
        (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $sessionName),
        '-._'
    ));
    if ($sessionFolder === '') {
        $sessionFolder = 'session-' . (int) $session['id'];
    }
    $sessionFolder = substr($sessionFolder, 0, 80);

    // Keep the session name in the storage path for operational organisation,
    // but never place student records beneath the web document root.
    $storageRoot = markazStudentPhotoStorageRoot(true);
    if ($storageRoot === null) {
        throw new RuntimeException('Private student-photo storage is unavailable.');
    }
    $uploadDirectory = $storageRoot . '/' . $sessionFolder;
    if (is_link($uploadDirectory)) {
        throw new RuntimeException('The academic-session photo directory cannot be a symbolic link.');
    }
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Unable to prepare the private student photo directory.');
    }
    $resolvedUploadDirectory = realpath($uploadDirectory);
    if ($resolvedUploadDirectory === false || dirname($resolvedUploadDirectory) !== $storageRoot) {
        throw new RuntimeException('The academic-session photo directory resolved outside private storage.');
    }
    $uploadDirectory = $resolvedUploadDirectory;

    $fileName = bin2hex(random_bytes(16)) . '.jpg';
    $destination = $uploadDirectory . '/' . $fileName;
    try {
        if (!imagejpeg($outputImage, $destination, 85)) {
            throw new RuntimeException('Unable to save the processed student photo.');
        }
    } finally {
        imagedestroy($outputImage);
    }

    @chmod($destination, 0640);
    return 'private/student-photos/' . $sessionFolder . '/' . $fileName;
}

/**
 * Resolve a stored private photo identifier without allowing traversal or
 * arbitrary filesystem paths.
 */
function markazResolvePrivateStudentPhoto(string $storedPath): ?string
{
    if (!preg_match(
        '~^private/student-photos/([A-Za-z0-9._-]{1,100})/([a-f0-9]{32})\\.jpg$~D',
        $storedPath,
        $matches
    )) {
        return null;
    }

    try {
        $root = markazStudentPhotoStorageRoot(false);
    } catch (Throwable $error) {
        error_log('Private student photo storage is not ready: ' . $error->getMessage());
        return null;
    }
    if ($root === null || is_link($root . '/' . $matches[1])) {
        return null;
    }
    $directory = realpath($root . '/' . $matches[1]);
    if ($directory === false || dirname($directory) !== $root) {
        return null;
    }

    $photoPath = $directory . '/' . $matches[2] . '.jpg';
    if (is_link($photoPath)) {
        return null;
    }
    $file = realpath($photoPath);
    if ($file === false || dirname($file) !== $directory || !is_file($file) || !is_readable($file)) {
        return null;
    }

    return $file;
}


/**
 * Delete an unreferenced student photo after the database has been updated.
 * Legacy deletion is restricted to known student-photo directories beneath
 * public/; unknown historical paths are deliberately left for manual review.
 */
function markazDeleteUnreferencedStudentPhoto(PDO $db, string $storedPath): void
{
    $storedPath = trim($storedPath);
    if ($storedPath === '') {
        return;
    }

    $references = $db->prepare('SELECT COUNT(*) FROM students WHERE profile_image = ?');
    $references->execute([$storedPath]);
    if ((int) $references->fetchColumn() > 0) {
        return;
    }

    if (str_starts_with($storedPath, 'private/student-photos/')) {
        $privateFile = markazResolvePrivateStudentPhoto($storedPath);
        if ($privateFile !== null) {
            @unlink($privateFile);
        }
        return;
    }

    if (str_starts_with($storedPath, '/') || str_contains($storedPath, '..')
        || !preg_match('~^(?:images|uploads/students)/[A-Za-z0-9._/-]+$~D', $storedPath)) {
        return;
    }

    $publicRoot = realpath(dirname(__DIR__, 2) . '/public');
    $legacyFile = $publicRoot !== false
        ? realpath($publicRoot . '/' . $storedPath)
        : false;
    if ($publicRoot !== false && $legacyFile !== false
        && str_starts_with($legacyFile, $publicRoot . DIRECTORY_SEPARATOR)
        && is_file($legacyFile)) {
        @unlink($legacyFile);
    }
}
