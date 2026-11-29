<?php
declare(strict_types=1);
function workspaceCheck(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}echo "PASS: {$message}\n";}
$root=dirname(__DIR__);
$dashboard=file_get_contents($root.'/public/dashboard.html');
$dashboardCss=file_get_contents($root.'/public/css/dashboard-polish-2026.css');
$finance=file_get_contents($root.'/public/finance.html');
$financeJs=file_get_contents($root.'/public/js/finance.js');
$financeCss=file_get_contents($root.'/public/css/finance.css');
$attendance=file_get_contents($root.'/public/attendance.html');
$attendanceCss=file_get_contents($root.'/public/css/attendance.css');
$online=file_get_contents($root.'/public/online-class.html');
$portal=file_get_contents($root.'/public/online-class-portal.html');
$onlineLogin=file_get_contents($root.'/public/online-class-login.html');
$home=file_get_contents($root.'/public/home.html');
$dashboardJs=file_get_contents($root.'/public/js/dashboard.js');
$payrollApi=file_get_contents($root.'/api/finance/payroll.php');
workspaceCheck(str_contains($dashboardCss,'.stats-grid .stat-card:nth-child(even)') && str_contains($dashboardCss,'border-top-color:#17643a'),'Dashboard student, class and subject cards alternate green and gold accents');
workspaceCheck(str_contains($financeCss,'.finance-overview-metrics .metric:nth-child(odd)') && str_contains($financeCss,'.finance-overview-metrics .metric:nth-child(even)'),'Finance overview cards keep alternating green and gold accents');
workspaceCheck(str_contains($finance,'id="studentFeesRegister"') && preg_match('/id="studentFeesRegister"[\\s\\S]*?<details[^>]*class="[^"]*student-fees-register-disclosure/s',$finance)===1,'The expandable register disclosure is attached to the actual Student Fees register');
workspaceCheck(str_contains($finance,'id="studentStatementDisclosure"') && str_contains($finance,'id="feeArrearsDisclosure"') && !str_contains($finance,'two-col fee-workspace-grid" aria-label="Student account reports"'),'Student statements and outstanding balances are separate full-width expandable sections');
workspaceCheck(str_contains($financeCss,'.student-fees-summary>div{border-top:4px solid') && str_contains($financeCss,'.student-fee-section{position:relative;overflow:hidden;border-top:4px solid'),'Student fee summary blocks and section selectors use green/gold top accents');
workspaceCheck(str_contains($attendanceCss,'.attendance-summary-card:nth-child(even){border-top-color:#17643a;') && str_contains($attendanceCss,'.attendance-filter-panel .section-heading::after') && str_contains($attendanceCss,'.attendance-chart-panel .section-heading::after') && str_contains($attendanceCss,'.attendance-page .section-heading::after'),'Student attendance cards and workflow headings use the matching accent treatment');
workspaceCheck(str_contains($finance,'id="menuButton"') && str_contains($finance,'id="pageTitle"') && str_contains($financeCss,'finance-menu-control'),'Finance title is aligned directly beside the sidebar menu control');
workspaceCheck(!str_contains($online,'MARKAZ Online Class') && !str_contains($portal,'MARKAZ ONLINE CLASS') && !str_contains($portal,'Online Class Student Portal') && !str_contains($onlineLogin,'Online Class Results') && !str_contains($home,'MARKAZ Online Class') && !str_contains($dashboard,'MARKAZ Online Class') && !str_contains($dashboardJs,'MARKAZ Online Class'),'Visible Online Learning naming is consistent across staff and student entry points');
workspaceCheck(!str_contains($finance,'id="calculatePayroll"') && !str_contains($finance,'id="approvePayroll"') && str_contains($finance,'Base salary') && str_contains($finance,'Time deduction') && str_contains($finance,'Actual payable'),'Payroll register shows base salary, time deduction and actual payable without calculator/approval controls');
workspaceCheck(str_contains($financeJs,"action:'calculate'") && str_contains($financeJs,'hasPaid') && str_contains($financeJs,'data-record-payroll-payment'),'Payroll recalculates from approved attendance and records salary payments directly from the register');
workspaceCheck(str_contains($payrollApi,"in_array(\$item['period_status'],['calculated','approved'],true)") && str_contains($payrollApi,"in_array(\$item['status'],['pending','approved'],true)"),'A calculated payroll can be paid directly without a separate approval stage');
echo "MARKAZ workspace consistency regression checks passed.\n";
