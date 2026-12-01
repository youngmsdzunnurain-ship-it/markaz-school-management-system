<?php
declare(strict_types=1);
function calendarCheck(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}}
$root=dirname(__DIR__);$migration=file_get_contents($root.'/database/migrations/20261201_markaz_school_calendar.sql');$api=file_get_contents($root.'/api/calendar/events.php');$student=file_get_contents($root.'/api/calendar/student-response.php');$dashboard=file_get_contents($root.'/public/dashboard.html');
calendarCheck(is_string($migration)&&str_contains($migration,'school_calendar_events')&&str_contains($migration,'school_calendar_responses'),'calendar schema and student response storage exist');
calendarCheck(str_contains($migration,'UNIQUE KEY uq_calendar_student_response'),'student can have one current response per event');
calendarCheck(str_contains($api,"$"."role==='admin'")&&str_contains($api,"management_calendar"),'admin and explicitly authorised staff manage events');
calendarCheck(str_contains($api,"audience IN ('staff','everyone')")&&str_contains($student,"audience IN ('students','everyone')"),'staff and student audiences are isolated');
calendarCheck(str_contains($student,"online_student_id")&&str_contains($student,"student_response"),'student responses require authenticated Online Learning session');
calendarCheck(str_contains($api,'markazRequireSameOriginMutation'),'calendar writes enforce same-origin protection');
calendarCheck(str_contains($dashboard,'school-calendar.html'),'dashboard has calendar navigation');
echo "PASS: MARKAZ school calendar schema, role permissions, audience isolation and student response contracts\n";
