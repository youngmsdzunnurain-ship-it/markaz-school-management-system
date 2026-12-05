<?php
declare(strict_types=1);

/**
 * Ensure the public website image destination is a real directory contained
 * beneath the configured public document root (never a symlink escape).
 */
function markazEnsureWebsiteImageDirectory(string $publicRoot): string
{
    $root = realpath($publicRoot);
    if ($root === false || !is_dir($root)) {
        throw new RuntimeException('The public document root could not be verified.');
    }

    $directory = $root;
    foreach (['assets', 'images', 'website-managed'] as $segment) {
        $directory .= DIRECTORY_SEPARATOR . $segment;
        if (is_link($directory)) {
            throw new RuntimeException('The managed website image directory cannot be a symbolic link.');
        }
        if (!is_dir($directory) && !mkdir($directory, 0755) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the managed website image directory.');
        }
    }

    $resolved = realpath($directory);
    if ($resolved === false || !str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('The managed website image directory is outside the public document root.');
    }

    @chmod($resolved, 0755);
    return $resolved;
}

/**
 * Validate and re-encode an uploaded public website image before publishing it.
 * Its original format and transparency are preserved; metadata and appended
 * payloads are discarded by decoding and encoding a fresh image.
 */
function storeWebsiteImageUpload(array $upload, string $imageDirectory, int $maxBytes): string
{
    $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    $temporaryUpload = (string) ($upload['tmp_name'] ?? '');
    $size = (int) ($upload['size'] ?? 0);
    $actualSize = $temporaryUpload !== '' ? @filesize($temporaryUpload) : false;
    if ($error !== UPLOAD_ERR_OK || $temporaryUpload === '' || !is_uploaded_file($temporaryUpload)) {
        throw new InvalidArgumentException('The selected image upload could not be verified.');
    }
    if ($size < 1 || $size > $maxBytes || $actualSize === false || $actualSize < 1 || $actualSize > $maxBytes) {
        throw new InvalidArgumentException('Each image must be greater than 0 bytes and no larger than 8 MB.');
    }

    $imageInfo = @getimagesize($temporaryUpload);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = is_array($imageInfo) ? (string) ($imageInfo['mime'] ?? '') : '';
    $width = is_array($imageInfo) ? (int) ($imageInfo[0] ?? 0) : 0;
    $height = is_array($imageInfo) ? (int) ($imageInfo[1] ?? 0) : 0;
    if (!isset($allowed[$mime]) || $width < 1 || $height < 1
        || $width > 6000 || $height > 6000 || ($width * $height) > 12000000) {
        throw new InvalidArgumentException('Use a valid JPG, PNG, or WebP image up to 12 megapixels.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($temporaryUpload);
    if (!is_string($detectedMime) || !hash_equals($mime, $detectedMime)) {
        throw new InvalidArgumentException('The uploaded image content could not be verified.');
    }

    if (!function_exists('imagecreatefromstring')) {
        throw new RuntimeException('The PHP GD extension is required for website image uploads.');
    }
    $bytes = @file_get_contents($temporaryUpload);
    $image = is_string($bytes) ? @imagecreatefromstring($bytes) : false;
    if ($image === false) {
        throw new InvalidArgumentException('The uploaded file is not a decodable image.');
    }

    $temporaryOutput = tempnam($imageDirectory, '.mkls-image-');
    if ($temporaryOutput === false || dirname($temporaryOutput) !== $imageDirectory) {
        if (is_string($temporaryOutput) && is_file($temporaryOutput)) @unlink($temporaryOutput);
        imagedestroy($image);
        throw new RuntimeException('Could not create a temporary website image file.');
    }

    $destination = '';
    try {
        if ($mime === 'image/jpeg') {
            $encoded = imagejpeg($image, $temporaryOutput, 88);
        } elseif ($mime === 'image/png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $encoded = imagepng($image, $temporaryOutput, 6);
        } else {
            if (!function_exists('imagewebp')) {
                throw new RuntimeException('This PHP GD build does not support WebP uploads.');
            }
            imagesavealpha($image, true);
            $encoded = imagewebp($image, $temporaryOutput, 85);
        }

        $outputSize = is_file($temporaryOutput) ? (int) filesize($temporaryOutput) : 0;
        if (!$encoded || $outputSize < 1 || $outputSize > $maxBytes) {
            throw new RuntimeException('The processed website image could not be safely stored within the size limit.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        $destination = $imageDirectory . DIRECTORY_SEPARATOR . $filename;
        if (!rename($temporaryOutput, $destination)) {
            throw new RuntimeException('Could not publish the processed website image.');
        }
        @chmod($destination, 0644);
        return $filename;
    } finally {
        imagedestroy($image);
        if (is_file($temporaryOutput)) @unlink($temporaryOutput);
        if ($destination !== '' && is_file($destination) && !is_readable($destination)) {
            @unlink($destination);
        }
    }
}

/**
 * Read website image replacements from a persistent JSON manifest.
 * Invalid or missing manifests safely behave as an empty mapping.
 */
function readWebsiteImageManifest(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }

    $contents = file_get_contents($path);
    if (!is_string($contents) || $contents === '') {
        return [];
    }

    $decoded = json_decode($contents, true);
    if (!is_array($decoded)) {
        return [];
    }

    $mappings = [];
    foreach ($decoded as $source => $replacement) {
        if (is_string($source) && $source !== '' &&
            is_string($replacement) && $replacement !== '') {
            $mappings[$source] = $replacement;
        }
    }

    return $mappings;
}

/**
 * Atomically replace the full website image mapping manifest.
 * Use an atomic directory lock rather than flock/LOCK_EX: Android shared
 * storage used by Termux does not reliably support PHP file locking.
 */
function writeWebsiteImageManifest(string $path, array $mappings): void
{
    $directory = dirname($path);
    if (is_link($directory)) {
        throw new RuntimeException('The website image settings directory cannot be a symbolic link.');
    }
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the website image settings directory.');
    }

    $lockDirectory = $path . '.lock';
    $locked = false;
    $deadline = microtime(true) + 2.0;
    do {
        if (@mkdir($lockDirectory, 0700)) {
            $locked = true;
            break;
        }
        $lockTime = @filemtime($lockDirectory);
        if (is_dir($lockDirectory) && $lockTime !== false && $lockTime < time() - 30) {
            @rmdir($lockDirectory);
        }
        usleep(20000);
    } while (microtime(true) < $deadline);

    if (!$locked) {
        throw new RuntimeException('Website image settings are being updated by another request. Please retry.');
    }

    $temporary = '';
    try {
        $json = json_encode($mappings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new RuntimeException('Could not encode website image settings.');
        }

        $temporary = tempnam($directory, '.mkls-manifest-');
        if ($temporary === false || dirname($temporary) !== $directory) {
            throw new RuntimeException('Could not create a temporary website image manifest.');
        }
        $written = file_put_contents($temporary, $json);
        if ($written !== strlen($json)) {
            throw new RuntimeException('Could not write website image settings.');
        }
        @chmod($temporary, 0640);
        if (!rename($temporary, $path)) {
            throw new RuntimeException('Could not publish website image settings.');
        }
        @chmod($path, 0640);
    } finally {
        if (is_string($temporary) && is_file($temporary)) @unlink($temporary);
        @rmdir($lockDirectory);
    }
}
