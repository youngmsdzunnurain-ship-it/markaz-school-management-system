# MARKAZ Result Management System

**A school administration, academic results, attendance and learning-portal application for Markazu Ta’lim Wa Tahfizil Qur’anil Kareem.**

MARKAZ brings the school's conventional and Arabic academic operations into one web application. It supports student and staff administration, class and subject setup, term-based assessment, result entry and publication, daily attendance, account permissions, a public school website, and the separate Online Learning learning and reporting area.

> **Project status:** This repository contains the application source, database schema and incremental migrations, browser assets, and PHP regression tests. Features described below are based on the code and documentation in this repository. Production credentials, live student data and server-specific settings are not included.

## Overview

The system is designed around the school's academic periods (academic session + term). Results, memorization records, behavioural assessments and attendance history are organized so that staff work against the appropriate class and academic period.

The application has two related but distinct areas:

1. **Core MARKAZ school management** — conventional and Arabic classes, student records, staff access, result entry and printing, daily attendance, academic settings and the public-facing school website.
2. **Online Learning** — a separate learning/assessment portal with its own student access, class sections, results, printable reports, archives and device-activity controls.

The Online Learning module is not the same thing as the school's daily attendance register. The daily attendance feature documented below is the conventional/Arabic school attendance module at `public/attendance.html`.

## Features

### School and academic administration

- Manage conventional classes and Arabic classes as separate class categories.
- Maintain student records, admission numbers, names, class assignments and active/inactive status.
- Maintain subjects, subject groups/categories and class-to-subject assignments.
- Configure academic sessions, terms and the current academic period.
- Finalize academic periods to protect completed work and use the controlled academic-entry clearing workflow when a fresh period needs to be prepared.
- Configure memorization portions and other academic settings.
- Track result-entry completion and result-release state.

### Assessment and result management

- Enter and update student subject scores within the selected academic period.
- Support continuous assessment and examination score fields, with subject-specific maximum scores.
- Validate result inputs and class/student relationships through server-side PHP endpoints.
- Manage behavioural/character assessment data separately from daily attendance records.
- Review class completion and dashboard progress indicators.
- Release results through the configured result-release controls.
- View student results and produce dedicated printable result statements.
- Configure result footer/signature information and print-related settings.
- Support conventional and Arabic result/class flows without treating matching class names as the same class.

The exact scoring limits and grading/remark rules should be confirmed in the live Settings and subject configuration; do not assume every school uses identical values merely from this README.

### Calendar browser notifications (Web Push)

- Staff and Online Learning students can opt in separately from their own signed-in portal/device. Notifications are delivered by browser push and can appear while the browser is in the background; users must grant browser notification permission and their device must be online.
- Configure HTTPS on the production domain. Install PHP dependencies with `composer install --no-dev --optimize-autoloader` (the `minishlink/web-push` package is required).
- Generate VAPID keys once using `php -r "require 'vendor/autoload.php'; print_r(\\Minishlink\\WebPush\\VAPID::createVapidKeys());"`. Store the returned public/private keys as server environment variables `MARKAZ_VAPID_PUBLIC_KEY` and `MARKAZ_VAPID_PRIVATE_KEY`; set `MARKAZ_VAPID_SUBJECT` to a monitored contact URI such as `mailto:markazilquran@gmail.com`. Keep the private key secret and never commit it.
- Apply `database/migrations/20261202_markaz_web_push.sql` after the school-calendar migration. The calendar push subscription API stores browser endpoints and encryption keys against the authenticated staff or Online Learning student account.
- Publishing a new event sends notifications only to subscriptions matching its audience. Existing published events are not resent when edited. Browser notification permission is per browser/device and can be revoked in browser settings.
- This is standards-based Web Push; the browser push service is provided by the browser vendor. MARKAZ does not need a paid notification gateway, but delivery is subject to browser/device support and connectivity.

### School calendar and events

- Manage academic terms, examinations, tests, breaks, holidays, open days, meetings and special programmes from the authenticated staff calendar.
- Admin has full calendar-management access. Management accounts require the explicit `management_calendar` account permission; other staff, including Exam Officers, have view-only staff calendar access.
- Events carry a controlled audience (staff, students or everyone). Student-facing events are only returned when published and explicitly targeted to students or everyone.
- Online Learning students can acknowledge an announcement and/or RSVP where the event creator enables those responses. Responses are tied to the authenticated Online Learning student session.
- Generate a clean A4 landscape calendar from the currently loaded date range using the browser's print-to-PDF workflow.
- Apply the schema in `database/migrations/20261201_markaz_school_calendar.sql` before enabling the calendar.

### Daily school attendance

The daily attendance module is available at `public/attendance.html` and uses the `api/attendance/` endpoints.

- Select a date, academic session/term, class category and class.
- Work with conventional classes or Arabic classes; their IDs and records remain category-aware.
- Load the active class roster and mark each student as **Present**, **Absent**, **Late** or **Excused**.
- Add an optional note for an individual student.
- Save attendance, reload existing records and correct records where the signed-in role has permission.
- See the class summary, status breakdown and marking progress.
- Use the student selector to jump to a student in a long register.
- Review historical attendance by week, month or full academic term, including weekday/date columns and per-student totals.
- View date-range attendance reports for a class or the school, subject to role access.
- Print the loaded daily register or download a spreadsheet-compatible CSV file.
- Teachers are restricted to their assigned classes and their configured attendance permission.

**Attendance data is not the same as the attendance/behaviour field on a result statement.** Daily marks are stored in `attendance_records`; termly behavioural assessment data is stored separately. The attendance academic-period migration deliberately leaves older attendance rows unassigned rather than guessing which term they belong to.

The print action is designed for the currently loaded daily register. The historical weekly/monthly/term view and school summary report are separate on-screen reporting views.

### User accounts, roles and security

The application uses server-side PHP sessions and role/permission checks. The repository includes workflows for:

- Admin and Exam Officer access to school-management operations.
- Management access to permitted dashboard and management functions.
- Teacher access limited by assigned classes, subjects and individual account permissions.
- Student sign-in and student result-portal access.
- Separate Online Learning student authentication and portal access.
- Account creation and management, profile updates, account activation/freezing and access-control settings.
- Login lockout handling, account device activity and device-block controls.
- Password recovery for eligible active Admin accounts using one-time, expiring reset tokens and SMTP email.

A hidden button or front-end route is not an authorization boundary. The PHP API endpoints enforce the permissions for protected operations.

### Online Learning

The Online Learning module is a distinct set of pages, scripts and API endpoints. Its repository implementation includes:

- Online Learning login and student portal pages.
- Class/level and section configuration.
- Student result and assessment views.
- Printable student and staff reports, including report layout and signature/footer support.
- Online Learning student logout and supporting footer/contact information.
- Archived Online Learning records and archive-related device activity.
- Device activity/security support for the portal.

Online Learning APIs live under `api/online-class/`; browser pages and scripts include `public/online-class.html`, `public/online-class-login.html`, `public/online-class-portal.html`, and their related assets. Do not confuse these reports or archive records with the main school's daily attendance register.

### Public school website

The public website is served from the `public/` directory and includes pages for:

- Home, About, Academics, Admissions and Facilities.
- Gallery, FAQ, Contact and School Fees.
- Public navigation, shared footer, responsive styling and interaction/motion enhancements.
- Public SEO metadata and resilience/fallback behavior.
- Settings-managed website images and social links.

The public image manager and website image-storage helper handle managed website imagery. Keep original managed image files and backups safe when updating or deploying the project.

### Dashboard and operational settings

The management dashboard provides role-aware statistics and progress views, including:

- School-wide student, class and subject totals, plus academic result-entry completion/progress by class and student.
- A daily attendance overview for authorised Admin and Management users, showing the selected day's date and a donut breakdown of Present, Absent, Late and Excused records.
- Separate Conventional and Arabic attendance chart panels, each showing class-level attendance counts and present-rate visualization; the category panels remain visible when there are no saved marks yet.
- Automatic attendance refresh every 60 seconds and a refresh when the dashboard becomes visible again; chart layout is redrawn when the viewport changes.
- Role-aware dashboard content: teachers see their permitted workspace, Management sees assigned shortcuts and attendance only when its attendance permission is enabled, and administrative statistics are restricted by role.

The daily dashboard attendance figures come from the school-wide date-range report in `api/attendance/reports.php`; they are not a separate attendance data store. Settings APIs cover areas such as academic periods, result completion/release, account permissions, admin profile, memorization, result footer/signatures, social links, account devices, account freezes and login lockouts.

The dashboard and settings UI are separate from the public website and from the Online Learning student portal.

## Technology stack

| Area | Technology |
|---|---|
| Server-side application | PHP 8.1 or newer with GD and Fileinfo extensions |
| Database | MariaDB / MySQL with InnoDB and PDO |
| Browser interface | HTML5, CSS and vanilla JavaScript |
| Database access | PHP PDO with prepared statements |
| Email | PHPMailer with authenticated SMTP for password recovery |
| Dependency management | Composer |
| Automated checks | PHP CLI tests, PHP syntax checks, Node.js syntax checks and GitHub Actions |
| Version control | Git and GitHub |

The repository's Composer manifest declares PHP `^8.1` and `phpmailer/phpmailer` `^7.0`. Student photo uploads require the PHP GD extension (`ext-gd`) for safe image decoding and JPEG re-encoding, and the Fileinfo extension (`ext-fileinfo`) for MIME verification. Use a MariaDB/MySQL version compatible with the SQL features and InnoDB constraints used by the schema and migrations.

## Architecture and repository layout

```text
.
├── api/                    # Protected PHP API endpoints
│   ├── arabic-classes/     # Arabic class management
│   ├── attendance/         # Daily register, history, reports and periods
│   ├── auth/               # Login, session, logout and password recovery
│   ├── class-subjects/     # Class-to-subject assignments
│   ├── classes/            # Conventional class management
│   ├── dashboard/          # Dashboard statistics and progress
│   ├── online-class/       # Separate Online Learning API
│   ├── results/            # Result entry, display and release workflows
│   ├── settings/           # Settings, accounts and permissions
│   ├── students/           # Student CRUD and status
│   └── subjects/           # Subject management
├── app/
│   ├── config/             # Environment, application and database setup
│   ├── helpers/            # Shared academic, security and domain helpers
│   └── middleware/         # Session and authorization middleware
├── database/
│   ├── migrations/         # Incremental database changes
│   ├── schema.sql          # Base database schema
│   └── seed.sql            # Initial/reference seed data
├── docs/                   # Focused operational setup notes
├── public/
│   ├── api/                # Public-path API entry-point proxies
│   ├── assets/             # Images and other public assets
│   ├── css/                # Page and shared stylesheets
│   ├── js/                 # Browser-side application scripts
│   └── *.html              # School, staff, student and portal pages
├── tests/                  # PHP regression and validation tests
├── composer.json           # PHP dependency manifest
├── .env.example            # SMTP and public application URL template
└── README.md
```

### Important entry points

| Purpose | Entry point |
|---|---|
| Public website | `public/index.php`, `public/home.html` |
| Staff login | `public/login.html` |
| Admin/Exam Officer login variants | `public/login.html`, `public/exam-officer-login.html` |
| Management login | `public/management-login.html` |
| Teacher login | `public/teacher-login.html` |
| Student login and result portal | `public/student-login.html`, `public/student-result.html` |
| Management dashboard | `public/dashboard.html` |
| Settings | `public/settings.html` |
| Daily attendance | `public/attendance.html` |
| Result entry/workspace | `public/student-result.html` |
| Result printing | `public/student-result-print.html`, `public/print-results.html` |
| Online Learning | `public/online-class-login.html`, `public/online-class-portal.html` |

## Database and migrations

### Database creation

The starting schema is `database/schema.sql`. It creates the `markaz_result_system` database and the core tables. `database/seed.sql` contains initial/reference data for a new database.

The schema is a starting point, not a substitute for applying later migrations. The application has evolved through incremental migrations in `database/migrations/`, including changes for:

- Nullable result scores and role/account permissions.
- Arabic result/class support.
- Daily attendance and attendance-to-academic-period linking.
- Senior Secondary subject setup and subject-group codes.
- Current academic-period selection and academic-period finalization.
- Account device activity and device blocks.
- Online Learning tables, sections, defaults, archive and device-activity support.

### Apply migrations safely

1. Back up the target database before any schema change.
2. Check which migrations have already been applied; the project does not provide an automatic migration runner in this repository.
3. Apply only migrations that are not yet present in the target database, in chronological filename order unless a migration's own instructions specify otherwise.
4. Review the SQL and verify the resulting schema before using the updated application.
5. Never re-run a non-idempotent `ALTER TABLE` migration against a database where it has already been applied.

Example for a migration that has not yet been applied:

```sh
mariadb -u root -p markaz_result_system < database/migrations/20261107_attendance_academic_period.sql
```

Enter the database password at the prompt. Omit `-p` only when the local database account intentionally has no password. Replace the filename with the specific unapplied migration; do not blindly run the example repeatedly.

### Database connection

The current repository version defines the database host, port, database name, username and password directly in `app/config/database.php`; the `.env` loader currently supplies application and SMTP settings, not the database connection. Treat these checked-in database values as local-development configuration only. **Before production deployment, move database credentials to private environment configuration (or an equivalent secret store), update the connection helper to read them, and use a dedicated least-privilege database account rather than the MariaDB/MySQL root account.** Never commit production credentials or paste them into chat.

## Local development setup

### Requirements

- PHP 8.1+ with PDO and the PDO MySQL driver.
- MariaDB/MySQL with the application database created and migrations applied.
- Composer.
- Node.js for JavaScript syntax checks.
- A modern browser.

### Install dependencies

From the repository root:

```sh
composer install
```

For production:

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
```

PHPMailer is used by the password-reset email workflow. The generated `vendor/` directory is a local dependency directory and should not be committed.

### Configure application URL and SMTP

Copy `.env.example` to `.env` and set the application environment, database connection, public application URL and SMTP sender details. For local Termux/Windows development using PHP's built-in server, change APP_ENV to development and use the local database account (root with an empty password only if that is how the local MariaDB instance is configured). Production must keep APP_ENV=production and use a dedicated non-root database account with a strong password.

The relevant keys are:

```dotenv
APP_ENV=production
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=markaz_result_system
DB_USER=markaz_app
DB_PASSWORD=your-long-unique-database-secret
APP_URL=https://your-markaz-domain.example
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_ENCRYPTION=tls
SMTP_USERNAME=your-markaz-gmail@gmail.com
SMTP_PASSWORD=your-google-app-password
MAIL_FROM=your-markaz-gmail@gmail.com
MAIL_FROM_NAME=MARKAZ
```

For Gmail, use a Google App Password with 2-Step Verification enabled; do not use the normal Google account password. The authenticated sender and `MAIL_FROM` must match, or the From address must be an allowed alias. Keep `.env` private and never commit it.

Password-reset links must use the public URL that the receiving device can open. Do not set `APP_URL` to `localhost` or `127.0.0.1` for email links opened on another device.

See [docs/password-reset-email-setup.md](docs/password-reset-email-setup.md) for the detailed mail setup and security behavior.

### Start the local PHP server

Run from the repository root:

```sh
php -S 127.0.0.1:1883 -t public
```

Then open:

```text
http://127.0.0.1:1883
```

Use the same port consistently when testing the local MARKAZ instance. Ensure MariaDB is running before opening database-backed pages or APIs.

## Testing and quality checks

The project uses focused PHP regression tests rather than a single Composer test command. Run commands from the repository root.

### Attendance

```sh
php -l api/attendance/_common.php
php -l api/attendance/classes.php
php -l api/attendance/register.php
php -l api/attendance/history.php
php -l api/attendance/reports.php
php -l tests/attendance-validation.test.php
php -l tests/attendance-academic-history.test.php
php -l tests/attendance-one-page-print-readme.test.php
php tests/attendance-validation.test.php
php tests/attendance-academic-history.test.php
php tests/attendance-one-page-print-readme.test.php
node --check public/js/attendance.js
```

### Academic periods and results

```sh
php tests/academic-period-selection.test.php
php tests/academic-result-archive.test.php
php tests/result-print-current-period.test.php
php tests/result-print-flow-isolation.test.php
php tests/print-results-validation.test.php
php tests/print-threshold-profile-image.test.php
php tests/student-photo-storage.test.php
php tests/result-footer-signatures.test.php
php tests/student-result-display-regression.test.php
node --check public/js/students.js
node --check public/js/student-result.js
node --check student-result-check.js
```

### Accounts, portals and permissions

```sh
php tests/admin-password-reset.test.php
php tests/account-security-regression.test.php
php tests/account-device-activity-regression.test.php
php tests/login-lockout-coverage.test.php
php tests/teacher-document-permissions.test.php
php tests/teacher-portal-dashboard.test.php
php tests/student-portal-flow.test.php
php tests/shared-book-auth-portals.test.php
```

### Online Learning

```sh
php tests/online-class-regression.test.php
php tests/online-class-module-regression.test.php
php tests/online-class-architecture-regression.test.php
php tests/online-class-archive-crypto.test.php
php tests/online-class-archives-device-activity.test.php
php tests/online-class-level-settings-ui.test.php
php tests/online-class-portal-ui-regression.test.php
node --check public/js/online-class.js
node --check public/js/online-class-portal.js
node --check public/js/online-class-report.js
```

### Finance database installation

Finance requires three ordered migrations. Use the guarded installer in [docs/finance-installation.md](docs/finance-installation.md); it checks prerequisites, creates a verified backup, refuses partial schemas and requires explicit test-database confirmation before applying changes.

```sh
bash -n scripts/install-finance.sh
php tests/finance-migration-installer.test.php
```

### Public website and shared UI

```sh
php tests/public-seo.test.php
php tests/public-network-resilience.test.php
php tests/public-visual-hierarchy.test.php
php tests/public-interaction-motion.test.php
php tests/shared-public-footer.test.php
php tests/website-image-storage.test.php
php tests/website-image-manager-fit.test.php
php tests/website-image-manager-persistence.test.php
php tests/website-image-manager-save.test.php
node --check public/js/public-resilience.js
node --check public/sw.js
```

GitHub Actions workflows under `.github/workflows/` run selected PHP and JavaScript checks for the areas they cover. A passing static regression test does not replace a real browser print preview or a production database backup/migration check.

## Deployment checklist

1. Provision PHP 8.1+ with PDO MySQL, GD and Fileinfo extensions, plus the other extensions used by the application.
2. Provision MariaDB/MySQL and create or restore the `markaz_result_system` database.
3. Back up the database and apply only the unapplied migrations.
4. Configure `app/config/database.php` for the production database.
5. Install Composer dependencies with the production command.
6. Configure private `.env` values for `APP_URL` and SMTP.
7. Point the web server document root to the repository's `public/` directory.
8. Enable HTTPS and ensure the PHP session cookie is served securely.
9. Ensure writable storage directories have appropriate least-privilege permissions.
10. Confirm MariaDB is running and test login, role permissions, student/class loading, attendance save/reload, result entry/printing, password recovery and Online Learning access.
11. Confirm that website-managed images and any required uploaded assets are present on the server.
12. Keep database backups and application file backups outside the public web root.

Do not expose `.env`, database backups, logs, `vendor/`, or private storage through the public document root. Configure the web server to deny access to hidden files and non-public project directories.

## Security and data-handling notes

The application includes server-side role/permission checks, password-hash verification, persistent failed-login lockouts, account-freeze checks, device-block checks, prepared database statements, and protected staff/student session cookies.

The production-hardening branch adds these controls:

- Staff, Student Portal and Online Learning student sessions use separate cookie names; each cookie sets Secure when HTTPS is detected, while plain HTTP remains available for the local PHP development server.
- Every authenticated staff request refreshes the account's active status, frozen status and role from the database, so demotion or deactivation takes effect without waiting for an old session to expire.
- Session-backed POST, PUT, PATCH and DELETE requests for staff and student sessions require a same-origin Origin or Referer value; missing or cross-origin provenance is rejected.
- Outside development, database connections reject missing credentials, an empty password, and the MariaDB/MySQL root account.
- Password-reset links require a validated APP_URL and are never derived from the request Host header; production reset links must use HTTPS.
- New student photos are stored outside the public document root and served only through an authenticated, class-scoped endpoint. Existing public photos require the documented CLI migration before they become private.
- Student photo uploads verify MIME type and image dimensions, decode and re-encode accepted images to JPEG, and strip metadata and appended payloads.
- Downloadable Online Learning device backups now use versioned AES-256-GCM encryption with PBKDF2-HMAC-SHA256 at 600,000 iterations; legacy V1 backups remain decryptable, and archive decompression is capped at 64 MiB.
- The Apache public web-root rules disable directory listings, set baseline browser security headers, enable HSTS only over HTTPS, and deny common secret, export and backup files.

These code changes do not configure the hosting environment automatically. Before production:

- Set APP_ENV=production, APP_URL=https://your-domain, and private DB_HOST, DB_NAME, DB_USER and DB_PASSWORD values. Use a dedicated database account, never root. Review the application's runtime schema creation paths before finalising the exact database grants.
- Serve the application over HTTPS. If TLS terminates at a reverse proxy, only enable MARKAZ_TRUST_PROXY_HTTPS=1 when the proxy strips and overwrites X-Forwarded-Proto.
- If using Nginx, apply the equivalent deny rules and headers; Nginx does not read Apache .htaccess files.
- Audit every API endpoint for server-side authentication, role, record ownership and class/subject assignment checks. Hiding a link or page in JavaScript is not authorization.
- Review every non-session endpoint and integration for appropriate request-origin protection, authentication and rate limiting.
- Keep .env, logs, session storage, backups, SQL dumps and private uploads outside the public document root.
- Run the documented student-photo migration on the deployed host after taking verified database and file backups. Until it succeeds, pre-existing public photo files remain accessible at their old URLs.
- Apply `database/migrations/20261130_security_runtime_tables.sql`, `database/migrations/20261130_security_audit_events.sql`, and the existing account-device/device-activity migrations with a database administrator before restricting the PHP database account. Adapt `database/production-runtime-grants.sql.example` to the production database name and DB_HOST; the runtime account should receive DML-only privileges.
- Add a carefully tested Content Security Policy after inventorying existing inline scripts and external assets; a restrictive policy has not yet been enabled.
- Keep PHP, MariaDB/MySQL, Composer dependencies and the hosting operating system patched; review dependency advisories and remove unused packages.
- Enable reliable off-server database and file backups, restrict backup access, and test restoration periodically.
- Keep audit trails for sensitive administrative actions and monitor authentication failures, unexpected server errors and privileged account changes.
- Back up the database before migrations, period finalization or bulk academic-data clearing; test migrations and recovery before production changes.
- Never commit .env, database dumps, credentials, student data, generated backup files or private uploads.

A passing regression test verifies the behavior covered by that test; it does not prove that the production host, database grants, reverse proxy, web-server rules, backups or restoration process are configured correctly.

## Operational documentation

- [Daily Attendance](docs/DAILY_ATTENDANCE.md) — attendance behavior, migration and focused checks.
- [Safe record deletion](docs/SAFE_RECORD_DELETION.md) — archive behavior, history preservation and database migration.
- [Password-reset email setup](docs/password-reset-email-setup.md) — PHPMailer/Gmail SMTP configuration and reset-link requirements.
- [Production security deployment](docs/security-deployment.md) — environment, HTTPS, CSRF, Apache/Nginx and deployment verification requirements.
- [Finance installation](docs/finance-installation.md) — safe, ordered installation of the Finance/payroll, fee-category and academic term-fee database migrations.

## Contributing and maintenance

- Keep changes focused on the relevant module.
- Add or update a regression test for behavioral changes.
- Run the focused PHP and Node checks before opening a pull request.
- Keep migrations incremental and document any manual deployment step.
- Update this README and the relevant module guide when adding a new user-facing workflow or operational requirement.
- Preserve local backups and untracked user-managed assets during Git updates.

## License and ownership

This repository is maintained for the MARKAZ school management project. No open-source license is declared in the repository at the time this README was written; obtain project-owner approval before redistributing or reusing the software.


## MARKAZ AI assistant

The MARKAZ staff assistant is available to authenticated Admin, Exam Officer, Teacher and Management accounts. It uses server-verified role/permission scopes, private conversation history and an Admin activity feed. In no-cost mode, typed answers are deterministic and limited to supported questions grounded in permitted MARKAZ records; this is not an unrestricted generative language model. The result-sheet scanner uses browser-side Tesseract.js OCR to extract raw text locally for manual review; images are not uploaded to MARKAZ or an AI provider. OCR does not identify students or save marks. Voice transcription and student-facing AI are disabled. See [docs/markaz-ai-setup.md](docs/markaz-ai-setup.md) for the exact limits, privacy behavior and setup requirements.
