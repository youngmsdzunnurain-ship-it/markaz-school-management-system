<?php

declare(strict_types=1);

/**
 * Stores student photos in a directory for the active academic session.
 * Returned paths are relative to the public document root and safe to persist
 * in students.profile_image.
 */
function markazStoreStudentPhoto(PDO $db, array $upload): string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Student photo upload failed.');
    }

    $tmpFile = (string) ($upload['tmp_name'] ?? '');
    $size = (int) ($upload['size'] ?? 0);
    if ($tmpFile === '' || $size < 1 || $size > 3 * 1024 * 1024 || !is_uploaded_file($tmpFile)) {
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

    $relativeDirectory = 'images/' . $sessionFolder;
    $publicRoot = dirname(__DIR__, 2) . '/public';
    $uploadDirectory = $publicRoot . '/' . $relativeDirectory;

    if (
        !is_dir($uploadDirectory)
        && !mkdir($uploadDirectory, 0755, true)
        && !is_dir($uploadDirectory)
    ) {
        throw new RuntimeException('Unable to prepare the academic-session photo directory.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.jpg';
    $destination = $uploadDirectory . '/' . $fileName;
    try {
        if (!imagejpeg($outputImage, $destination, 85)) {
            throw new RuntimeException('Unable to save the processed student photo.');
        }
    } finally {
        imagedestroy($outputImage);
    }

    @chmod($destination, 0644);
    return $relativeDirectory . '/' . $fileName;
}
