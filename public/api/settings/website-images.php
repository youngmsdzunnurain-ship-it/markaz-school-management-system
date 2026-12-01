<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ob_start();

require_once __DIR__ . '/../../../app/config/app.php';
require_once __DIR__ . '/../../../app/middleware/auth.php';
require_once __DIR__ . '/../../../app/helpers/activity-log.php';

header('Content-Type: application/json; charset=utf-8');

$publicRoot = dirname(__DIR__, 2);
$imageDirectory = $publicRoot . '/assets/images/website-managed';
$imageUrlPrefix = 'assets/images/website-managed/';
$maxBytes = 8 * 1024 * 1024;

function respond(array $data, int $status = 200): never
{
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

require_once dirname(__DIR__, 3) . '/app/helpers/website-image-catalogue.php';

try {
    require_once dirname(__DIR__, 3) . '/app/helpers/website-image-storage.php';

    $projectRoot = dirname(__DIR__, 3);
    $appDirectory = $projectRoot . '/app';
    $manifestDirectory = $appDirectory . '/storage';
    if (is_link($appDirectory) || is_link($manifestDirectory) || is_link($manifestDirectory . '/website-image-map.json')) {
        throw new RuntimeException('The website image manifest directory cannot be a symbolic link.');
    }
    $realProjectRoot = realpath($projectRoot);
    $realAppDirectory = realpath($appDirectory);
    if ($realProjectRoot === false || $realAppDirectory !== $realProjectRoot . '/app') {
        throw new RuntimeException('The application storage location could not be verified.');
    }
    $manifestPath = $manifestDirectory . '/website-image-map.json';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    // Public catalogue reads are read-only. Import older database-backed
    // replacements once with scripts/migrate-website-image-settings.php.
    $loadMappings = static function (array $catalogue) use ($manifestPath): array {
        if (is_file($manifestPath)) {
            return readWebsiteImageManifest($manifestPath);
        }
        return [];
    };

    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        respond(['success' => false, 'message' => 'Method not allowed.'], 405);
    }

    // PHP discards both $_POST and $_FILES when post_max_size is exceeded.
    // Detect that case explicitly instead of silently falling through to the
    // legacy single-image action with an empty source.
    if ($method === 'POST' &&
        (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 &&
        empty($_POST) && empty($_FILES)) {
        respond([
            'success' => false,
            'message' => 'The upload request exceeded the server request-size limit. Try a smaller image or fewer images in one save.'
        ], 413);
    }

    if ($method === 'GET') {
        $images = discoverImages($publicRoot);
        $mappings = $loadMappings($images);
        foreach ($images as &$image) {
            $replacement = $mappings[$image['url']] ?? null;
            if (is_string($replacement)) {
                $relativePath = ltrim($replacement, '/');
                $filename = str_starts_with($relativePath, $imageUrlPrefix)
                    ? substr($relativePath, strlen($imageUrlPrefix))
                    : '';
                $candidate = $filename !== '' && basename($filename) === $filename
                    ? $imageDirectory . '/' . $filename
                    : '';
                $resolved = $candidate !== '' ? realpath($candidate) : false;
                $expectedDirectory = realpath($imageDirectory);
                $realPublicRoot = realpath($publicRoot);
                $expectedManagedDirectory = $realPublicRoot !== false
                    ? $realPublicRoot . '/assets/images/website-managed'
                    : '';
                if ($resolved === false || $expectedDirectory === false
                    || $expectedDirectory !== $expectedManagedDirectory
                    || dirname($resolved) !== $expectedDirectory ||
                    !is_file($resolved) || !is_readable($resolved)) {
                    $replacement = null;
                }
            }
            $image['replacement'] = $replacement;
        }
        unset($image);
        respond(['success' => true, 'images' => $images, 'count' => count($images)]);
    }

    // Only changes require the Senior Admin session. Public pages also use
    // this read-only endpoint to apply saved replacements to visitor images.
    requireSeniorAdmin();

    $catalogue = discoverImages($publicRoot);
    $allowed = [];
    foreach ($catalogue as $item) $allowed[$item['url']] = $item['url'];
    $action = (string) ($_POST['action'] ?? 'replace');
    $mappings = $loadMappings($catalogue);

    if ($action === 'batch-replace') {
        $sources = $_POST['sources'] ?? [];
        $uploads = $_FILES['images'] ?? null;
        $uploadCount = $uploads && isset($uploads['name']) && is_array($uploads['name'])
            ? count($uploads['name'])
            : 0;
        if (!is_array($sources) || count($sources) < 1 || count($sources) > 30 || count($sources) !== $uploadCount) {
            respond(['success' => false, 'message' => 'Select at least one image and choose its replacement file before saving.'], 422);
        }

        $prepared = [];
        $seen = [];
        foreach (array_values($sources) as $index => $source) {
            if (!is_string($source) || !isset($allowed[$source]) || isset($seen[$source])) {
                respond(['success' => false, 'message' => 'An image reference is invalid or duplicated. Refresh and try again.'], 422);
            }
            $seen[$source] = true;
            $prepared[] = ['source' => $source, 'upload' => [
                'error' => $uploads['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'tmp_name' => $uploads['tmp_name'][$index] ?? '',
                'size' => $uploads['size'][$index] ?? 0
            ]];
        }

        $imageDirectory = markazEnsureWebsiteImageDirectory($publicRoot);
        $createdFiles = [];
        $nextMappings = $mappings;
        try {
            foreach ($prepared as &$item) {
                $filename = storeWebsiteImageUpload($item['upload'], $imageDirectory, $maxBytes);
                $destination = $imageDirectory . '/' . $filename;
                $createdFiles[] = $destination;
                $item['replacement'] = $imageUrlPrefix . $filename;
                $nextMappings[$item['source']] = $item['replacement'];
            }
            unset($item);

            writeWebsiteImageManifest($manifestPath, $nextMappings);
            $verifiedMappings = readWebsiteImageManifest($manifestPath);
            $savedImages = [];
            foreach ($prepared as $item) {
                if (($verifiedMappings[$item['source']] ?? null) !== $item['replacement']) {
                    throw new RuntimeException('The saved image mapping could not be verified after writing.');
                }
                $savedImages[] = ['source' => $item['source'], 'replacement' => $item['replacement']];
            }
        } catch (InvalidArgumentException $error) {
            foreach ($createdFiles as $createdFile) @unlink($createdFile);
            respond(['success' => false, 'message' => $error->getMessage()], 422);
        } catch (Throwable $error) {
            foreach ($createdFiles as $createdFile) @unlink($createdFile);
            throw $error;
        }

        try {
            markazRecordActivitySafely(
                db(),
                (int) ($_SESSION['admin_id'] ?? 0),
                currentAdminRole(),
                'website_images_batch_replaced',
                'website_image_catalogue',
                null,
                ['replacement_count' => count($savedImages)]
            );
        } catch (Throwable $auditError) {
            error_log('Website image activity audit failed: ' . $auditError->getMessage());
        }

        respond([
            'success' => true,
            'message' => 'Image replacements were saved and verified.',
            'saved' => count($savedImages),
            'saved_images' => $savedImages
        ]);
    }

    $source = (string) ($_POST['source'] ?? '');
    if (!isset($allowed[$source])) {
        respond(['success' => false, 'message' => 'That image is not in the active website catalogue. Refresh and try again.'], 422);
    }

    if ($action === 'reset') {
        unset($mappings[$source]);
        writeWebsiteImageManifest($manifestPath, $mappings);
        try {
            markazRecordActivitySafely(
                db(),
                (int) ($_SESSION['admin_id'] ?? 0),
                currentAdminRole(),
                'website_image_replacement_reset',
                'website_image_catalogue',
                null,
                ['source_hash' => hash('sha256', $source)]
            );
        } catch (Throwable $auditError) {
            error_log('Website image activity audit failed: ' . $auditError->getMessage());
        }
        respond(['success' => true, 'message' => 'Original image restored.']);
    }

    if ($action !== 'replace') {
        respond(['success' => false, 'message' => 'Unknown action.'], 422);
    }
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        respond(['success' => false, 'message' => 'Choose an image to upload.'], 422);
    }

    $file = $_FILES['image'];
    $imageDirectory = markazEnsureWebsiteImageDirectory($publicRoot);
    try {
        $filename = storeWebsiteImageUpload($file, $imageDirectory, $maxBytes);
    } catch (InvalidArgumentException $error) {
        respond(['success' => false, 'message' => $error->getMessage()], 422);
    }
    $destination = $imageDirectory . '/' . $filename;
    $replacementUrl = $imageUrlPrefix . $filename;
    $mappings[$source] = $replacementUrl;
    try {
        writeWebsiteImageManifest($manifestPath, $mappings);
        $verified = readWebsiteImageManifest($manifestPath);
        if (($verified[$source] ?? null) !== $replacementUrl) {
            throw new RuntimeException('The saved image mapping could not be verified after writing.');
        }
    } catch (Throwable $error) {
        @unlink($destination);
        throw $error;
    }
    try {
        markazRecordActivitySafely(
            db(),
            (int) ($_SESSION['admin_id'] ?? 0),
            currentAdminRole(),
            'website_image_replacement_saved',
            'website_image_catalogue',
            null,
            ['source_hash' => hash('sha256', $source)]
        );
    } catch (Throwable $auditError) {
        error_log('Website image activity audit failed: ' . $auditError->getMessage());
    }
    respond(['success' => true, 'message' => 'Image replacement saved.', 'source' => $source, 'replacement' => $replacementUrl]);
} catch (Throwable $error) {
    error_log('Website image settings: ' . $error->getMessage());
    respond(['success' => false, 'message' => 'The image settings request failed. Check the PHP error log.'], 500);
}
