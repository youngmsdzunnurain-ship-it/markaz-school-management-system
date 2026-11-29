-- One-time removal of demo utility entries from the Other Income and Expense registers.
-- Only obvious utility demo entries (Utility/Utilities, electricity, water, internet,
-- waste/sewage and gas bills) are targeted by their entry category/details. Other
-- transactions, student data, payroll and unrelated financial history remain untouched.
-- The marker makes this safe to rerun: genuine utility transactions added later survive.
CREATE TABLE IF NOT EXISTS finance_data_cleanup_migrations (
    migration_key VARCHAR(160) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

START TRANSACTION;

INSERT IGNORE INTO finance_data_cleanup_migrations (migration_key)
VALUES ('20261202_clear_demo_utility_register_entries');
SET @apply_utility_cleanup = ROW_COUNT();

CREATE TEMPORARY TABLE tmp_demo_utility_expenses (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    journal_id BIGINT UNSIGNED NULL
) ENGINE=Memory;

INSERT INTO tmp_demo_utility_expenses (id, journal_id)
SELECT id, journal_id
FROM finance_expenses
WHERE @apply_utility_cleanup = 1
  AND LOWER(CONCAT_WS(' ', category, description)) REGEXP 'utility|utilities|electricity|power bill|water bill|water supply|internet|wi-fi|wifi|waste disposal|waste collection|sewage|gas bill';

CREATE TEMPORARY TABLE tmp_demo_utility_income (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    journal_id BIGINT UNSIGNED NULL
) ENGINE=Memory;

INSERT INTO tmp_demo_utility_income (id, journal_id)
SELECT id, journal_id
FROM finance_other_income
WHERE @apply_utility_cleanup = 1
  AND LOWER(TRIM(category)) IN ('utility', 'utilities');

DELETE FROM finance_audit_logs
WHERE @apply_utility_cleanup = 1
  AND (
       (entity_type = 'expense' AND entity_id IN (SELECT id FROM tmp_demo_utility_expenses))
    OR (entity_type IN ('other_income', 'income') AND entity_id IN (SELECT id FROM tmp_demo_utility_income))
  );

DELETE FROM finance_journal_lines
WHERE @apply_utility_cleanup = 1
  AND journal_id IN (
      SELECT journal_id FROM tmp_demo_utility_expenses WHERE journal_id IS NOT NULL
      UNION
      SELECT journal_id FROM tmp_demo_utility_income WHERE journal_id IS NOT NULL
  );

DELETE FROM finance_journals
WHERE @apply_utility_cleanup = 1
  AND id IN (
      SELECT journal_id FROM tmp_demo_utility_expenses WHERE journal_id IS NOT NULL
      UNION
      SELECT journal_id FROM tmp_demo_utility_income WHERE journal_id IS NOT NULL
  );

DELETE FROM finance_expenses
WHERE @apply_utility_cleanup = 1
  AND id IN (SELECT id FROM tmp_demo_utility_expenses);

DELETE FROM finance_other_income
WHERE @apply_utility_cleanup = 1
  AND id IN (SELECT id FROM tmp_demo_utility_income);

DROP TEMPORARY TABLE tmp_demo_utility_expenses;
DROP TEMPORARY TABLE tmp_demo_utility_income;

COMMIT;
