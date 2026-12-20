<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/student-roster-import.php';

function expectSame($expected, $actual, string $message): void {
    if ($expected !== $actual) throw new RuntimeException($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}
expectSame('ameerahsulaiman', markazRosterNameKey('Ameerah Sulaiman'), 'Normalised full name');
expectSame('ameerahsulaiman', markazRosterNameKey("AMEERAH  Sulaiman"), 'Whitespace/case normalisation');
expectSame('jss3', markazRosterConventionalClassKey('J.S.S 3'), 'JSS alias');
expectSame('basic3', markazRosterConventionalClassKey('Basic Three'), 'Basic Three alias');
expectSame('basic3', markazRosterConventionalClassKey('Basic Three (3)'), 'Basic Three numbered alias');
expectSame('nur2', markazRosterConventionalClassKey('Nursery 2'), 'Nursery 2 alias');
expectSame('prenursery', markazRosterConventionalClassKey('RRE Nursery'), 'RRE Nursery maps to Pre Nursery');
expectSame('kindergarten', markazRosterConventionalClassKey('X.G'), 'X.G maps to Kindergarten');
expectSame('raudoh2', markazRosterArabicClassKey('R2'), 'Raudoh group');
expectSame('faslu6', markazRosterArabicClassKey('F6'), 'Faslu group');
expectSame('', markazRosterArabicClassKey('-'), 'Unassigned group');
expectSame('faslu4', markazExistingArabicClassKey('Faslu Rabia'), 'Arabic class lookup');
if (markazRosterNameSimilarity('Ameerah Sulaiman', 'Ameerah Sulayman') < 90) throw new RuntimeException('Likely spelling variation should be eligible for automatic matching.');

$csv = tempnam(sys_get_temp_dir(), 'markaz-roster-');
file_put_contents($csv, "class,first_name,middle_name,last_name,gender,arabic_group\nJ.S.S 3,Ameerah,,Sulaiman,Female,F4\n");
$parsed = markazParseStudentRosterCsv($csv);
expectSame(1, count($parsed), 'CSV row count');
expectSame('faslu4', markazRosterArabicClassKey($parsed[0]['arabic_group']), 'Parsed Arabic group');
unlink($csv);

$duplicateCsv = tempnam(sys_get_temp_dir(), 'markaz-roster-');
file_put_contents($duplicateCsv, "class,first_name,last_name\nBasic 1,Ali,Yusuf\nBasic 2,Ali,Yusuf\n");
try {
    markazParseStudentRosterCsv($duplicateCsv);
    throw new RuntimeException('Duplicate CSV names should be rejected.');
} catch (InvalidArgumentException $expected) {
    if (!str_contains($expected->getMessage(), 'Duplicate student name')) throw $expected;
}
unlink($duplicateCsv);

$exact = markazRosterAutomaticMatch('ameerahsulaiman', 3, [
    ['id' => 10, 'first_name' => 'Ameerah', 'last_name' => 'Sulaiman', 'class_id' => 3],
    ['id' => 11, 'first_name' => 'Ameerah', 'last_name' => 'Sulaiman', 'class_id' => 4],
]);
expectSame(10, (int) $exact['id'], 'Exact match prefers the same class');

$fuzzy = markazRosterAutomaticMatch('ameerahsulayman', 3, [
    ['id' => 12, 'first_name' => 'Ameerah', 'last_name' => 'Sulaiman', 'class_id' => 3],
]);
expectSame(12, (int) $fuzzy['id'], 'High-confidence spelling variation auto-matches');

$uncertain = markazRosterAutomaticMatch('johnsmith', 3, [
    ['id' => 13, 'first_name' => 'Ali', 'last_name' => 'Abdullahi', 'class_id' => 3],
]);
expectSame(null, $uncertain, 'Uncertain spelling variation is not auto-matched');

$alreadyUsed = markazRosterAutomaticMatch('ameerahsulaiman', 3, [
    ['id' => 10, 'first_name' => 'Ameerah', 'last_name' => 'Sulaiman', 'class_id' => 3],
], [10 => true]);
expectSame(null, $alreadyUsed, 'A student cannot be matched twice');

echo "Student roster helper tests passed.\n";
