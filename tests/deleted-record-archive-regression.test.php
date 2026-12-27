<?php
declare(strict_types=1);

/**
 * Regression guard for safe record deletion.
 *
 * Deletion is archival: linked results, attendance, and finance history must
 * remain attached to the original record IDs.
 */
$root = dirname(__DIR__);

function archiveAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function archiveSource(string $relative): string
{
    global $root;
    $path = $root . '/' . $relative;
    if (!is_file($path)) {
        throw new RuntimeException('Missing archive implementation file: ' . $relative);
    }
    return (string) file_get_contents($path);
}

$migration = archiveSource('database/migrations/20261227_safe_record_archiving.sql');
foreach (['students', 'classes', 'arabic_classes', 'subjects'] as $table) {
    archiveAssert(
        preg_match('/ALTER TABLE\\s+`?' . preg_quote($table, '/') . '`?.*?is_deleted/s', $migration) === 1,
        'Migration must add an archive marker to ' . $table . '.'
    );
}

$deleteEndpoints = [
    'api/students/delete.php' => 'students',
    'api/classes/delete.php' => 'classes',
    'api/arabic-classes/delete.php' => 'arabic_classes',
    'api/subjects/delete.php' => 'subjects',
];
foreach ($deleteEndpoints as $file => $table) {
    $source = archiveSource($file);
    archiveAssert(
        preg_match('/UPDATE\\s+' . preg_quote($table, '/') . '\\s+SET[\\s\\S]*is_deleted\\s*=\\s*1/i', $source) === 1,
        $file . ' must archive its record instead of physically deleting it.'
    );
    archiveAssert(
        !preg_match('/\\bDELETE\\s+FROM\\b/i', $source),
        $file . ' must not physically delete linked records.'
    );
    archiveAssert(
        str_contains($source, 'requireAdmin'),
        $file . ' must enforce administrator authorization.'
    );
}

$listChecks = [
    'api/students/list.php' => 's.is_deleted = 0',
    'api/classes/list.php' => 'c.is_deleted = 0',
    'api/classes/list.php' => 'ac.is_deleted = 0',
    'api/arabic-classes/list.php' => 'is_deleted = 0',
    'api/subjects/list.php' => 'is_deleted = 0',
];
foreach ($listChecks as $file => $condition) {
    archiveAssert(
        str_contains(archiveSource($file), $condition),
        $file . ' must hide archived records from normal lists.'
    );
}

$studentUi = archiveSource('public/js/students.js');
$classUi = archiveSource('public/js/classes.js');
$subjectUi = archiveSource('public/subjects/subjects.js');
archiveAssert(str_contains($studentUi, 'data-action="delete-student"'), 'Student management must expose a delete action.');
archiveAssert(str_contains($classUi, 'delete-class-button'), 'Class management must expose a delete action.');
archiveAssert(str_contains($subjectUi, 'data-action="delete"'), 'Subject management must expose a delete action.');

echo "Safe record archive regression tests passed.\\n";
