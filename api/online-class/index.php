<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/helpers/online-class.php';
require_once __DIR__ . '/../attendance/_common.php';
onlineClassStaffAccess();
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string)($_GET['action'] ?? '');
$terms = ['First Term','Second Term','Third Term'];
$levelStmt = $pdo->query('SELECT * FROM online_class_levels WHERE is_active = 1 ORDER BY sort_order, id');
$levels = $levelStmt->fetchAll(PDO::FETCH_ASSOC);
$levelIds = array_map(static fn($row)=>(int)$row['id'], $levels);
$validLevel = static function($value) use ($levelIds): int {
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if (!$id || !in_array((int)$id, $levelIds, true)) onlineClassJsonError(422,'Choose a valid Online Learning level.');
    return (int)$id;
};
if ($method === 'GET') {
    if ($action === 'portal_options') {
        $activeLevels = $pdo->query('SELECT id, name FROM online_class_levels WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
        $sections = $pdo->query('SELECT DISTINCT s.level_id, s.section FROM online_class_students s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1 WHERE s.is_active=1 ORDER BY s.section')->fetchAll(PDO::FETCH_ASSOC);
        onlineClassJson(['success'=>true,'levels'=>$activeLevels,'sections'=>$sections,'terms'=>$terms]);
    }
    if ($action === 'portal_access') {
        $value = $pdo->query("SELECT setting_value FROM settings WHERE setting_key='online_class_student_access' LIMIT 1")->fetchColumn();
        onlineClassJson(['success'=>true,'enabled'=>in_array(strtolower(trim((string)$value)),['1','true','yes','on'],true)]);
    }
    if ($action === 'footer_settings') {
        $stmt=$pdo->prepare('SELECT setting_key,setting_value FROM settings WHERE setting_key IN (?,?,?,?,?)');
        $stmt->execute(['class_teacher_signature','director_signature','class_teacher_signature_image','director_signature_image','result_signature_date']);
        $settings=[]; foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $settings[$row['setting_key']]=$row['setting_value']??'';
        onlineClassJson(['success'=>true,'settings'=>$settings]);
    }
    if ($action === 'bootstrap') {
        $subjects = $pdo->query('SELECT s.*, l.name AS level_name FROM online_class_subjects s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1 ORDER BY l.sort_order,s.sort_order,s.name')->fetchAll(PDO::FETCH_ASSOC);
        $counts = $pdo->query('SELECT level_id, COUNT(*) AS total FROM online_class_students WHERE is_active=1 GROUP BY level_id')->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($levels as &$level) {
            $level['id'] = (int) $level['id'];
            $level['student_count'] = (int) ($counts[$level['id']] ?? 0);
        }
        unset($level);
        $signatureStmt = $pdo->query("SELECT CASE setting_key
            WHEN 'result_footer_class_teacher_signature' THEN 'class_teacher_signature'
            WHEN 'result_footer_director_signature' THEN 'director_signature'
            WHEN 'result_footer_class_teacher_image' THEN 'class_teacher_signature_image'
            WHEN 'result_footer_director_image' THEN 'director_signature_image'
            WHEN 'result_footer_signature_date' THEN 'result_signature_date'
            END AS setting_key, setting_value
            FROM markaz_app_settings
            WHERE setting_key IN ('result_footer_class_teacher_signature', 'result_footer_director_signature', 'result_footer_class_teacher_image', 'result_footer_director_image', 'result_footer_signature_date')");
        $signatureRows = $signatureStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        onlineClassJson([
            'success' => true,
            'levels' => $levels,
            'subjects' => $subjects,
            'terms' => $terms,
            'signatures' => [
                'teacher' => $signatureRows['class_teacher_signature_image'] ?? '',
                'teacher_text' => $signatureRows['class_teacher_signature'] ?? '',
                'director' => $signatureRows['director_signature_image'] ?? '',
                'director_text' => $signatureRows['director_signature'] ?? '',
                'date' => $signatureRows['result_signature_date'] ?? ''
            ]
        ]);
    }
    if ($action === 'subjects') {
        $levelId = $validLevel($_GET['level_id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT id, level_id, name, sort_order, is_active
             FROM online_class_subjects
             WHERE level_id = ? AND is_active = 1
             ORDER BY sort_order, name'
        );
        $stmt->execute([$levelId]);
        onlineClassJson(['success' => true, 'subjects' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }
    if ($action === 'students') {
        $levelId = isset($_GET['level_id']) && $_GET['level_id']!=='' ? $validLevel($_GET['level_id']) : null;
        $sql='SELECT s.id,s.admission_number,s.first_name,s.middle_name,s.last_name,s.gender,s.level_id,s.section,l.name AS level_name,s.email,s.phone,s.is_active,s.created_at FROM online_class_students s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1';
        if ($levelId) { $stmt=$pdo->prepare($sql.' WHERE s.level_id=? ORDER BY s.last_name,s.first_name'); $stmt->execute([$levelId]); }
        else { $stmt=$pdo->query($sql.' ORDER BY l.sort_order,s.last_name,s.first_name'); }
        onlineClassJson(['success'=>true,'students'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }
    if ($action === 'attendance') {
        $date=(string)($_GET['date'] ?? date('Y-m-d'));
        $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if (!$dt || $dt->format('Y-m-d')!==$date) onlineClassJsonError(422,'Choose a valid attendance date.');
        $levelId=isset($_GET['level_id'])&&$_GET['level_id']!==''?$validLevel($_GET['level_id']):null;
        $sql='SELECT s.id,s.admission_number,s.first_name,s.last_name,l.name AS level_name,a.status,a.remarks FROM online_class_students s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1 LEFT JOIN online_class_attendance a ON a.student_id=s.id AND a.attendance_date=? WHERE s.is_active=1';
        if($levelId){$stmt=$pdo->prepare($sql.' AND s.level_id=? ORDER BY l.sort_order,s.last_name,s.first_name');$stmt->execute([$date,$levelId]);}
        else{$stmt=$pdo->prepare($sql.' ORDER BY l.sort_order,s.last_name,s.first_name');$stmt->execute([$date]);}
        onlineClassJson(['success'=>true,'date'=>$date,'students'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }
    if ($action === 'results') {
        $levelId=$validLevel($_GET['level_id'] ?? 0);
        $session=trim((string)($_GET['academic_session'] ?? ''));
        $term=(string)($_GET['term'] ?? 'First Term');
        if(!preg_match('/^\d{4}\/\d{4}$/',$session)||!in_array($term,$terms,true)) onlineClassJsonError(422,'Choose a valid academic session and term.');
        $stmt=$pdo->prepare('SELECT s.id,s.id AS student_id,s.admission_number,s.first_name,s.middle_name,s.last_name,sub.id AS subject_id,sub.name AS subject_name,r.attendance_score,r.test_score,r.exam_score,r.teacher_remark,r.director_remark FROM online_class_students s JOIN online_class_subjects sub ON sub.level_id=s.level_id AND sub.is_active=1 LEFT JOIN online_class_results r ON r.student_id=s.id AND r.subject_id=sub.id AND r.academic_session=? AND r.term=? WHERE s.level_id=? AND s.is_active=1 ORDER BY s.last_name,s.first_name,sub.sort_order,sub.name');
        $stmt->execute([$session,$term,$levelId]);
        $release=$pdo->prepare('SELECT is_released FROM online_class_result_releases WHERE level_id=? AND academic_session=? AND term=?');
        $release->execute([$levelId,$session,$term]);
        onlineClassJson(['success'=>true,'results'=>$stmt->fetchAll(PDO::FETCH_ASSOC),'is_released'=>(bool)$release->fetchColumn(),'level_id'=>$levelId,'academic_session'=>$session,'term'=>$term]);
    }
    onlineClassJsonError(404,'Unknown Online Learning request.');
}
if ($method !== 'POST') onlineClassJsonError(405,'Use GET or POST.');
attendanceRequireSafePost();
$data=onlineClassInput();
$staffId=(int)($_SESSION['admin_id'] ?? 0);
if($action==='set_portal_access'){
    $enabled=filter_var($data['enabled']??false,FILTER_VALIDATE_BOOLEAN)?'1':'0';
    $stmt=$pdo->prepare("INSERT INTO settings(setting_key,setting_value,setting_type) VALUES('online_class_student_access',?,'boolean') ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_type='boolean'");
    $stmt->execute([$enabled]);
    onlineClassJson(['success'=>true,'message'=>$enabled==='1'?'Online Learning student login has been enabled.':'Online Learning student login has been disabled.']);
}
if($action==='create_level'){
    $name=trim((string)($data['name']??''));
    if($name===''||mb_strlen($name)>40) onlineClassJsonError(422,'Enter a level name (maximum 40 characters).');
    $sort=(int)$pdo->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM online_class_levels')->fetchColumn();
    try{$stmt=$pdo->prepare('INSERT INTO online_class_levels(name,sort_order) VALUES(?,?)');$stmt->execute([$name,$sort]);}
    catch(PDOException $e){if((string)$e->getCode()==='23000') onlineClassJsonError(409,'That level already exists.');throw $e;}
    onlineClassJson(['success'=>true,'message'=>'New Online Learning level created.','level'=>['id'=>(int)$pdo->lastInsertId(),'name'=>$name,'sort_order'=>$sort]],201);
}
if($action==='archive_level'){
    requireSeniorAdmin();
    $id=$validLevel($data['id']??0);
    $pdo->beginTransaction();
    try{
        $activeIds=array_map('intval',$pdo->query('SELECT id FROM online_class_levels WHERE is_active=1 FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
        if(count($activeIds)<=1){
            $pdo->rollBack();
            onlineClassJsonError(409,'At least one active Online Learning level must remain.');
        }
        if(!in_array($id,$activeIds,true)){
            $pdo->rollBack();
            onlineClassJsonError(404,'The selected level is no longer active.');
        }
        $stmt=$pdo->prepare('UPDATE online_class_levels SET is_active=0 WHERE id=? AND is_active=1');
        $stmt->execute([$id]);
        if($stmt->rowCount()!==1){
            $pdo->rollBack();
            onlineClassJsonError(409,'The level could not be archived. Refresh and try again.');
        }
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
    onlineClassJson(['success'=>true,'message'=>'Level archived. It has been removed from Online Learning and the student result checker. Student accounts, attendance, results and backups have been retained.']);
}
if($action==='save_level'){
    $id=$validLevel($data['id']??0);
    $tutor=trim((string)($data['tutor_name']??''));
    $task1=trim((string)($data['task_one_name']??'Task One'));
    $task2=trim((string)($data['task_two_name']??'Task Two'));
    $portion=trim((string)($data['memorization_portion']??''));
    foreach([$tutor,$task1,$task2,$portion] as $v) if(strlen($v)>255) onlineClassJsonError(422,'A setting is too long.');
    $dates=[];
    foreach(['first_term_resumption','second_term_resumption','third_term_resumption'] as $key){
        $v=trim((string)($data[$key]??''));
        if($v!==''){ $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v); if(!$d||$d->format('Y-m-d')!==$v) onlineClassJsonError(422,'Enter valid resumption dates.'); }
        $dates[]=$v===''?null:$v;
    }
    $stmt=$pdo->prepare('UPDATE online_class_levels SET tutor_name=?,task_one_name=?,task_two_name=?,memorization_portion=?,first_term_resumption=?,second_term_resumption=?,third_term_resumption=? WHERE id=?');
    $stmt->execute([$tutor?:null,$task1?:'Task One',$task2?:'Task Two',$portion?:null,...$dates,$id]);
    onlineClassJson(['success'=>true,'message'=>'Level settings saved.']);
}
if($action==='save_subject'){
    $id=filter_var($data['id']??null,FILTER_VALIDATE_INT);
    $levelId=$validLevel($data['level_id']??0);
    $name=trim((string)($data['name']??''));
    if($name===''||mb_strlen($name)>150) onlineClassJsonError(422,'Enter a subject name (maximum 150 characters).');
    $sort=max(0,(int)($data['sort_order']??0));
    if($id){$stmt=$pdo->prepare('UPDATE online_class_subjects SET level_id=?,name=?,sort_order=? WHERE id=?');$stmt->execute([$levelId,$name,$sort,$id]);}
    else{$stmt=$pdo->prepare('INSERT INTO online_class_subjects(level_id,name,sort_order) VALUES(?,?,?)');$stmt->execute([$levelId,$name,$sort]);}
    onlineClassJson(['success'=>true,'message'=>'Subject saved.']);
}
if($action==='set_student_status'){
    $id=filter_var($data['id']??null,FILTER_VALIDATE_INT);
    $active=filter_var($data['is_active']??null,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
    if(!$id||$active===null) onlineClassJsonError(422,'Choose a valid student and account status.');
    $exists=$pdo->prepare('SELECT s.id FROM online_class_students s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1 WHERE s.id=? LIMIT 1');
    $exists->execute([$id]);
    if(!$exists->fetchColumn()) onlineClassJsonError(404,'Online Learning student not found.');
    $stmt=$pdo->prepare('UPDATE online_class_students SET is_active=? WHERE id=?');
    $stmt->execute([$active?1:0,$id]);
    onlineClassJson(['success'=>true,'message'=>$active?'Online student account reactivated.':'Online student account deactivated.','is_active'=>$active?1:0]);
}
if($action==='save_student'){
    $id=filter_var($data['id']??null,FILTER_VALIDATE_INT);
    $levelId=$validLevel($data['level_id']??0);
    $first=trim((string)($data['first_name']??''));$middle=trim((string)($data['middle_name']??''));$last=trim((string)($data['last_name']??''));
    $gender=(string)($data['gender']??'');
    $section=trim((string)($data['section']??''));
    if($section===''||mb_strlen($section)>80) onlineClassJsonError(422,'Enter a valid student section (maximum 80 characters).');
    if($first===''||$last===''||mb_strlen($first)>100||mb_strlen($last)>100||($gender!==''&&!in_array($gender,['Male','Female'],true))) onlineClassJsonError(422,'Enter a valid student name and gender.');
    $email=trim((string)($data['email']??''));$phone=trim((string)($data['phone']??''));
    if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)) onlineClassJsonError(422,'Enter a valid email address.');
    if($id){
        $stmt=$pdo->prepare('UPDATE online_class_students SET first_name=?,middle_name=?,last_name=?,gender=?,level_id=?,section=?,email=?,phone=?,is_active=COALESCE(?,is_active) WHERE id=?');
        $active = array_key_exists('is_active', $data) ? (filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : null;
        $stmt->execute([$first,$middle?:null,$last,$gender?:null,$levelId,$section,$email?:null,$phone?:null,$active,$id]);
        $verify=$pdo->prepare('SELECT id,admission_number,first_name,middle_name,last_name,gender,level_id,section,email,phone,is_active FROM online_class_students WHERE id=? LIMIT 1');
        $verify->execute([$id]);
        $updated=$verify->fetch(PDO::FETCH_ASSOC);
        if(!$updated) onlineClassJsonError(404,'Online Learning student not found after saving.');
        onlineClassJson(['success'=>true,'message'=>'Online student details saved successfully.','student'=>$updated]);
    }
    $password='M'.bin2hex(random_bytes(6)).'!';
    $pdo->beginTransaction();
    try{
        $stmt=$pdo->prepare("INSERT INTO online_class_students(admission_number,first_name,middle_name,last_name,gender,level_id,section,email,phone,password_hash) VALUES(?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute(['PENDING-'.bin2hex(random_bytes(8)),$first,$middle?:null,$last,$gender?:null,$levelId,$section,$email?:null,$phone?:null,password_hash($password,PASSWORD_DEFAULT)]);
        $newId=(int)$pdo->lastInsertId();
        $admission='MOC-'.date('Y').'-'.str_pad((string)$newId,6,'0',STR_PAD_LEFT);
        $pdo->prepare('UPDATE online_class_students SET admission_number=? WHERE id=?')->execute([$admission,$newId]);
        $pdo->commit();
        onlineClassJson(['success'=>true,'message'=>'Online student created. Give the learner their admission number, level and section for result lookup.','student'=>['id'=>$newId,'admission_number'=>$admission]],201);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
if($action==='save_attendance'){
    $date=(string)($data['date']??'');$dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    if(!$dt||$dt->format('Y-m-d')!==$date) onlineClassJsonError(422,'Choose a valid attendance date.');
    $records=$data['records']??null;if(!is_array($records)||!$records) onlineClassJsonError(422,'No attendance records were submitted.');
    $levelId=isset($data['level_id'])&&$data['level_id']!==''?$validLevel($data['level_id']):null;
    $rosterSql='SELECT s.id FROM online_class_students s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1 WHERE s.is_active=1'.($levelId?' AND s.level_id=?':'').' ORDER BY s.id';
    $rosterStmt=$pdo->prepare($rosterSql);$rosterStmt->execute($levelId?[$levelId]:[]);
    $roster=array_map('intval',$rosterStmt->fetchAll(PDO::FETCH_COLUMN));
    $ids=array_map('intval',array_keys($records));$submitted=$ids;sort($roster);sort($submitted);
    if($submitted!==$roster) onlineClassJsonError(409,'The selected Online Learning roster changed or is incomplete. Reload attendance before saving.');
    $placeholders=implode(',',array_fill(0,count($ids),'?'));
    $check=$pdo->prepare("SELECT s.id FROM online_class_students s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1 WHERE s.is_active=1 AND s.id IN ($placeholders)");$check->execute($ids);
    if(count($check->fetchAll(PDO::FETCH_COLUMN))!==count(array_unique($ids))) onlineClassJsonError(422,'An attendance student is invalid.');
    $save=$pdo->prepare('INSERT INTO online_class_attendance(student_id,attendance_date,status,remarks,marked_by) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),remarks=VALUES(remarks),marked_by=VALUES(marked_by)');
    $pdo->beginTransaction();try{foreach($records as $studentId=>$record){$status=(string)($record['status']??'');if(!in_array($status,['present','absent','late','excused'],true)) onlineClassJsonError(422,'Choose a valid attendance status for every student.');$save->execute([(int)$studentId,$date,$status,trim((string)($record['remarks']??''))?:null,$staffId]);}$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    onlineClassJson(['success'=>true,'message'=>'Online Learning attendance saved.']);
}
if($action==='save_result'){
    $studentId=filter_var($data['student_id']??null,FILTER_VALIDATE_INT);$subjectId=filter_var($data['subject_id']??null,FILTER_VALIDATE_INT);
    $session=trim((string)($data['academic_session']??''));$term=(string)($data['term']??'');
    if(!$studentId||!$subjectId||!preg_match('/^\d{4}\/\d{4}$/',$session)||!in_array($term,$terms,true)) onlineClassJsonError(422,'Choose a valid student, subject, session and term.');
    $scope=$pdo->prepare('SELECT s.id FROM online_class_students s JOIN online_class_levels l ON l.id=s.level_id AND l.is_active=1 JOIN online_class_subjects sub ON sub.level_id=s.level_id WHERE s.id=? AND sub.id=? AND s.is_active=1 AND sub.is_active=1');
    $scope->execute([$studentId,$subjectId]);if(!$scope->fetchColumn()) onlineClassJsonError(422,'That subject does not belong to this student’s level.');
    $scores=onlineClassValidateScores($data);
    $teacherRemark=trim((string)($data['teacher_remark']??''));
    $directorRemark='Mashallah, Barakallahu fi';
    if(!in_array(null,$scores,true)){
        $total=(float)$scores['attendance_score']+(float)$scores['test_score']+(float)$scores['exam_score'];
        $teacherRemark=onlineClassTutorRemark($total);
    }
    $stmt=$pdo->prepare('INSERT INTO online_class_results(student_id,subject_id,academic_session,term,attendance_score,test_score,exam_score,teacher_remark,director_remark,created_by,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE attendance_score=VALUES(attendance_score),test_score=VALUES(test_score),exam_score=VALUES(exam_score),teacher_remark=VALUES(teacher_remark),director_remark=VALUES(director_remark),updated_by=VALUES(updated_by)');
    $stmt->execute([$studentId,$subjectId,$session,$term,$scores['attendance_score'],$scores['test_score'],$scores['exam_score'],$teacherRemark?:null,$directorRemark?:null,$staffId,$staffId]);
    onlineClassJson(['success'=>true,'message'=>'Online Learning result saved.']);
}
if($action==='release_results'){
    $levelId=$validLevel($data['level_id']??0);$session=trim((string)($data['academic_session']??''));$term=(string)($data['term']??'');
    if(!preg_match('/^\d{4}\/\d{4}$/',$session)||!in_array($term,$terms,true)) onlineClassJsonError(422,'Choose a valid session and term.');
    $released=!empty($data['is_released'])?1:0;
    if ($released) {
        $studentCount = $pdo->prepare('SELECT COUNT(*) FROM online_class_students WHERE level_id = ? AND is_active = 1');
        $studentCount->execute([$levelId]);
        $subjectCount = $pdo->prepare('SELECT COUNT(*) FROM online_class_subjects WHERE level_id = ? AND is_active = 1');
        $subjectCount->execute([$levelId]);
        if ((int)$studentCount->fetchColumn() < 1 || (int)$subjectCount->fetchColumn() < 1) {
            onlineClassJsonError(409, 'Add at least one active student and one active subject before releasing results.');
        }
        $missing = $pdo->prepare('SELECT COUNT(*) FROM online_class_students s JOIN online_class_subjects sub ON sub.level_id = s.level_id AND sub.is_active = 1 LEFT JOIN online_class_results r ON r.student_id = s.id AND r.subject_id = sub.id AND r.academic_session = ? AND r.term = ? WHERE s.level_id = ? AND s.is_active = 1 AND (r.id IS NULL OR r.attendance_score IS NULL OR r.test_score IS NULL OR r.exam_score IS NULL)');
        $missing->execute([$session, $term, $levelId]);
        if ((int)$missing->fetchColumn() > 0) onlineClassJsonError(409, 'Complete all Attendance, Test and Final Examination scores for this level before releasing results.');
    }
    $stmt=$pdo->prepare('INSERT INTO online_class_result_releases(level_id,academic_session,term,is_released,released_by,released_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE is_released=VALUES(is_released),released_by=VALUES(released_by),released_at=VALUES(released_at)');
    $stmt->execute([$levelId,$session,$term,$released?:0,$released?$staffId:null,$released?date('Y-m-d H:i:s'):null]);
    onlineClassJson(['success'=>true,'message'=>$released?'Online Learning results released.':'Online Learning results hidden from students.']);
}
onlineClassJsonError(404,'Unknown Online Learning action.');
