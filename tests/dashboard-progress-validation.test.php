<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/dashboard/_progress.php';

function dashboardCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$rows = [
    ['expected_subjects' => 2, 'completed_subjects' => 2, 'started_subjects' => 2],
    ['expected_subjects' => 2, 'completed_subjects' => 1, 'started_subjects' => 2],
    ['expected_subjects' => 2, 'completed_subjects' => 0, 'started_subjects' => 0],
    ['expected_subjects' => 0, 'completed_subjects' => 0, 'started_subjects' => 0],
];
$summary = dashboardSummariseStudentProgress($rows);

dashboardCheck($summary['students'] === 4, 'preserves the full active class roster count');
dashboardCheck($summary['complete_students'] === 1, 'only students with every required subject fully scored are complete');
dashboardCheck($summary['incomplete_students'] === 1, 'partially entered students are in progress');
dashboardCheck($summary['no_result_students'] === 1, 'only eligible students with no scores are marked Not Started');
dashboardCheck($summary['unassigned_students'] === 1, 'students without required subject assignments are counted separately');
dashboardCheck($summary['expected_entries'] === 6, 'expected entries use required subject assignments only');
dashboardCheck($summary['completed_entries'] === 3, 'completed entries require CA1, CA2 and Exam');
dashboardCheck($summary['started_entries'] === 4, 'partially entered score rows count as started, not complete');
dashboardCheck($summary['completion_percentage'] === 50.0, 'entry completion remains completed subject entries divided by expected entries');
dashboardCheck($summary['student_completion_percentage'] === 25.0, 'student completion is fully completed students divided by the full active roster, including unassigned students');

$screenSummary = dashboardSummariseStudentProgress(array_merge(
    array_fill(0, 181, ['expected_subjects' => 1, 'completed_subjects' => 1, 'started_subjects' => 1]),
    [['expected_subjects' => 1, 'completed_subjects' => 0, 'started_subjects' => 1]],
    array_fill(0, 12, ['expected_subjects' => 1, 'completed_subjects' => 0, 'started_subjects' => 0])
));
dashboardCheck($screenSummary['complete_students'] === 181, 'screenshot scenario counts 181 fully completed students');
dashboardCheck($screenSummary['incomplete_students'] === 1, 'screenshot scenario counts one student in progress');
dashboardCheck($screenSummary['no_result_students'] === 12, 'screenshot scenario counts 12 students not started');
dashboardCheck($screenSummary['student_completion_percentage'] === 93.3, 'screenshot scenario reports 93.30 percent student completion, not 59 percent entry completion');

echo "Dashboard progress tests passed (13 checks).\n";
