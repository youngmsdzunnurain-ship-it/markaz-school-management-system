-- Remove the confirmed Finance test audit trail from the 2026-11-29 cleanup.
-- This is restricted to the user's live MARKAZ database and the exact test record IDs.
-- Payroll-period, attendance-register and invoice-batch events are date-fenced to the
-- test window. Posted journal/expense history, real students and unrelated audit rows
-- are retained.
DELETE FROM finance_audit_logs
WHERE DATABASE() = 'markaz_result_system'
  AND created_at >= '2026-11-28 00:00:00'
  AND (
       (entity_type = 'finance_staff' AND entity_id IN (1,2,3))
    OR (entity_type = 'fee_payment' AND entity_id IN (1,10,11,12))
    OR (entity_type = 'fee_refund' AND action IN ('fee_refund_requested','fee_refund_rejected','fee_refund_approved')
        AND JSON_UNQUOTE(JSON_EXTRACT(details_json,'$.payment_id')) IN ('1','10','11','12'))
    OR (entity_type = 'salary_profile' AND entity_id IN (1,2,3,4))
    OR (entity_type = 'payroll_item' AND entity_id IN (19,20,21))
    OR (entity_type = 'payroll_period' AND action IN ('payroll_calculated','payroll_approved'))
    OR (entity_type = 'teacher_attendance' AND action = 'teacher_attendance_register_saved')
    OR (entity_type = 'invoice_batch' AND action = 'monthly_invoices_generated')
    OR (entity_type = 'term_fee_invoice' AND entity_id IN (87,88,89))
    OR (entity_type = 'student_fee_adjustment' AND entity_id IN (1,2,3))
  );
