<?php
declare(strict_types=1);
require_once __DIR__.'/_bootstrap.php';
try {
    $config=mcare_vonage_config();
    [$payload,$raw]=voice_request_payload();
    $call=voice_find_call($db,$payload,(int)($_GET['call_id']??0));
    if(!$call) mcare_vonage_webhook_json(200,['ok'=>true]);
    $type=(string)($payload['status']??$payload['type']??'unknown');
    if(!voice_event_once($db,(int)$call['call_id'],$type,$raw)) mcare_vonage_webhook_json(200,['ok'=>true,'duplicate'=>true]);
    $uuid=(string)($payload['uuid']??$call['vonage_uuid']??'');
    $map=['started'=>'initiating','ringing'=>'ringing','answered'=>'answered','completed'=>'completed','busy'=>'busy','timeout'=>'no_answer','unanswered'=>'no_answer','failed'=>'failed','rejected'=>'failed','cancelled'=>'cancelled'];
    $status=$map[$type]??null;
    if($status!==null) {
        $ended=in_array($status,['completed','busy','no_answer','failed','cancelled'],true);
        $q=$db->prepare('UPDATE mcare_outbound_calls SET vonage_uuid=COALESCE(vonage_uuid,?),status=CASE WHEN status IN (\'completed\',\'busy\',\'no_answer\',\'failed\',\'cancelled\') THEN status WHEN status=\'answered\' AND ? IN (\'initiating\',\'ringing\') THEN status ELSE ? END,started_at=COALESCE(started_at,CASE WHEN ? IN (\'initiating\',\'ringing\',\'answered\',\'completed\') THEN CURRENT_TIMESTAMP END),answered_at=COALESCE(answered_at,CASE WHEN ? IN (\'answered\',\'completed\') THEN CURRENT_TIMESTAMP END),ended_at=CASE WHEN ? THEN COALESCE(ended_at,CURRENT_TIMESTAMP) ELSE ended_at END,duration_seconds=COALESCE(?,duration_seconds),failure_reason=CASE WHEN ? IN (\'busy\',\'no_answer\',\'failed\') THEN LEFT(COALESCE(?,?),255) ELSE failure_reason END WHERE call_id=?');
        $detail=(string)($payload['detail']??$payload['reason']??$payload['sub_state']??'');
        $duration=isset($payload['duration'])&&is_numeric($payload['duration'])?(int)$payload['duration']:null;
        $q->execute([$uuid?:null,$status,$status,$status,$status,$ended?1:0,$duration,$status,$detail,$type,$call['call_id']]);
    }
    $db->prepare('INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,?,?)')->execute([(int)$call['call_id'],'vonage_'.$type,substr((string)($payload['detail']??$payload['reason']??''),0,255)]);
    mcare_vonage_webhook_json(200,['ok'=>true]);
} catch(Throwable $e) {
    error_log('Vonage event webhook failed: '.$e->getMessage()); mcare_vonage_webhook_json(500,['error'=>'Call event could not be stored']);
}
