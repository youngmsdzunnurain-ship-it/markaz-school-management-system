# MARKAZ production security configuration

This guide records the deployment controls enforced by the application and the web-server configuration that must accompany them.

## Application environment and database credentials

Production .env must contain:

```dotenv
APP_ENV=production
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=markaz_result_system
DB_USER=markaz_app
DB_PASSWORD=use-a-long-unique-secret
APP_URL=https://your-markaz-domain.example
```

Do not copy placeholder values into production. Create a dedicated database account; never run the web application as the MariaDB/MySQL root account. The application now refuses to connect outside development when the database username is missing, the password is empty, or the username is root.

The PHP built-in server (php -S) defaults to development mode to preserve the local Termux workflow. Set APP_ENV=development explicitly when using a local .env file. Other PHP SAPIs default to production mode. A production deployment must set APP_ENV=production explicitly and configure the dedicated database credentials.

Keep .env outside the public document root and readable only by the PHP application user. Never commit it or paste secrets into an issue, chat, or source-control repository.

## HTTPS and session cookies

Staff, Student Portal and Online Learning student authentication now use three isolated cookies: MARKAZ_SESSION, MARKAZ_STUDENT_SESSION and MARKAZ_ONLINE_STUDENT_SESSION. Each sets the cookie Secure flag when PHP detects HTTPS directly (HTTPS server variable, HTTPS request scheme, or port 443). Plain HTTP localhost remains usable for development. Online Learning student login no longer reuses or overwrites the staff session.

If TLS terminates at a reverse proxy, configure the proxy to remove any client-supplied X-Forwarded-Proto header and set its own value. Only then set the server environment variable MARKAZ_TRUST_PROXY_HTTPS=1. Do not enable this setting when clients can supply the forwarded header themselves.

Cookies remain HttpOnly and SameSite=Lax. Serve production over HTTPS and redirect all HTTP traffic to HTTPS at the web server.

## CSRF / request-origin validation

All session-backed requests using the staff, Student Portal or Online Learning student session middleware validate the request origin for POST, PUT, PATCH and DELETE. The request must carry a same-origin Origin header, or a same-origin Referer when Origin is absent. Missing, malformed or cross-origin provenance is rejected with HTTP 403. Safe read methods are unaffected.

Browser clients must call the application through its own origin. Do not use cross-origin API calls with credentialed cookies. If a future non-browser integration is required, add a separate authenticated integration mechanism rather than weakening browser CSRF checks.

## Apache

When Apache serves the application, set the document root to the repository's public/ directory and allow the repository's public/.htaccess rules. The rules disable directory listings, add baseline security headers, enable HSTS only on HTTPS requests, and deny hidden files, environment files, logs, SQL exports, archives, patches, Markdown files and common source manifests. The public/images/.htaccess rules additionally deny executable script extensions in the uploaded-image directory.

Required Apache modules include mod_headers, mod_authz_core, and mod_rewrite; mod_expires is used for the existing immutable image cache policy.

## Nginx

Nginx does not read Apache .htaccess files. Apply equivalent rules in the HTTPS server block and keep the document root pointed at public/:

```nginx
root /path/to/markaz-result-system/public;
index index.php index.html;

location ~ /\.(?!well-known) {
    deny all;
}

location ~* \.(?:sql|log|bak|backup|zip|patch|md)$ {
    deny all;
}

location ~* ^/images/.*\.(?:php[0-9]?|phtml|phar|cgi|pl|py|sh)$ {
    deny all;
}

add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "SAMEORIGIN" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "camera=(self), microphone=(self), geolocation=()" always;
add_header Cross-Origin-Opener-Policy "same-origin" always;
add_header X-Permitted-Cross-Domain-Policies "none" always;
add_header Strict-Transport-Security "max-age=31536000" always;
```

Put the HSTS header only in the TLS server block. Do not enable includeSubDomains until every subdomain is confirmed to support HTTPS.

A Content Security Policy is intentionally not included yet: the application has existing inline scripts and external assets that need a complete inventory and nonce/hash migration before a restrictive policy can be safely enforced.

## Online Learning backup cryptography

New downloadable Online Learning device backups use a version-2 AES-256-GCM envelope with PBKDF2-HMAC-SHA256 at 600,000 iterations. Version-1 backups remain decryptable with their original derivation settings so existing offline backups are not stranded. Do not remove the V1 decrypt path until the school confirms that all retained V1 backups have been migrated or retired.

Compressed archive JSON is limited to 64 MiB before compression and the decoder applies the same 64 MiB output ceiling. Student result restoration uses this bounded decoder rather than calling gzdecode without a maximum output length.

The 600,000 PBKDF2-HMAC-SHA256 work factor follows the current OWASP recommendation where PBKDF2 is used; benchmark backup import/export on the actual hosting device before increasing it further.

## Student photo uploads

New student photos are stored outside the public document root under `app/storage/private/student-photos` and are served only by `api/students/photo.php` after staff, teacher-assignment or matching Student Portal authorization. Roster and result JSON no longer disclose stored photo paths, and roster/result clients use the authenticated endpoint. Uploads require PHP GD and Fileinfo, verify MIME and dimensions, and re-encode to a maximum 1600-pixel JPEG.

Existing public student photos are not moved automatically by a GitHub deployment. Back up the database and public image directories, run the dry-run and then the `--apply` mode of `scripts/migrate-student-photos-private.php` on the deployed host, and verify that migrated old URLs return 404. See `docs/student-photo-storage.md`. Until that migration is completed, legacy files that remain in `public/` are still directly accessible; code changes alone do not make those existing files private.

## Verification

The security-hardening.yml workflow runs focused regressions for session-cookie transport security, same-origin mutation checks, production database credential requirements, password-reset URL validation, account lockouts/freezes, public web-server rules and student photo processing.

This code-level verification does not replace a deployment check of the actual TLS termination, PHP environment variables, database grants, Nginx/Apache configuration, backup permissions or restoration procedure.
