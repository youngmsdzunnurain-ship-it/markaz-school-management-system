<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/middleware/auth.php';
require_once __DIR__ . '/../../app/middleware/session.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
function pushJson(array $data,int $status=200):never{http_response_code($status);echo json_encode($data,JSON_UNESCAPED_SLASHES);exit;}
require_once __DIR__ . '/../../app/services/calendar-push.php';
$pdo=db();$kind=(string)($_GET['kind']??$_POST['kind']??'staff');$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET'&&($_GET['action']??'')==='public-key'){$cfg=pushConfig();pushJson(['success'=>true,'publicKey'=>$cfg['publicKey']]);}
[$type,$id]=pushIdentity($kind);
if($method==='GET'){$q=$pdo->prepare('SELECT id FROM markaz_push_subscriptions WHERE audience_type=? AND account_id=? LIMIT 1');$q->execute([$type,$id]);pushJson(['success'=>true,'subscribed'=>(bool)$q->fetchColumn()]);}
if($method!=='POST'){header('Allow: GET, POST');pushJson(['success'=>false,'message'=>'Method not allowed.'],405);}
markazRequireSameOriginMutation();$cfg=pushConfig();if(!$cfg['publicKey']||!$cfg['privateKey']||!$cfg['subject'])pushJson(['success'=>false,'message'=>'Notifications have not been configured by MARKAZ yet.'],503);
$in=json_decode((string)file_get_contents('php://input'),true);$s=$in['subscription']??null;
if(!is_array($s)||!filter_var($s['endpoint']??'',FILTER_VALIDATE_URL)||!str_starts_with((string)$s['endpoint'],'https://'))pushJson(['success'=>false,'message'=>'Invalid browser subscription.'],422);
$keys=$s['keys']??[];$public=(string)($keys['p256dh']??'');$auth=(string)($keys['auth']??'');if(strlen($public)<20||strlen($auth)<10||strlen($public)>255||strlen($auth)>255)pushJson(['success'=>false,'message'=>'Invalid subscription encryption keys.'],422);
$endpoint=(string)$s['endpoint'];$q=$pdo->prepare('INSERT INTO markaz_push_subscriptions(audience_type,account_id,endpoint,endpoint_hash,public_key,auth_token,user_agent) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE audience_type=VALUES(audience_type),account_id=VALUES(account_id),endpoint=VALUES(endpoint),public_key=VALUES(public_key),auth_token=VALUES(auth_token),user_agent=VALUES(user_agent),updated_at=CURRENT_TIMESTAMP');
$q->execute([$type,$id,$endpoint,hash('sha256',$endpoint),$public,$auth,substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,500)]);pushJson(['success'=>true]);
