<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/middleware/session.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
startOnlineClassStudentSession();
$studentId=(int)($_SESSION['online_student_id']??0);
if($studentId<1){http_response_code(401);echo json_encode(['success'=>false,'message'=>'Sign in through Online Learning to respond to school events.']);exit;}
$pdo=db();$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET'){
 $q=$pdo->prepare("SELECT e.id,e.title,e.category,e.starts_at,e.ends_at,e.description,e.location,e.color,e.student_response,r.acknowledged_at,r.rsvp_status FROM school_calendar_events e LEFT JOIN school_calendar_responses r ON r.event_id=e.id AND r.student_id=? WHERE e.is_published=1 AND e.audience IN ('students','everyone') AND e.ends_at>=NOW() ORDER BY e.starts_at");
 $q->execute([$studentId]);echo json_encode(['success'=>true,'events'=>$q->fetchAll(PDO::FETCH_ASSOC)]);exit;
}
if($method!=='POST'){http_response_code(405);header('Allow: GET, POST');echo json_encode(['success'=>false]);exit;}
markazRequireSameOriginMutation();$in=json_decode((string)file_get_contents('php://input'),true);if(!is_array($in)){http_response_code(400);echo json_encode(['success'=>false,'message'=>'Invalid response.']);exit;}
$eventId=(int)($in['event_id']??0);$action=(string)($in['action']??'');$status=(string)($in['rsvp_status']??'');
$q=$pdo->prepare("SELECT student_response FROM school_calendar_events WHERE id=? AND is_published=1 AND audience IN ('students','everyone') AND ends_at>=NOW()");$q->execute([$eventId]);$mode=$q->fetchColumn();
if(!$mode){http_response_code(404);echo json_encode(['success'=>false,'message'=>'This published event is not available.']);exit;}
if($action==='acknowledge'&&!in_array($mode,['acknowledge','both'],true)){http_response_code(403);echo json_encode(['success'=>false,'message'=>'Acknowledgement is not enabled for this event.']);exit;}
if($action==='rsvp'&&(!in_array($mode,['rsvp','both'],true)||!in_array($status,['attending','not_attending'],true))){http_response_code(403);echo json_encode(['success'=>false,'message'=>'RSVP is not enabled for this event.']);exit;}
if(!in_array($action,['acknowledge','rsvp'],true)){http_response_code(422);echo json_encode(['success'=>false,'message'=>'Choose a valid response.']);exit;}
$pdo->prepare("INSERT INTO school_calendar_responses(event_id,student_id,acknowledged_at,rsvp_status) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE acknowledged_at=COALESCE(VALUES(acknowledged_at),acknowledged_at),rsvp_status=COALESCE(VALUES(rsvp_status),rsvp_status)")->execute([$eventId,$studentId,$action==='acknowledge'?date('Y-m-d H:i:s'):null,$action==='rsvp'?$status:null]);
echo json_encode(['success'=>true]);
