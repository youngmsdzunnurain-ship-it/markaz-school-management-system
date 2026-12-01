<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/middleware/session.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function calendarJson(array $data,int $status=200): never { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function calendarInput(): array { $v=json_decode((string)file_get_contents('php://input'),true); if(!is_array($v)) calendarJson(['success'=>false,'message'=>'Invalid calendar request.'],400); return $v; }
function calendarCanManage(PDO $pdo,string $role,int $id): bool {
 if($role==='admin') return true;
 if($role!=='management') return false;
 $q=$pdo->prepare("SELECT is_allowed FROM account_permissions WHERE account_id=? AND permission_key='management_calendar' LIMIT 1");
 $q->execute([$id]); return (int)$q->fetchColumn()===1;
}
function calendarValidDate(string $v): bool { $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v); $e=DateTimeImmutable::getLastErrors(); return $d!==false&&($e===false||($e['warning_count']===0&&$e['error_count']===0))&&$d->format('Y-m-d\TH:i')===$v; }
require_once __DIR__ . '/../../app/services/calendar-push.php';
$pdo=db(); $method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET') {
 startSecureSession(); requireLogin();
 $role=(string)currentAdminRole(); $actor=(int)($_SESSION['admin_id']??0);
 $canManage=calendarCanManage($pdo,$role,$actor);
 $from=(string)($_GET['from']??date('Y-m-01',strtotime('-1 month')));
 $to=(string)($_GET['to']??date('Y-m-t',strtotime('+2 months')));
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)) calendarJson(['success'=>false,'message'=>'Invalid calendar date range.'],422);
 $q=$pdo->prepare("SELECT e.id,e.title,e.description,e.category,e.starts_at,e.ends_at,e.all_day,e.audience,e.student_response,e.location,e.color,e.is_published,e.academic_session_id,e.term_id,e.recurrence_rule,e.created_by, a.name creator_name FROM school_calendar_events e LEFT JOIN admins a ON a.id=e.created_by WHERE e.starts_at < DATE_ADD(?,INTERVAL 1 DAY) AND e.ends_at >= ? ".(!$canManage?"AND e.is_published=1 AND e.audience IN ('staff','everyone')":"")." ORDER BY e.starts_at,e.title");
 $q->execute([$to,$from]); calendarJson(['success'=>true,'can_manage'=>$canManage,'events'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
}
if($method!=='POST'){header('Allow: GET, POST');calendarJson(['success'=>false,'message'=>'Method not allowed.'],405);}
startSecureSession(); requireLogin(); $role=(string)currentAdminRole(); $actor=(int)($_SESSION['admin_id']??0);
if(!calendarCanManage($pdo,$role,$actor)) calendarJson(['success'=>false,'message'=>'You do not have permission to manage the school calendar.'],403);
markazRequireSameOriginMutation();
$in=calendarInput(); $id=(int)($in['id']??0); $action=(string)($in['action']??'save');
if($action==='delete'){
 if($id<1) calendarJson(['success'=>false,'message'=>'Select a valid event.'],422);
 $q=$pdo->prepare('DELETE FROM school_calendar_events WHERE id=?');$q->execute([$id]);calendarJson(['success'=>true]);
}
$title=trim((string)($in['title']??''));$category=(string)($in['category']??'other');$audience=(string)($in['audience']??'staff');$response=(string)($in['student_response']??'none');
$start=(string)($in['starts_at']??'');$end=(string)($in['ends_at']??'');$color=(string)($in['color']??'#2563eb');
$categories=['term','exam','test','break','holiday','open_day','meeting','programme','deadline','other'];
if($title===''||mb_strlen($title)>190||!in_array($category,$categories,true)||!in_array($audience,['staff','students','everyone'],true)||!in_array($response,['none','acknowledge','rsvp','both'],true)||!calendarValidDate($start)||!calendarValidDate($end)||$end<$start||!preg_match('/^#[0-9a-fA-F]{6}$/',$color)) calendarJson(['success'=>false,'message'=>'Check the title, category, audience, dates and colour.'],422);
$published=!empty($in['is_published'])?1:0;$allDay=!empty($in['all_day'])?1:0;
if($allDay){$start=substr($start,0,10).'T00:00';$end=substr($end,0,10).'T23:59';}
if($audience==='staff')$response='none';
$description=trim((string)($in['description']??''));$location=trim((string)($in['location']??''));$sessionId=filter_var($in['academic_session_id']??null,FILTER_VALIDATE_INT)?:null;$termId=filter_var($in['term_id']??null,FILTER_VALIDATE_INT)?:null;
$wasPublished=false;if($id>0){$old=$pdo->prepare('SELECT is_published FROM school_calendar_events WHERE id=?');$old->execute([$id]);$wasPublished=(int)$old->fetchColumn()===1;$q=$pdo->prepare('UPDATE school_calendar_events SET title=?,description=?,category=?,starts_at=?,ends_at=?,all_day=?,audience=?,student_response=?,location=?,color=?,is_published=?,academic_session_id=?,term_id=?,recurrence_rule=?,updated_by=? WHERE id=?');$q->execute([$title,$description,$category,str_replace('T',' ',$start).':00',str_replace('T',' ',$end).':00',$allDay,$audience,$response,$location,$color,$published,$sessionId,$termId,$in['recurrence_rule']??null,$actor,$id]);}
else{$q=$pdo->prepare('INSERT INTO school_calendar_events(title,description,category,starts_at,ends_at,all_day,audience,student_response,location,color,is_published,academic_session_id,term_id,recurrence_rule,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$title,$description,$category,str_replace('T',' ',$start).':00',str_replace('T',' ',$end).':00',$allDay,$audience,$response,$location,$color,$published,$sessionId,$termId,$in['recurrence_rule']??null,$actor]);$id=(int)$pdo->lastInsertId();}
if($published===1&&!$wasPublished){markazSendCalendarPush($pdo,$id);}
calendarJson(['success'=>true,'id'=>$id]);
