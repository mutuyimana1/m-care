<?php
declare(strict_types=1);
require_once __DIR__.'/_bootstrap.php';
try {
    $config=mcare_vonage_config();
    [$payload,$raw]=voice_request_payload();
    $call=voice_find_call($db,$payload,(int)($_GET['call_id']??0));
    if(!$call) mcare_vonage_webhook_json(404,['error'=>'Call not found']);
    $step=(string)($_GET['step']??'main'); if(!in_array($step,['main','followup'],true))$step='main';
    $token=(string)($_GET['token']??'');
    $lang=in_array((string)($_GET['lang']??''),['rw','en'],true)?(string)$_GET['lang']:'en';
    $script=preg_replace('/[^a-z0-9_]/','',(string)($_GET['script']??'')); if($script==='')$script='maternal_wellbeing';
    $digits=$payload['dtmf']['digits']??null; $digits=is_string($digits)?substr($digits,0,16):null;
    $timedOut=(bool)($payload['dtmf']['timed_out']??false);
    $eventKey=hash('sha256','input|'.$call['call_id'].'|'.$step.'|'.$raw);
    $db->beginTransaction();
    $q=$db->prepare('INSERT IGNORE INTO mcare_vonage_ivr_responses(call_id,step_key,digits,timed_out,conversation_uuid,event_key) VALUES(?,?,?,?,?,?)');
    $q->execute([$call['call_id'],$step,$digits,$timedOut?1:0,$payload['conversation_uuid']??null,$eventKey]);
    $isNew=$q->rowCount()===1;
    if($isNew)$db->prepare('INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,?,?)')->execute([(int)$call['call_id'],'dtmf_'.$step,$digits===null?'timeout':'digit: '.$digits]);
    $next='invalid';
    if($step==='main'&&$digits==='1')$next='general';
    elseif($step==='main'&&$digits==='2')$next='followup';
    elseif($step==='main'&&$digits==='9')$next='urgent';
    elseif($step==='main'&&$digits==='0')$next='followup';
    elseif($step==='followup')$next='followup';
    $urgent=$digits==='9'||($digits==='2'&&($call['ivr_script_key']??'')==='danger_signs');
    if($isNew&&in_array($digits,['2','9'],true)) {
        $db->prepare("INSERT IGNORE INTO mcare_call_back_requests(call_id,mother_id,status) VALUES(?,?,'pending')")->execute([$call['call_id'],$call['mother_id']]);
        $db->prepare('INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,?,?)')->execute([(int)$call['call_id'],$urgent?'urgent_escalation':'callback_requested',$urgent?'Caller selected urgent support; placed in scoped care-team callback queue':'Caller requested a care-team call-back']);
        if($urgent)voice_create_urgent_alert($db,$call);
    }
    $db->commit();
    if($urgent)$next='urgent';
    $ncco=mcare_vonage_public_ncco($db,$config,$call,$next,$token,$lang,$script);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($ncco,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('Vonage input webhook failed: '.$e->getMessage()); mcare_vonage_webhook_json(500,['error'=>'IVR input could not be processed']);
}
