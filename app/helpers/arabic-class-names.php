<?php
declare(strict_types=1);

/**
 * Return the agreed display spelling for Arabic class names.
 * Existing class IDs and student assignments remain unchanged.
 */
function markazCanonicalArabicClassName(?string $name): string
{
    $value = trim((string) $name);
    $key = strtolower(preg_replace('/\\s+/u', ' ', $value) ?? $value);

    $names = [
        'roudoh ula' => 'Roudoh Awal',
        'roudoh awal' => 'Roudoh Awal',
        'roudoh awwal' => 'Roudoh Awal',
        'roudoh sani' => 'Roudoh Thani',
        'roudoh thani' => 'Roudoh Thani',
        'faslu ula' => 'Faslu Awal',
        'faslu awal' => 'Faslu Awal',
        'faslu sani' => 'Faslu Thani',
        'faslu thani' => 'Faslu Thani',
        'faslu salis' => 'Faslu Thalith',
        'faslu thalith' => 'Faslu Thalith',
        'faslu rabia' => 'Faslu Rabia',
        'faslu khamis' => 'Faslu khamis',
        'faslu sadis' => 'Faslu sadis',
    ];

    return $names[$key] ?? $value;
}

/**
 * Canonicalise known Arabic class labels wherever they appear in nested API data.
 * Non-class strings and all unknown class names are returned unchanged.
 */
function markazCanonicalizeArabicClassLabels(
    mixed $value,
    ?string $parentKey = null,
    bool $insideClassCollection = false
): mixed {
    if (!is_array($value)) {
        return $value;
    }

    // Preserve collection context while walking numeric array indexes.
    $isClassCollection = $insideClassCollection
        || in_array($parentKey, ['classes', 'arabic_classes'], true);
    $isClassRow = ($value['class_type'] ?? null) === 'arabic' || $isClassCollection;

    foreach ($value as $key => $item) {
        if (is_string($item) && in_array((string) $key, ['class_name', 'arabic_class_name'], true)) {
            $value[$key] = markazCanonicalArabicClassName($item);
        } elseif (is_string($item) && $key === 'name' && $isClassRow) {
            $value[$key] = markazCanonicalArabicClassName($item);
        } elseif (is_array($item)) {
            $value[$key] = markazCanonicalizeArabicClassLabels(
                $item,
                (string) $key,
                $isClassCollection
            );
        }
    }

    return $value;
}
