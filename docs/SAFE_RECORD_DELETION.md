# Safe record deletion

MARKAZ's Delete actions for students, conventional/Arabic classes, and subjects use archival rather than physical SQL deletion.

## What Delete does

- Hides the record from normal management lists and active class/subject selection workflows.
- Records the deletion timestamp and the administrator account that performed it.
- Preserves the original database ID and linked results, daily attendance, class-subject mappings, and finance history.
- Leaves Activate/Deactivate as a separate status control.
- Restricts Delete endpoints to administrators.

A deleted student remains available to historical result and attendance views that query the original student ID. A deleted subject remains available to historical result reports. A deleted class remains in the database so existing student and academic records retain their original class reference.

## Apply the database migration

Back up the database first. Apply this migration once, after confirming it has not already been applied:

```sh
mariadb -u root -p markaz_result_system < database/migrations/20261227_safe_record_archiving.sql
```

For a local database with an intentionally passwordless root account, omit `-p`. On Windows/WAMP, run the same SQL file through phpMyAdmin or the MySQL command-line client.

Verify the columns before deploying the updated PHP/JavaScript files:

```sql
SHOW COLUMNS FROM students LIKE 'is_deleted';
SHOW COLUMNS FROM classes LIKE 'is_deleted';
SHOW COLUMNS FROM arabic_classes LIKE 'is_deleted';
SHOW COLUMNS FROM subjects LIKE 'is_deleted';
```

Do not run the migration a second time: it is intentionally a one-time, non-idempotent schema migration.
