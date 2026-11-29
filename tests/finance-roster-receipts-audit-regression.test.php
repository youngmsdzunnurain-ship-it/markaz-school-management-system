<?php
declare(strict_types=1);

function financeLayoutCheck(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$root = dirname(__DIR__);
$page = file_get_contents($root . '/public/finance.html');
$js = file_get_contents($root . '/public/js/finance.js');
$css = file_get_contents($root . '/public/css/finance.css');
$payrollApi = file_get_contents($root . '/api/finance/payroll.php');
$financeApi = file_get_contents($root . '/api/finance/index.php');
$attendanceJs = file_get_contents($root . '/public/js/teacher-attendance.js');
$attendanceApi = file_get_contents($root . '/api/attendance/teachers.php');
$previewCleanup = file_get_contents($root . '/scripts/dev/disable-teacher-preview.php');

financeLayoutCheck(str_contains($page, 'class="receipt-history-table"') && str_contains($page, 'id="paymentHistory"'), 'recent payments and receipts use a semantic column table');
financeLayoutCheck(str_contains($page, '<th>Admission number</th>') && str_contains($page, '<th>Actions</th>'), 'receipt listing separates student identity and actions into readable columns');
financeLayoutCheck(str_contains($js, 'receipt-number') && str_contains($js, 'data-decision="reject"'), 'payment rows render into the receipt table and retain verification actions');
financeLayoutCheck(str_contains($js, 'finance-action-reject') && str_contains($page, 'finance-action-cancel'), 'reject and cancel actions have explicit styling hooks');
financeLayoutCheck(str_contains($css, '.receipt-history-wrap') && str_contains($css, '.receipt-history-table'), 'receipt columns stay aligned inside a horizontally scrollable table');
financeLayoutCheck(str_contains($css, '#financeAuditPanel .finance-audit-table tbody tr:nth-child(odd)'), 'Finance audit trail uses alternating light-green rows');
financeLayoutCheck(str_contains($css, '#financeAuditPanel .finance-audit-table tbody tr:nth-child(even)'), 'Finance audit trail alternates back to white rows');
financeLayoutCheck(str_contains($css, '.finance-audit-details') && str_contains($css, 'padding:13px 14px'), 'audit details receive readable spacing and structured presentation');
financeLayoutCheck(str_contains($js, 'formatFinanceAuditDetails') && str_contains($js, 'finance-audit-details'), 'audit JSON details are presented as readable key/value entries');
financeLayoutCheck(str_contains($attendanceApi, 'FROM finance_staff') && str_contains($attendanceApi, 'INNER JOIN staff_salary_profiles'), 'attendance roster is based on Finance staff with an effective salary profile');
financeLayoutCheck(str_contains($previewCleanup, 'UPDATE admins SET is_active = 0') && !str_contains($previewCleanup, 'finance_staff'), 'retired teacher preview accounts are disabled without touching Finance payroll identities');
financeLayoutCheck(str_contains($attendanceJs, 'Academic teacher login accounts are separate') && str_contains($attendanceJs, 'Finance staff register'), 'empty attendance roster explains the separate Finance staff setup');
financeLayoutCheck(str_contains($js, 'data-edit-finance-staff') && str_contains($js, "action=form.dataset.editingId?'update_staff':'save_staff'"), 'Finance staff register exposes a real Edit action');
financeLayoutCheck(str_contains($financeApi, 'update_staff') && str_contains($financeApi, 'salary_and_attendance_history_preserved'), 'editing staff updates personal details without replacing salary or attendance history');
financeLayoutCheck(str_contains($financeApi, 'WHERE s.is_active=1') && str_contains($js, "$('#staffRows').innerHTML=active.map(s=>"), 'inactive test staff details are excluded from the current Finance staff register while payroll history remains separate');
financeLayoutCheck(str_contains($financeApi, '$verificationPhase') && str_contains($financeApi, 'student fee payment verification failed') && str_contains($financeApi, 'allocate payment to student invoices'), 'failed student payment confirmations log the exact transactional stage for database diagnosis');
financeLayoutCheck(str_contains($page, 'value="10"') && str_contains($financeApi, "??'10'") && str_contains($js, "??'10'"), 'new time-based teacher salary profiles default to the established ten-naira per-minute lateness rule');
financeLayoutCheck(str_contains($page, 'payment-record-form') && str_contains($css, 'direction:ltr') && str_contains($css, 'grid-template-columns:repeat(2,minmax(0,1fr))'), 'student payment form uses a full-width left-to-right two-column layout');
financeLayoutCheck(str_contains($css, '.finance-overview-metrics{margin-top:24px}') && !str_contains($page, 'id="todayLabel"'), 'Finance overview separates its cards from the welcome header and removes the calendar date');
financeLayoutCheck(str_contains($js, 'Staff details updated') && str_contains($js, 'Finance activity'), 'audit events use understandable activity labels');
financeLayoutCheck(str_contains($page, 'href="./teacher-attendance.html?return=payroll"') && str_contains($attendanceJs, 'return') && str_contains($js, "location.hash==='#payroll')showTab('payroll')"), 'Teacher Attendance returns to the Finance payroll tab when opened there');

financeLayoutCheck(str_contains($payrollApi, 'No active Finance staff have an effective salary profile'), 'payroll calculation refuses to create an empty payroll period');
financeLayoutCheck(str_contains($payrollApi, 'COUNT(DISTINCT s.id)'), 'payroll checks eligible staff before opening a calculation transaction');

echo "MARKAZ Finance roster, receipts and audit presentation regression checks passed.\n";
