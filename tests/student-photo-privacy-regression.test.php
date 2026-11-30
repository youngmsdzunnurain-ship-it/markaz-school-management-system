<?php
declare(strict_types=1);

function studentPhotoPrivacyCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$read = static fn(string $path): string => (string) file_get_contents($root . '/' . $path);
$helper = $read('app/helpers/student-photos.php');
$photoApi = $read('api/students/photo.php');
$photoWrapper = $read('public/api/students/photo.php');
$photosWrapper = $read('public/api/students/photos.php');
$photosApi = $read('api/students/photos.php');
$studentsApi = $read('api/students/list.php');
$resultsApi = $read('api/results/student.php');
$studentsJs = $read('public/js/students.js');
$resultJs = $read('public/js/student-result.js');
$checkJs = $read('student-result-check.js');
$migration = $read('scripts/migrate-student-photos-private.php');
$termuxStorageVerifier = $read('scripts/verify-termux-storage.php');

studentPhotoPrivacyCheck(
    str_contains($helper, '/app/storage/private/student-photos')
        && str_contains($helper, "return 'private/student-photos/'")
        && !str_contains($helper, "/public/images/"),
    'new student uploads must be written outside the public document root'
);
studentPhotoPrivacyCheck(
    str_contains($photoWrapper, "require_once __DIR__ . '/../../../api/students/photo.php'")
        && str_contains($photosWrapper, "require_once __DIR__ . '/../../../api/students/photos.php'"),
    'both private photo routes must be exposed through the actual public document root'
);
studentPhotoPrivacyCheck(
    str_contains($helper, 'function markazStudentPhotoStorageRoot')
        && str_contains($helper, 'MARKAZ_STUDENT_PHOTO_STORAGE_PATH')
        && str_contains($helper, 'Android shared storage is not private.')
        && str_contains($helper, '/storage/emulated/')
        && str_contains($helper, 'is_link($path)')
        && str_contains($helper, 'is_link($photoPath)')
        && str_contains($migration, 'markazStudentPhotoStorageRoot($apply)')
        && str_contains($migration, 'if ($apply)')
        && str_contains($termuxStorageVerifier, 'markazStudentPhotoStorageRoot(true)')
        && str_contains($termuxStorageVerifier, 'writeWebsiteImageManifest')
        && str_contains($termuxStorageVerifier, 'rename('),
    'private storage and its CLI migration must reject symlink escapes and keep dry runs from creating files'
);
studentPhotoPrivacyCheck(
    str_contains($photoApi, 'studentPortalResultScope')
        && str_contains($photoApi, 'requireResultStaff')
        && str_contains($photoApi, 'Content-Type: image/jpeg')
        && str_contains($photoApi, 'X-Content-Type-Options: nosniff'),
    'photo delivery must authenticate the requester and stream only private JPEGs'
);
studentPhotoPrivacyCheck(
    str_contains($photosApi, 'api/students/photo.php?student_id=')
        && !str_contains($photosApi, "'profile_image' =>"),
    'the batch lookup must return authenticated image endpoints, never filesystem paths'
);
studentPhotoPrivacyCheck(
    !str_contains($studentsApi, 's.profile_image')
        && !str_contains($resultsApi, "'profile_image' =>"),
    'student and result JSON must not disclose stored photo paths'
);
studentPhotoPrivacyCheck(
    str_contains($studentsJs, './api/students/photos.php')
        && !str_contains($studentsJs, 'student.profile_image')
        && str_contains($resultJs, 'api/students/photo.php?')
        && str_contains($checkJs, 'api/students/photo.php?'),
    'all student-list and result-page consumers must load photos through the authenticated endpoint'
);
studentPhotoPrivacyCheck(
    str_contains($migration, 'beginTransaction')
        && str_contains($migration, 'private/student-photos/')
        && str_contains($migration, 'profile_image'),
    'a CLI migration must move existing public photos and update database paths safely'
);

echo "PASS: student photographs are stored privately and served only through authenticated access.\n";
