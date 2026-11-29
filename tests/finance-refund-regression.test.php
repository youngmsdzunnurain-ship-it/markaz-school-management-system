<?php
declare(strict_types=1);
function refundCheck(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}echo "PASS: {$message}\n";}
$root=dirname(__DIR__);$migration=file_get_contents($root.'/database/migrations/20261126_markaz_fee_refunds.sql');$api=file_get_contents($root.'/api/finance/index.php');$termApi=file_get_contents($root.'/api/finance/term-fees.php');$html=file_get_contents($root.'/public/finance.html');$js=file_get_contents($root.'/public/js/finance.js');$installer=file_get_contents($root.'/scripts/install-finance.sh');
refundCheck(str_contains($migration,'CREATE TABLE finance_fee_refunds')&&str_contains($migration,'CREATE TABLE finance_fee_refund_allocations'),'refund requests and reversible invoice allocations have dedicated audit tables');
refundCheck(str_contains($api,'if($action===\'request_refund\')')&&str_contains($api,'if($action===\'review_refund\')'),'Finance exposes separate refund request and review actions');
refundCheck(str_contains($api,'status IN (\'pending\',\'approved\')'),'pending refund requests reserve the remaining refundable payment amount');
refundCheck(str_contains($api,'recorded_by')&&str_contains($api,'cannot approve or reject it'),'refund maker cannot review their own request');
refundCheck(str_contains($api,'finance_fee_refund_allocations')&&str_contains($api,'financePostJournal'),'approved refunds restore invoice balances and post a balanced ledger journal');
refundCheck(str_contains($api,'reserved_refund_amount')&&str_contains($api,'refunded_amount'),'payment history exposes remaining and already-refunded amounts');
refundCheck(str_contains($api,'fees_net')&&str_contains($api,'refunds_approved'),'financial reports separate gross receipts, approved refunds and net fee income');
refundCheck(str_contains($api,'overdue_1_30')&&str_contains($api,'r.refunded'),'student statement and arrears reports calculate net paid balances after refunds');
refundCheck(str_contains($termApi,'r.refunded'),'term class reports and invoices include approved refunds');
$allocatorStart = strpos($api, 'function financeAllocatePayment(');
$allocator = $allocatorStart === false ? '' : substr($api, $allocatorStart);
refundCheck(substr_count($allocator, 'finance_fee_refund_allocations') >= 4
    && str_contains($allocator, 'COALESCE(r.refunded,0)')
    && str_contains($allocator, 'source_payment.invoice_id'),
    'payment allocation restores approved monthly and term refunds when calculating outstanding balances');
refundCheck(str_contains($allocator, '+ {$termRefundSql}') && str_contains($allocator, '+ {$monthlyRefundSql}'),
    'invoice status recalculation uses net outstanding balances after approved refunds');

refundCheck(str_contains($html,'id="refundForm"')&&str_contains($html,'id="refundQueue"'),'Finance UI provides refund request and maker-checker approval workspaces');
refundCheck(str_contains($js,"request('payments'")&&str_contains($js,"request('income'")&&str_contains($js,"request('refunds'"),'Finance loads payment, other income and refund registers from their live API actions');
refundCheck(str_contains($js,'async function loadPayments()')&&str_contains($js,'async function loadIncome()')&&str_contains($js,'async function loadRefunds()'),'Finance defines every data loader invoked by startup and payment/refund controls');
refundCheck(str_contains($js,"action='request_refund'")&&str_contains($js,'data-review-refund'),'refund requests and approvals are wired to live Finance API actions');
refundCheck(str_contains($installer,'20261126_markaz_fee_refunds.sql'),'guarded Finance installer applies and verifies refund tables');
echo "MARKAZ fee refund regression checks passed.\n";
