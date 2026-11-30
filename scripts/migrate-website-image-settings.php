<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/helpers/website-image-storage.php';
require_once __DIR__ . '/../app/helpers/website-image-catalogue.php';

$apply = in_array('--apply', $argv, true);
$projectRoot = dirname(__DIR__);
$publicRoot = realpath($projectRoot . '/public');
$manifestDirectory = $projectRoot . '/app/storage';
$manifestPath = $manifestDirectory . '/website-image-map.json';
$imageDirectory = $projectRoot . '/public/assets/images/website-managed';
$prefix = 'assets/images/website-managed/';

if ($publicRoot === false || is_link($projectRoot . '/app') || is_link($manifestDirectory)) {
    fwrite(STDERR, "The project storage paths could not be verified.\n");
    exit(1);
}
if (is_file($manifestPath)) {
    fwrite(STDERR, "A website image manifest already exists; refusing to overwrite it.\n");
    exit(1);
}

$pdo = db();
$catalogue = discoverImages($publicRoot);
$lookup = $pdo->prepare(
    'SELECT setting_value FROM markaz_app_settings WHERE setting_key = ? LIMIT 1'
);
$mappings = [];
$missing = 0;
$invalid = 0;

foreach ($catalogue as $image) {
    $key = 'website_image_map_' . hash('sha256', $image['url']);
    try {
        $lookup->execute([$key]);
        $replacement = $lookup->fetchColumn();
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1146) {
            echo "No legacy markaz_app_settings table exists; there are no database-backed website image mappings to import.\n";
            exit(0);
        }
        fwrite(STDERR, "Legacy website image settings could not be read; no manifest was written.\n");
        exit(2);
    }

    if (!is_string($replacement) || $replacement === '') {
        $missing++;
        continue;
    }

    if (!str_starts_with($replacement, $prefix)) {
        $invalid++;
        continue;
    }

    $filename = substr($replacement, strlen($prefix));
    if ($filename === '' || basename($filename) !== $filename) {
        $invalid++;
        continue;
    }
    $file = realpath($imageDirectory . '/' . $filename);
    $expectedDirectory = realpath($imageDirectory);
    if ($file === false || $expectedDirectory === false
        || dirname($file) !== $expectedDirectory || !is_file($file) || !is_readable($file)) {
        $invalid++;
        continue;
    }

    $mappings[$image['url']] = $replacement;
}

echo "Legacy website image mappings found: " . count($mappings) . "\n";
echo "No legacy mapping: {$missing}; invalid or missing replacement file: {$invalid}.\n";

if (!$apply) {
    echo "DRY RUN: no files or database records were changed. Review the counts, back up app/storage, then rerun with --apply.\n";
    exit($invalid > 0 ? 1 : 0);
}

if ($mappings) {
    writeWebsiteImageManifest($manifestPath, $mappings);
    if (readWebsiteImageManifest($manifestPath) !== $mappings) {
        @unlink($manifestPath);
        fwrite(STDERR, "Manifest read-back verification failed.\n");
        exit(1);
    }
}
echo "APPLY complete: imported " . count($mappings) . " validated website image mappings.\n";
