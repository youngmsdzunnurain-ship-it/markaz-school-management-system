<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$composerAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
if (is_file($composerAutoload)) { require_once $composerAutoload; }
function pushConfig():array{$public=trim((string)getenv('MARKAZ_VAPID_PUBLIC_KEY'));$private=trim((string)getenv('MARKAZ_VAPID_PRIVATE_KEY'));$subject=trim((string)getenv('MARKAZ_VAPID_SUBJECT'));return ['publicKey'=>$public,'privateKey'=>$private,'subject'=>$subject];}
function pushIdentity(string $kind):array{if($kind==='student'){startOnlineClassStudentSession();$id=(int)($_SESSION['online_student_id']??0);if($id<1)pushJson(['success'=>false,'message'=>'Sign in to Online Learning to enable notifications.'],401);return ['student',$id];}startSecureSession();requireLogin();$id=(int)($_SESSION['admin_id']??0);if($id<1)pushJson(['success'=>false,'message'=>'Sign in to MARKAZ to enable notifications.'],401);return ['staff',$id];}
function markazSendCalendarPush(PDO $pdo,int $eventId):void{
 $cfg=pushConfig();if(!$cfg['publicKey']||!$cfg['privateKey']||!$cfg['subject']||!class_exists(\Minishlink\WebPush\WebPush::class))return;
 $q=$pdo->prepare('SELECT id,title,description,audience,is_published,starts_at FROM school_calendar_events WHERE id=?');$q->execute([$eventId]);$event=$q->fetch(PDO::FETCH_ASSOC);if(!$event||!(int)$event['is_published'])return;
 $types=$event['audience']==='everyone'?['staff','student']:[$event['audience']==='students'?'student':'staff'];$subs=[];
 foreach($types as $type){$s=$pdo->prepare('SELECT endpoint,public_key,auth_token,content_encoding FROM markaz_push_subscriptions WHERE audience_type=?');$s->execute([$type]);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)$subs[]=$row;}
 if(!$subs)return;
 try{$auth=['VAPID'=>['subject'=>$cfg['subject'],'publicKey'=>$cfg['publicKey'],'privateKey'=>$cfg['privateKey']]];$webPush=new \Minishlink\WebPush\WebPush($auth);$webPush->setDefaultOptions(['TTL'=>86400,'urgency'=>'normal']);$payload=json_encode(['title'=>'MARKAZ: '.$event['title'],'body'=>trim((string)$event['description'])?:'A new school calendar event has been published.','url'=>'/school-calendar.html?event='.(int)$eventId,'tag'=>'markaz-calendar-'.$eventId]);foreach($subs as $sub){try{$subscription=\Minishlink\WebPush\Subscription::create(['endpoint'=>$sub['endpoint'],'publicKey'=>$sub['public_key'],'authToken'=>$sub['auth_token'],'contentEncoding'=>$sub['content_encoding']]);$webPush->queueNotification($subscription,$payload);}catch(\Throwable $ignored){}}foreach($webPush->flush() as $report){if(!$report->isSuccess()&&$report->isSubscriptionExpired()){$endpoint=(string)$report->getRequest()->getUri();$del=$pdo->prepare('DELETE FROM markaz_push_subscriptions WHERE endpoint_hash=?');$del->execute([hash('sha256',$endpoint)]);}}}catch(\Throwable $error){error_log('MARKAZ calendar push failed: '.$error->getMessage());}
}
