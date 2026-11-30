# MARKAZ student photo storage and access control

## Private storage

New student photographs are stored outside the public document root under:

`app/storage/private/student-photos/{active-academic-session}/{random-name}.jpg`

The database stores only an opaque relative identifier such as `private/student-photos/2026-2027/{random-name}.jpg`. The upload helper reads the active academic session from MariaDB, sanitizes its name, verifies image MIME with both image decoding and Fileinfo, rejects dimensions above 12 megapixels or 6000 pixels on either side, and re-encodes accepted images to JPEG at a maximum 1600-pixel edge. This removes EXIF metadata and appended/polyglot payloads. Files are created with private directory/file permissions where the host filesystem supports them.

The helper requires PHP GD and Fileinfo. PHP must be able to write to `app/storage/private/student-photos`. The web-server document root must remain `public/`; do not alias or expose `app/storage/`.

## Authenticated delivery

Student photos are streamed by `api/students/photo.php`. The endpoint:
- Requires an authenticated, permitted staff session or a matching Student Portal result grant.
- Checks teacher class assignment before serving a teacher's requested student's photo.
- Resolves only the strict private photo identifier format; arbitrary paths and traversal are rejected.
- Sends JPEG with `nosniff`, same-origin resource policy and private no-store cache headers.

The Students workspace obtains authenticated image URLs from `api/students/photos.php`. Student roster and result JSON no longer return stored photo paths. Result sheets, result-check pages and roster previews load the photo through the authenticated endpoint. The service worker must not cache this endpoint or private student photographs.

## Existing public photographs: required migration

Existing database paths may still refer to files under the old public image directories. The migration script is deliberately CLI-only and defaults to a dry run:

```sh
php scripts/migrate-student-photos-private.php
```

Before applying, take a verified database backup and a copy of the existing public student-photo directories. Review the dry-run output and confirm PHP GD is enabled. Then run:

```sh
php scripts/migrate-student-photos-private.php --apply
```

The script processes each student record independently, validates that the legacy file resolves inside `public/`, decodes and re-encodes it as JPEG, writes a random-named private copy, updates that student's database path in a transaction, and only removes the old public file when no student records still reference it. Failed rows retain their original public file and database reference for investigation. Re-run the script after correcting any failures.

Do not consider the migration complete until the output reports zero failures and a direct unauthenticated request to a migrated old URL returns 404. The live migration and HTTP verification require the deployed database and files; GitHub CI cannot perform those operations.

## Public website image manager

Website-managed public images are intentionally public school-site assets and are stored separately under `public/assets/images/website-managed/`. Only the Senior Admin image-management endpoint can replace them. They must never be used as a destination for student photographs.

On Android/Termux, the repository may be inside shared storage. In that case the photo helper refuses to use the repository's `app/storage` directory as private storage. Configure `MARKAZ_STUDENT_PHOTO_STORAGE_PATH` to an absolute directory under Termux's private home (for example `/data/data/com.termux/files/home/.markaz/student-photos`) before running the photo migration or accepting new uploads. Then run `php scripts/verify-termux-storage.php` to verify directory permissions and file operations. Do not point it at `~/storage/shared`, `/sdcard`, or `/storage/emulated/0`.

The website image replacement manifest is stored at `app/storage/website-image-map.json`, outside the public document root. Manifest writes use a same-directory temporary file followed by rename and an atomic directory lock; they intentionally do not request `LOCK_EX`, because PHP file locking is not supported reliably by Android shared storage used by Termux. Website image uploads are MIME-verified, decoded and re-encoded, dimension-bounded, and written through a same-directory temporary file after checking that the destination directory is not a symlink escape. The Android-specific read/write behaviour still requires verification on the actual phone.

Older database-backed image mappings can be imported with `php scripts/migrate-website-image-settings.php` (dry run) and `php scripts/migrate-website-image-settings.php --apply`. The public catalogue GET no longer creates database tables or writes a manifest. The migration script needs only SELECT access to the legacy settings table and writes the manifest only when explicitly invoked with `--apply`.

## Cache policy

Private student photos are served with `Cache-Control: private, no-store` and are not persisted by the service worker. Do not add student photo URLs to the public asset cache. The public image cache policy under `public/images/.htaccess` applies only to public website assets, not private student records.
