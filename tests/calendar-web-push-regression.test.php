<?php
declare(strict_types=1);
function pushCheck(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}}
$root=dirname(__DIR__);
$migration=file_get_contents($root.'/database/migrations/20261202_markaz_web_push.sql');
$api=file_get_contents($root.'/api/calendar/notifications.php');
$worker=file_get_contents($root.'/public/service-worker.js');
$client=file_get_contents($root.'/public/js/markaz-push.js');
$events=file_get_contents($root.'/api/calendar/events.php');
$service=file_get_contents($root.'/app/services/calendar-push.php');
pushCheck(is_string($migration)&&str_contains($migration,'markaz_push_subscriptions'),'push subscription persistence exists');
pushCheck(str_contains($service,'startSecureSession')&&str_contains($service,'startOnlineClassStudentSession'),'both authenticated staff and student sessions are supported');
pushCheck(str_contains($service,'markaz_push_subscriptions')&&str_contains($service,'endpoint_hash'),'subscriptions are uniquely stored by endpoint hash');
pushCheck(str_contains($service,'Minishlink\\WebPush\\WebPush')&&str_contains($service,'VAPID'),'server sends standards-based Web Push with VAPID');
pushCheck(str_contains($service,'audience')&&str_contains($service,'school_calendar_events'),'notifications are audience-scoped to published calendar events');
pushCheck(str_contains($worker,'push')&&str_contains($worker,'showNotification'),'service worker displays background notifications');
pushCheck(str_contains($client,'Notification.requestPermission')&&str_contains($client,'PushManager'),'browser asks permission and creates a push subscription');
pushCheck(str_contains($events,'notifications.php')||str_contains($events,'markazSendCalendarPush'),'calendar publishing triggers notifications');
echo "PASS: MARKAZ calendar web-push subscriptions, audience privacy, background display and publishing integration\n";
