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
expectSame('raudoh2', markazRosterArabicClassKey('R2'), 'Raudoh group');
expectSame('faslu6', markazRosterArabicClassKey('F6'), 'Faslu group');
expectSame('', markazRosterArabicClassKey('-'), 'Unassigned group');
expectSame('faslu4', markazExistingArabicClassKey('Faslu Rabia'), 'Arabic class lookup');
echo "Student roster helper tests passed.\n";
