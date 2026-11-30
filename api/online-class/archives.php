<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/helpers/online-class.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/helpers/online-class-archives.php';
require_once __DIR__ . '/../../app/helpers/activity-log.php';
require_once __DIR__ . '/../attendance/_common.php';

onlineClassStaffAccess();
$pdo = db();
$terms = ['First Term', 'Second Term', 'Third Term'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_GET['action'] ?? '');
$validLevel = static function ($value) use ($pdo): int {
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if (!$id || !$pdo->query('SELECT 1 FROM online_class_levels WHERE id=' . (int) $id . ' LIMIT 1')->fetchColumn()) {
        onlineClassJsonError(422, 'Choose a valid Online Learning level.');
    }
    return (int) $id;
};
$archiveJson = static function (array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
if ($method === 'GET' && $action === 'list') {
    requireSeniorAdmin();
    $stmt = $pdo->query("SELECT a.id,a.archive_type,a.destination,a.level_id,l.name AS level_name,a.academic_session,a.term,a.record_count,a.coverage_start,a.coverage_end,a.is_released,a.payload_sha256,a.created_at,ad.name AS created_by_name FROM online_class_archives a JOIN online_class_levels l ON l.id=a.level_id JOIN admins ad ON ad.id=a.created_by WHERE a.destination='online' ORDER BY a.created_at DESC,a.id DESC");
    $archiveJson(['success' => true, 'archives' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}
if ($method !== 'POST') {
    http_response_code(405);
    $archiveJson(['success' => false, 'message' => 'Use GET or POST.'], 405);
}
attendanceRequireSafePost();
requireSeniorAdmin();
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) $archiveJson(['success' => false, 'message' => 'Invalid archive request.'], 400);
$action = (string) ($input['action'] ?? 'backup');
$levelId = $validLevel($input['level_id'] ?? 0);
$adminId = (int) ($_SESSION['admin_id'] ?? 0);
$password = (string) ($input['password'] ?? '');
$filePassword = (string) ($input['file_password'] ?? '');
if ($password === '' || strlen($password) > 4096) $archiveJson(['success' => false, 'message' => 'Enter your administrator password to continue.'], 422);
$verify = $pdo->prepare('SELECT password_hash FROM admins WHERE id=? AND is_active=1 AND is_frozen=0 LIMIT 1');
$verify->execute([$adminId]);
$hash = (string) $verify->fetchColumn();
if ($hash === '' || !password_verify($password, $hash)) $archiveJson(['success' => false, 'message' => 'Administrator password is incorrect.'], 403);
if ($action === 'import_device_backup') {
    if ($filePassword === '' || strlen($filePassword) > 4096 || hash_equals($password,$filePassword)) $archiveJson(['success'=>false,'message'=>'Enter the separate backup-file password used when this file was created.'],422);
    $encoded = (string) ($input['file_payload'] ?? '');
    $providedHash = strtolower(trim((string) ($input['file_sha256'] ?? '')));
    if ($encoded === '' || strlen($encoded) > 7000000 || !preg_match('/^[a-f0-9]{64}$/', $providedHash)) {
        $archiveJson(['success'=>false,'message'=>'Choose a valid encrypted backup file (maximum 5 MB).'],422);
    }
    $file = base64_decode($encoded, true);
    if (!is_string($file) || strlen($file) < 52 || !hash_equals($providedHash,hash('sha256',$file)) || !in_array(substr($file,0,7), ['MOCBKP1', 'MOCBKP2'], true)) {
        $archiveJson(['success'=>false,'message'=>'The backup file is invalid or has been changed.'],422);
    }
    if (!function_exists('openssl_decrypt')) $archiveJson(['success'=>false,'message'=>'Server decryption support is unavailable.'],503);
    $compressed=onlineClassArchiveDecrypt($file,$filePassword);
    if (!is_string($compressed)) $archiveJson(['success'=>false,'message'=>'The backup password is incorrect or the file is damaged.'],403);
    $payloadData=onlineClassArchiveDecode($compressed);
    if (!is_array($payloadData) || ($payloadData['format']??'')!=='markaz-online-class-archive-v1' || !in_array(($payloadData['type']??''),['attendance','results'],true) || (int)($payloadData['level_id']??0)!==$levelId) {
        $archiveJson(['success'=>false,'message'=>'The decrypted backup does not match the selected level or supported archive format.'],422);
    }
    $type=(string)$payloadData['type'];
    $session=$type==='results'?trim((string)($payloadData['academic_session']??'')):null;
    $term=$type==='results'?(string)($payloadData['term']??''):null;
    if ($type==='results' && (!preg_match('/^\\d{4}\\/\\d{4}$/',(string)$session) || !in_array($term,$terms,true) || !is_array($payloadData['students']??null) || !is_array($payloadData['results']??null))) {
        $archiveJson(['success'=>false,'message'=>'The results backup has invalid academic-period information.'],422);
    }
    if ($type==='attendance' && !is_array($payloadData['records']??null)) $archiveJson(['success'=>false,'message'=>'The attendance backup is incomplete.'],422);
    $rows=$type==='attendance'?$payloadData['records']:$payloadData['results'];
    $coverageStart=null;$coverageEnd=null;
    foreach($rows as $row){if(!is_array($row))$archiveJson(['success'=>false,'message'=>'The backup contains an invalid record.'],422);if($type==='results'&&!isset($row['student_id']))$archiveJson(['success'=>false,'message'=>'A results backup record is missing its student reference.'],422);}
    if($type==='attendance' && $rows){
        $dates=array_column($rows,'attendance_date');
        foreach($dates as $date){if(!is_string($date)||!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date))$archiveJson(['success'=>false,'message'=>'The attendance backup contains an invalid date.'],422);}
        $coverageStart=min($dates);$coverageEnd=max($dates);
    }
    $released=$type==='results' && !empty($payloadData['is_released'])?1:0;
    $sha=hash('sha256',$compressed);
    $duplicate=$pdo->prepare("SELECT id FROM online_class_archives WHERE destination='online' AND payload_sha256=? LIMIT 1");
    $duplicate->execute([$sha]);
    $existingArchiveId=(int)$duplicate->fetchColumn();
    if($existingArchiveId>0)$archiveJson(['success'=>true,'message'=>'This exact backup is already stored online. No duplicate was created.','archive_id'=>$existingArchiveId,'record_count'=>count($rows),'already_exists'=>true]);
    $pdo->beginTransaction();
    try {
        $insert=$pdo->prepare("INSERT INTO online_class_archives (archive_type,destination,level_id,academic_session,term,record_count,coverage_start,coverage_end,is_released,payload,payload_sha256,created_by) VALUES (?,'online',?,?,?,?,?,?,?,?,?,?)");
        $insert->execute([$type,$levelId,$session,$term,count($rows),$coverageStart,$coverageEnd,$released,$compressed,$sha,$adminId]);
        $archiveId=(int)$pdo->lastInsertId();
        $pdo->commit();
        markazRecordActivitySafely(
            $pdo,
            $adminId,
            currentAdminRole(),
            'online_class_archive_imported',
            'online_class_archive',
            $archiveId,
            ['archive_type' => $type, 'level_id' => $levelId, 'record_count' => count($rows)]
        );
        $archiveJson(['success'=>true,'message'=>'Encrypted device backup uploaded as a new online archive. The original device file remains unchanged.','archive_id'=>$archiveId,'record_count'=>count($rows)],201);
    } catch (Throwable $error) {
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('Online Learning backup import failed: '.$error->getMessage());
        $archiveJson(['success'=>false,'message'=>'The backup could not be added online. No existing archive was replaced.'],500);
    }
}
if ($action === 'download') {
    if ($filePassword === '' || strlen($filePassword) > 4096 || hash_equals($password,$filePassword)) $archiveJson(['success'=>false,'message'=>'Enter a separate password to encrypt the downloaded backup file.'],422);
    $archiveId = filter_var($input['archive_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$archiveId) $archiveJson(['success'=>false,'message'=>'Choose a valid online backup.'],422);
    $stmt=$pdo->prepare("SELECT payload,payload_sha256,archive_type,level_id,academic_session,term FROM online_class_archives WHERE id=? AND destination='online' LIMIT 1");
    $stmt->execute([$archiveId]);
    $saved=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$saved || (int)$saved['level_id'] !== $levelId || !hash_equals((string)$saved['payload_sha256'],hash('sha256',(string)$saved['payload']))) $archiveJson(['success'=>false,'message'=>'The selected backup is unavailable or failed its integrity check.'],404);
    $encrypted=onlineClassArchiveEncrypt((string)$saved['payload'],$filePassword);
    markazRecordActivitySafely(
        $pdo,
        $adminId,
        currentAdminRole(),
        'online_class_archive_downloaded',
        'online_class_archive',
        (int) $archiveId,
        ['archive_type' => (string) $saved['archive_type'], 'level_id' => $levelId]
    );
    $archiveJson(['success'=>true,'message'=>'Encrypted backup file is ready.','filename'=>'markaz-online-'.$saved['archive_type'].'-archive-'.$archiveId.'.mocbackup','mime'=>'application/vnd.markaz.online-class-backup','payload'=>$encrypted['payload'],'sha256'=>$encrypted['sha256']]);
}
if (in_array($action, ['clear_attendance', 'clear_results'], true)) {
    if (($input['confirm_clear'] ?? false) !== true) $archiveJson(['success'=>false,'message'=>'Explicit clear confirmation is required.'],422);
    $typeToClear = $action === 'clear_attendance' ? 'attendance' : 'results';
    $sessionToClear = trim((string) ($input['academic_session'] ?? ''));
    $termToClear = (string) ($input['term'] ?? '');
    if ($typeToClear === 'results' && (!preg_match('/^\\d{4}\\/\\d{4}$/', $sessionToClear) || !in_array($termToClear, $terms, true))) {
        $archiveJson(['success'=>false,'message'=>'Choose the exact academic session and term to clear.'],422);
    }
    $pdo->beginTransaction();
    try {
        if ($typeToClear === 'attendance') {
            $delete = $pdo->prepare('DELETE a FROM online_class_attendance a JOIN online_class_students s ON s.id=a.student_id WHERE s.level_id=?');
            $delete->execute([$levelId]);
        } else {
            $delete = $pdo->prepare('DELETE r FROM online_class_results r JOIN online_class_students s ON s.id=r.student_id WHERE s.level_id=? AND r.academic_session=? AND r.term=?');
            $delete->execute([$levelId,$sessionToClear,$termToClear]);
            $pdo->prepare('DELETE FROM online_class_result_releases WHERE level_id=? AND academic_session=? AND term=? AND is_released=1')->execute([$levelId,$sessionToClear,$termToClear]);
        }
        $affected = $delete->rowCount();
        $pdo->commit();
        markazRecordActivitySafely(
            $pdo,
            $adminId,
            currentAdminRole(),
            $typeToClear === 'attendance' ? 'online_class_attendance_cleared' : 'online_class_results_cleared',
            'online_class_level',
            $levelId,
            ['academic_session' => $sessionToClear, 'term' => $termToClear, 'deleted_count' => $affected]
        );
        $archiveJson(['success'=>true,'message'=>$typeToClear === 'attendance' ? 'Attendance records for the selected level have been cleared. Existing backups remain untouched.' : 'Only the selected level, academic session and term results have been cleared. Existing archives remain available.','deleted_count'=>$affected]);
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Online Learning clear failed: '.$error->getMessage());
        $archiveJson(['success'=>false,'message'=>'The clear operation failed. No partial changes were kept.'],500);
    }
}
if ($action !== 'backup') $archiveJson(['success'=>false,'message'=>'Unknown archive action.'],422);
$type = (string) ($input['archive_type'] ?? '');
$destination = (string) ($input['destination'] ?? 'online');
if (!in_array($type, ['attendance', 'results'], true) || !in_array($destination, ['online', 'device'], true)) $archiveJson(['success' => false, 'message' => 'Choose a valid backup type and destination.'], 422);
$session = trim((string) ($input['academic_session'] ?? ''));
$term = (string) ($input['term'] ?? '');
if ($type === 'results' && (!preg_match('/^\d{4}\/\d{4}$/', $session) || !in_array($term, $terms, true))) $archiveJson(['success' => false, 'message' => 'Choose a valid academic session and term.'], 422);
if ($type === 'attendance') { $session = null; $term = null; }
$pdo->beginTransaction();
try {
    if ($type === 'attendance') {
        $stmt = $pdo->prepare('SELECT a.id,a.student_id,s.admission_number,s.first_name,s.middle_name,s.last_name,s.section,a.attendance_date,a.status,a.remarks,a.marked_by,a.created_at,a.updated_at FROM online_class_attendance a JOIN online_class_students s ON s.id=a.student_id WHERE s.level_id=? ORDER BY a.attendance_date,s.last_name,s.first_name');
        $stmt->execute([$levelId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $payloadData = ['format'=>'markaz-online-class-archive-v1','type'=>'attendance','level_id'=>$levelId,'created_at'=>date(DATE_ATOM),'records'=>$rows];
        $released = 0;
        $coverageStart = $rows ? min(array_column($rows, 'attendance_date')) : null;
        $coverageEnd = $rows ? max(array_column($rows, 'attendance_date')) : null;
    } else {
        $students = $pdo->prepare('SELECT id,admission_number,first_name,middle_name,last_name,section,level_id FROM online_class_students WHERE level_id=? ORDER BY last_name,first_name');
        $students->execute([$levelId]);
        $results = $pdo->prepare('SELECT r.id,r.student_id,r.subject_id,s.admission_number,s.first_name,s.middle_name,s.last_name,sub.name AS subject_name,r.attendance_score,r.test_score,r.exam_score,r.teacher_remark,r.director_remark,r.created_at,r.updated_at FROM online_class_results r JOIN online_class_students s ON s.id=r.student_id JOIN online_class_subjects sub ON sub.id=r.subject_id WHERE s.level_id=? AND r.academic_session=? AND r.term=? ORDER BY s.last_name,s.first_name,sub.sort_order,sub.name');
        $results->execute([$levelId,$session,$term]);
        $releaseStmt = $pdo->prepare('SELECT is_released FROM online_class_result_releases WHERE level_id=? AND academic_session=? AND term=? LIMIT 1');
        $releaseStmt->execute([$levelId,$session,$term]);
        $released = (int) $releaseStmt->fetchColumn();
        $levelSnapshotStmt=$pdo->prepare('SELECT id,name,tutor_name,task_one_name,task_two_name,memorization_portion,first_term_resumption,second_term_resumption,third_term_resumption FROM online_class_levels WHERE id=? LIMIT 1');
        $levelSnapshotStmt->execute([$levelId]);
        $levelSnapshot=$levelSnapshotStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $signatureRows=$pdo->query("SELECT CASE setting_key
            WHEN 'result_footer_class_teacher_signature' THEN 'teacher_text'
            WHEN 'result_footer_director_signature' THEN 'director_text'
            WHEN 'result_footer_class_teacher_image' THEN 'teacher_image'
            WHEN 'result_footer_director_image' THEN 'director_image'
            WHEN 'result_footer_signature_date' THEN 'date'
            END AS setting_key,setting_value
            FROM markaz_app_settings
            WHERE setting_key IN ('result_footer_class_teacher_signature','result_footer_director_signature','result_footer_class_teacher_image','result_footer_director_image','result_footer_signature_date')")->fetchAll(PDO::FETCH_KEY_PAIR);
        $signatureSnapshot=['teacher_image'=>$signatureRows['teacher_image']??'','teacher_text'=>$signatureRows['teacher_text']??'','director_image'=>$signatureRows['director_image']??'','director_text'=>$signatureRows['director_text']??'','date'=>$signatureRows['date']??''];
        $coverageStart = null;
        $coverageEnd = null;
        $payloadData = ['format'=>'markaz-online-class-archive-v1','type'=>'results','level_id'=>$levelId,'academic_session'=>$session,'term'=>$term,'is_released'=>$released,'created_at'=>date(DATE_ATOM),'level'=>$levelSnapshot,'signatures'=>$signatureSnapshot,'students'=>$students->fetchAll(PDO::FETCH_ASSOC),'results'=>$results->fetchAll(PDO::FETCH_ASSOC)];
    }
    $compressed = onlineClassArchiveCompress($payloadData);
    $sha = hash('sha256', $compressed);
    if ($destination === 'online') {
        $insert = $pdo->prepare('INSERT INTO online_class_archives (archive_type,destination,level_id,academic_session,term,record_count,coverage_start,coverage_end,is_released,payload,payload_sha256,created_by) VALUES (?,\'online\',?,?,?,?,?,?,?,?,?,?)');
        $insert->execute([$type,$levelId,$session,$term,count($type === 'attendance' ? $payloadData['records'] : $payloadData['results']),$coverageStart,$coverageEnd,$released,$compressed,$sha,$adminId]);
        $archiveId = (int) $pdo->lastInsertId();
        $recordCount = count($type === 'attendance' ? $payloadData['records'] : $payloadData['results']);
        $pdo->commit();
        markazRecordActivitySafely(
            $pdo,
            $adminId,
            currentAdminRole(),
            'online_class_archive_created',
            'online_class_archive',
            $archiveId,
            ['archive_type' => $type, 'level_id' => $levelId, 'record_count' => $recordCount]
        );
        $archiveJson(['success'=>true,'message'=>'Protected online backup saved. It is now listed in Backup Records.','archive_id'=>$archiveId,'record_count'=>$recordCount],201);
    }
    if ($filePassword === '' || strlen($filePassword) > 4096 || hash_equals($password,$filePassword)) throw new RuntimeException('Enter a separate password to encrypt the device backup file.');
    $encrypted=onlineClassArchiveEncrypt($compressed,$filePassword);
    $recordCount = count($type === 'attendance' ? $payloadData['records'] : $payloadData['results']);
    $pdo->commit();
    markazRecordActivitySafely(
        $pdo,
        $adminId,
        currentAdminRole(),
        'online_class_archive_exported',
        'online_class_level',
        $levelId,
        ['archive_type' => $type, 'record_count' => $recordCount]
    );
    $archiveJson(['success'=>true,'message'=>'Encrypted device backup is ready to download. Keep the password safe; the file is not stored online.','filename'=>'markaz-online-'.$type.'-level-'.$levelId.'-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.mocbackup','mime'=>'application/vnd.markaz.online-class-backup','sha256'=>$encrypted['sha256'],'payload'=>$encrypted['payload'],'record_count'=>$recordCount]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Online Learning archive failed: ' . $error->getMessage());
    $archiveJson(['success'=>false,'message'=>'The backup could not be completed. No active records were changed.'],500);
}
