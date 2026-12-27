<?php
declare(strict_types=1);

/** Static regression guard for archive semantics and management visibility. */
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
        str_contains($migration, 'ALTER TABLE ' . $table)
            && str_contains($migration, 'is_deleted TINYINT(1) NOT NULL DEFAULT 0'),
        'Migration must add an archive marker to ' . $table . '.'
    );
}

$helper = archiveSource('app/helpers/record-archive.php');
archiveAssert(str_contains($helper, 'is_deleted = 1'), 'Archive helper must mark a record deleted.');
archiveAssert(str_contains($helper, 'deleted_at = CURRENT_TIMESTAMP'), 'Archive helper must record deletion time.');
archiveAssert(str_contains($helper, 'deleted_by = :actor_id'), 'Archive helper must record the administrator.');
archiveAssert(!preg_match('/\\bDELETE\\s+FROM\\b/i', $helper), 'Archive helper must never physically delete linked records.');

foreach ([
    'api/students/delete.php',
    'api/classes/delete.php',
    'api/arabic-classes/delete.php',
    'api/subjects/delete.php',
] as $file) {
    $source = archiveSource($file);
    archiveAssert(str_contains($source, 'requireAdmin();'), $file . ' must be administrator-only.');
    archiveAssert(str_contains($source, 'markazArchiveRecord'), $file . ' must use the shared archive helper.');
}

foreach ([
    'public/api/students/delete.php',
    'public/api/classes/delete.php',
    'public/api/arabic-classes/delete.php',
    'public/api/subjects/delete.php',
] as $file) {
    archiveAssert(
        str_contains(archiveSource($file), 'require_once __DIR__'),
        $file . ' must forward the public router request to its protected API endpoint.'
    );
}

foreach ([
    ['api/students/list.php', 's.is_deleted = 0'],
    ['api/classes/list.php', 'c.is_deleted = 0'],
    ['api/classes/list.php', 'ac.is_deleted = 0'],
    ['api/arabic-classes/list.php', 'is_deleted = 0'],
    ['api/subjects/list.php', 'is_deleted = 0'],
] as [$file, $condition]) {
    archiveAssert(str_contains(archiveSource($file), $condition), $file . ' must hide archived records from normal lists.');
}

archiveAssert(str_contains(archiveSource('public/js/students.js'), 'data-action="delete-student"'), 'Student management must expose Delete.');
archiveAssert(str_contains(archiveSource('public/js/classes.js'), 'delete-class-button'), 'Class management must expose Delete.');
archiveAssert(str_contains(archiveSource('public/subjects/subjects.js'), 'data-action="delete"'), 'Subject management must expose Delete.');

echo "Safe record archive regression tests passed.\n";
