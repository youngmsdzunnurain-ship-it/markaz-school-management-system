# Installing MARKAZ on shared hosting (no terminal needed)

You do **not** need a VPS or a shell script. Shared hosting with PHP 8.1+, MariaDB/MySQL and
phpMyAdmin is enough for a school of a few hundred students.

## 1. Create the database
1. In cPanel create a database and a **dedicated database user** (not `root`) with only the
   privileges the app needs: SELECT, INSERT, UPDATE, DELETE (and CREATE/ALTER only while you run migrations).
2. Note the host, database name, user and a long unique password.

## 2. Put the files in place
- Upload everything. Point the website's document root to the `public/` folder.
- Keep `app/`, `api/`, `database/`, `storage/` and `.env` **outside** the web-visible folder if your host allows it.
- Copy `.env.example` to `.env` and set `APP_ENV=production`, `APP_URL=https://your-domain`, `DB_*` values and SMTP settings.
- Make `storage/` writable by PHP and not readable from the web.

## 3. Import the database with phpMyAdmin
Import these files **in this order** (Import tab, choose the file, Go):
1. `database/schema.sql`
2. `database/seed.sql`
3. Every migration below, oldest first. Only import a migration once; if phpMyAdmin says a column or table
   already exists, that migration was already applied - skip it.

1. `database/migrations/20261018_nullable_result_scores.sql`
2. `database/migrations/20261021_role_accounts_permissions.sql`
3. `database/migrations/20261024_arabic_results.sql`
4. `database/migrations/20261028_daily_attendance.sql`
5. `database/migrations/20261102_ss_subjects.sql`
6. `database/migrations/20261102_subject-groups-codes.sql`
7. `database/migrations/20261105_remove_result_print_scale.sql`
8. `database/migrations/20261106_current_academic_period.sql`
9. `database/migrations/20261107_academic_period_finalization.sql`
10. `database/migrations/20261107_attendance_academic_period.sql`
11. `database/migrations/20261109_account_device_activity.sql`
12. `database/migrations/20261109_account_device_blocks.sql`
13. `database/migrations/20261110_markaz_online_class.sql`
14. `database/migrations/20261110_markaz_online_class_sections.sql`
15. `database/migrations/20261110_online_class_default_levels.sql`
16. `database/migrations/20261112_online_class_archives_device_activity.sql`
17. `database/migrations/20261116_markaz_ai_foundation.sql`
18. `database/migrations/20261119_staff_chat_presence_receipts.sql`
19. `database/migrations/20261119_staff_messaging.sql`
20. `database/migrations/20261121_markaz_finance_payroll.sql`
21. `database/migrations/20261122_markaz_finance_fee_categories.sql`
22. `database/migrations/20261123_markaz_academic_term_fees.sql`
23. `database/migrations/20261124_markaz_independent_finance_staff.sql`
24. `database/migrations/20261125_teacher_attendance_modes.sql`
25. `database/migrations/20261126_markaz_fee_refunds.sql`
26. `database/migrations/20261126_remove_finance_demo_staff.sql`
27. `database/migrations/20261127_payroll_deduction_and_staff_details.sql`
28. `database/migrations/20261128_finance_receipts_payroll_periods_manual_payments.sql`
29. `database/migrations/20261128_teacher_account_gender.sql`
30. `database/migrations/20261128_teacher_lateness_rate_13_naira.sql`
31. `database/migrations/20261129_markaz_section_student_fees.sql`
32. `database/migrations/20261129_online_class_level_four_retirement.sql`
33. `database/migrations/20261130_markaz_student_fee_intake_overrides.sql`
34. `database/migrations/20261130_security_audit_events.sql`
35. `database/migrations/20261130_security_runtime_tables.sql`
36. `database/migrations/20261201_clear_confirmed_finance_test_audit_history.sql`
37. `database/migrations/20261202_clear_demo_utility_register_entries.sql`

## 4. Before opening to users
- Visit the site over **HTTPS** (session cookies are only sent securely on HTTPS).
- Log in with the bootstrap Senior Admin and change its password.
- Set up automatic daily database backups in the host's panel and test a restore.
- Optional limits in `.env`: `SESSION_IDLE_MINUTES` (default 60) and `SESSION_ABSOLUTE_HOURS` (default 12).

## Updating later
Add new `database/migrations/*.sql` files and import each once in phpMyAdmin. A small PHP migration page can be
added later if you want to automate this, but it is not required.
