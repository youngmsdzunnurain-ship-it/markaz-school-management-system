<?php
declare(strict_types=1);
function financePresentationCheck(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}echo "PASS: {$message}\n";}
$root=dirname(__DIR__);
$read=static fn(string $path):string=>(string)file_get_contents($root.'/'.$path);
$js=$read('public/js/finance.js');$html=$read('public/finance.html');$css=$read('public/css/finance.css');
$attendanceHtml=$read('public/teacher-attendance.html');$attendanceCss=$read('public/css/teacher-attendance.css');$api=$read('api/finance/index.php');
$attendanceApi=$read('api/attendance/teachers.php');
financePresentationCheck(str_contains($js,'const form=e.currentTarget')&&str_contains($js,'form.reset()'),'staff form captures its form before awaiting the API and resets the saved form safely');
financePresentationCheck(str_contains($js,"form.dataset.submitting==='true'")&&str_contains($js,"submitButton.disabled=true"),'staff creation prevents duplicate submissions while the request is pending');
financePresentationCheck(str_contains($js,"action:'delete_staff'")&&str_contains($api,'delete_staff'),'Finance staff register exposes a guarded delete operation');
financePresentationCheck(str_contains($api,'finance_payroll_items')&&str_contains($api,'staff_attendance')&&str_contains($api,'DELETE FROM staff_salary_profiles'),'staff deletion protects payroll and attendance history before removing unused profiles');
financePresentationCheck(str_contains($js,"<td colspan=\"9\"")&&str_contains($html,'<th>Staff member</th><th>Base salary</th>')&&str_contains($js,"return '<tr><td><b>'+esc(i.teacher_name)"),'payroll report keeps each employee on one compact row with a matching nine-column summary');
financePresentationCheck(str_contains($html,'id="payrollHistoryRows"')&&str_contains($js,'payrollHistoryRows'),'payroll history remains rendered after column grouping');
financePresentationCheck(!preg_match('/#tab-payments\\s+#paymentHistory\\s*\\{[^}]*display\\s*:\\s*grid/s',$css),'payment tbody retains native table layout instead of being converted to CSS grid');
financePresentationCheck(str_contains($attendanceHtml,'teacher-attendance-table')&&str_contains($attendanceCss,'.teacher-attendance-table thead th')&&str_contains($attendanceCss,'.teacher-attendance-table tbody tr'),'teacher attendance has explicit styled table header and row presentation');
financePresentationCheck(str_contains($attendanceCss,'.teacher-attendance-table select')&&str_contains($attendanceCss,'.teacher-attendance-table input'),'teacher attendance form controls have explicit readable styling');
financePresentationCheck(str_contains($attendanceApi,'attendanceRequireTeacherAttendanceAccess'),'teacher attendance permission enforcement remains intact');
echo "MARKAZ Finance presentation regression checks passed.\n";
