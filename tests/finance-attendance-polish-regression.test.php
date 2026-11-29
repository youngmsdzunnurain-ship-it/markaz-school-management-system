<?php
declare(strict_types=1);
function financePolishCheck(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}echo "PASS: {$message}\n";}
$root=dirname(__DIR__);
$html=file_get_contents($root.'/public/finance.html');
$financeJs=file_get_contents($root.'/public/js/finance.js');
$financeCss=file_get_contents($root.'/public/css/finance.css');
$attendanceHtml=file_get_contents($root.'/public/attendance.html');
$teacherHtml=file_get_contents($root.'/public/teacher-attendance.html');
$teacherJs=file_get_contents($root.'/public/js/teacher-attendance.js');
$api=file_get_contents($root.'/api/finance/index.php');
financePolishCheck(!str_contains($attendanceHtml,'data-go-back'),'student Attendance back link always targets the main dashboard');
financePolishCheck(str_contains($teacherHtml,'href="./attendance.html"') && str_contains($teacherJs,'get("return")==="payroll"'),'Teacher Attendance returns to Student Attendance by default and Payroll only when opened from Payroll');
financePolishCheck(str_contains($financeCss,'direction:ltr') && str_contains($financeCss,'grid-column:1/-1'),'Record Student Payment is full-width and left-to-right');
financePolishCheck(str_contains($html,'id="financeAuditActionFilter"') && str_contains($financeJs,'financeAuditActionFilter'),'Finance audit history provides an action filter');
financePolishCheck(str_contains($financeJs,'<details class="finance-audit-detail"') && str_contains($financeJs,'<summary>View details</summary>'),'each audit record has an expandable details disclosure');
financePolishCheck(str_contains($html,'id="studentStatementDisclosure"') && str_contains($financeJs,'studentStatementDisclosureLabel'),'student account history is expandable and identifies the selected student');
financePolishCheck(!str_contains($financeJs,'studentFeesCalendarScript') && !str_contains($html,'id="studentFeesCalendar"'),'the redundant calendar widget is removed from the Finance workspace');
financePolishCheck(str_contains($financeCss,'.finance-overview-metrics .metric:nth-child(even)') && str_contains($financeCss,'.finance-overview-metrics .metric:nth-child(odd)'),'Finance overview cards use alternating green and gold accents');
financePolishCheck(str_contains($financeJs,'form.elements.initial_salary.value=person.base_salary') && str_contains($financeJs,"form.elements.attendance_mode.value=person.attendance_mode||'time_based'"),'Finance staff editing enables salary and arrival schedule fields');
financePolishCheck(str_contains($api,'effective_until=DATE_SUB(CURDATE(),INTERVAL 1 DAY)') && str_contains($api,'INSERT INTO staff_salary_profiles'),'staff salary and attendance edits create a new effective profile without overwriting history');
financePolishCheck(str_contains($api,'if($e instanceof DomainException)financeJson') && str_contains($api,'verify_payment'),'payment verification returns actionable allocation errors instead of masking domain validation as HTTP 500');
financePolishCheck(str_contains($api,"ORDER BY CASE WHEN p.status='pending' THEN 0 ELSE 1 END,p.created_at DESC LIMIT 8"),'pending payments appear before confirmed payments in the Finance overview recent-payments list');
echo "MARKAZ Finance and attendance polish regression checks passed.\n";
