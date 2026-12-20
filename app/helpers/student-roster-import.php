<?php
declare(strict_types=1);

/** Stable name key for matching official roster entries to existing students. */
function markazRosterNameKey(string $name): string
{
    $name = strtolower(trim($name));
    $name = str_replace(["’", "'", "‘"], '', $name);
    $name = preg_replace('/[^\p{L}\p{N}]+/u', '', $name) ?? '';
    return $name;
}

/** Convert the school's roster labels into the application's class labels. */
function markazRosterConventionalClassKey(string $name): string
{
    $key = markazRosterNameKey($name);
    $aliases = [
        'jss1' => 'jss1', 'jss3' => 'jss3',
        'basic1' => 'basic1', 'basic2' => 'basic2',
        'basicthree' => 'basic3', 'basicthree3' => 'basic3', 'basic3' => 'basic3',
        'basicfour' => 'basic4', 'basicfour4' => 'basic4', 'basic4' => 'basic4',
        'basicfive' => 'basic5', 'basicfive5' => 'basic5', 'basic5' => 'basic5',
        'nur2' => 'nur2', 'nursery2' => 'nur2', 'rrenur' => 'prenursery', 'rrenursery' => 'prenursery', 'prenursery' => 'prenursery', 'xg' => 'kindergarten', 'kg' => 'kindergarten', 'kindergarten' => 'kindergarten',
    ];
    return $aliases[$key] ?? $key;
}

/** Match R1/R2/F1-F6 to the existing Arabic class records by their names. */
function markazRosterArabicClassKey(string $name): string
{
    $value = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($name)) ?? '');
    if (preg_match('/^R([12])$/', $value, $m)) {
        return 'raudoh' . $m[1];
    }
    if (preg_match('/^F([1-6])$/', $value, $m)) {
        return 'faslu' . $m[1];
    }
    if ($value === '' || $value === '-') {
        return '';
    }
    return '';
}

/** Recognise the existing class table's common Arabic spellings. */
function markazExistingArabicClassKey(string $name): string
{
    $key = markazRosterNameKey($name);
    if (str_contains($key, 'roudoh') || str_contains($key, 'roudah') || str_contains($key, 'raudoh') || str_contains($key, 'raudah')) {
        if (str_contains($key, 'ula') || str_contains($key, 'awwal') || preg_match('/1$/', $key)) return 'raudoh1';
        if (str_contains($key, 'sani') || str_contains($key, 'thani') || preg_match('/2$/', $key)) return 'raudoh2';
    }
    if (str_contains($key, 'faslu')) {
        $words = [
            1 => ['awal', 'awwal', 'ula', 'first', '1'],
            2 => ['sani', 'thani', 'second', '2'],
            3 => ['thalith', 'thalis', 'salis', 'third', '3'],
            4 => ['rabi', 'rabia', 'robi', 'fourth', '4'],
            5 => ['khamis', 'fifth', '5'],
            6 => ['sadis', 'sixth', '6'],
        ];
        foreach ($words as $number => $tokens) {
            foreach ($tokens as $token) {
                if (str_contains($key, $token)) return 'faslu' . $number;
            }
        }
    }
    return '';
}

/** Parse a CSV upload. Required headers: class,first_name,last_name; other columns optional. */
function markazParseStudentRosterCsv(string $path): array
{
    $handle = fopen($path, 'rb');
    if (!$handle) throw new RuntimeException('Unable to read the uploaded CSV file.');
    $headers = fgetcsv($handle, null, ',', '"', '');
    if (!is_array($headers)) { fclose($handle); throw new InvalidArgumentException('The CSV file is empty.'); }
    $headers = array_map(static function ($value): string {
        $value = trim((string) $value);
        return strtolower(preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value);
    }, $headers);
    foreach (['class', 'first_name', 'last_name'] as $required) {
        if (!in_array($required, $headers, true)) {
            fclose($handle);
            throw new InvalidArgumentException('Missing required CSV column: ' . $required);
        }
    }
    $rows = [];
    $line = 1;
    while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
        $line++;
        if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) continue;
        $row = [];
        foreach ($headers as $index => $header) $row[$header] = trim((string) ($values[$index] ?? ''));
        $row['line'] = $line;
        $row['first_name'] = trim($row['first_name'] ?? '');
        $row['middle_name'] = trim($row['middle_name'] ?? '');
        $row['last_name'] = trim($row['last_name'] ?? '');
        $row['class'] = trim($row['class'] ?? '');
        $row['gender'] = trim($row['gender'] ?? '');
        $row['arabic_group'] = trim($row['arabic_group'] ?? '');
        if ($row['first_name'] === '' || $row['last_name'] === '' || $row['class'] === '') {
            fclose($handle);
            throw new InvalidArgumentException('CSV line ' . $line . ' needs first name, last name and conventional class.');
        }
        if ($row['gender'] !== '' && !in_array($row['gender'], ['Male', 'Female'], true)) {
            fclose($handle);
            throw new InvalidArgumentException('CSV line ' . $line . ' has invalid gender. Use Male, Female, or blank.');
        }
        if ($row['arabic_group'] !== '' && $row['arabic_group'] !== '-' && markazRosterArabicClassKey($row['arabic_group']) === '') {
            fclose($handle);
            throw new InvalidArgumentException('CSV line ' . $line . ' has an invalid Arabic group. Use R1, R2, F1-F6, or -.');
        }
        $row['name_key'] = markazRosterNameKey(implode(' ', array_filter([$row['first_name'], $row['middle_name'], $row['last_name']])));
        $rows[] = $row;
    }
    fclose($handle);
    if (!$rows) throw new InvalidArgumentException('The CSV contains no student rows.');
    $seen = [];
    foreach ($rows as $row) {
        if (isset($seen[$row['name_key']])) {
            throw new InvalidArgumentException('Duplicate student name in CSV on lines ' . $seen[$row['name_key']] . ' and ' . $row['line'] . '.');
        }
        $seen[$row['name_key']] = $row['line'];
    }
    return $rows;
}

/** Similarity percentage used only to suggest possible duplicate records for review. */
function markazRosterNameSimilarity(string $left, string $right): float
{
    $left = markazRosterNameKey($left);
    $right = markazRosterNameKey($right);
    if ($left === '' || $right === '') return 0.0;
    similar_text($left, $right, $percentage);
    return (float) $percentage;
}

/**
 * Select a safe automatic match so staff do not have to review names one by one.
 * Exact matches win; spelling variants require >=88% similarity and an 8-point
 * lead over the next candidate. A student can only be selected once per import.
 */
function markazRosterAutomaticMatch(string $nameKey, int $targetClassId, array $existing, array $usedStudentIds = []): ?array
{
    $scored = [];
    foreach ($existing as $student) {
        $id = (int) ($student['id'] ?? 0);
        if ($id < 1 || isset($usedStudentIds[$id])) continue;
        $fullName = implode(' ', array_filter([
            $student['first_name'] ?? '',
            $student['middle_name'] ?? '',
            $student['last_name'] ?? '',
        ]));
        $score = markazRosterNameSimilarity($nameKey, $fullName);
        if ($score > 0) {
            $student['_roster_match_score'] = $score;
            $scored[] = $student;
        }
    }

    $exact = array_values(array_filter($scored, static fn (array $student): bool => $student['_roster_match_score'] >= 99.99));
    if ($exact) {
        $sameClass = array_values(array_filter($exact, static fn (array $student): bool => (int) ($student['class_id'] ?? 0) === $targetClassId));
        $pool = $sameClass ?: $exact;
        return count($pool) === 1 ? $pool[0] : null;
    }

    $likely = array_values(array_filter($scored, static fn (array $student): bool => $student['_roster_match_score'] >= 88.0));
    usort($likely, static fn (array $a, array $b): int => $b['_roster_match_score'] <=> $a['_roster_match_score']);
    if (!$likely) return null;
    $best = $likely[0];
    $runnerUp = (float) ($likely[1]['_roster_match_score'] ?? 0);
    if ($runnerUp > 0 && ((float) $best['_roster_match_score'] - $runnerUp) < 8.0) return null;
    return $best;
}
