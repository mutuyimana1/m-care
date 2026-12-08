<?php
declare(strict_types=1);
require_once __DIR__.'/_bootstrap.php';
try {
    $config=mcare_vonage_config();
    [$payload,$raw]=voice_request_payload();
    $originalUrl=(string)($payload['original_request']['url']??'');
    if($originalUrl!==''){$originalQuery=[];parse_str((string)parse_url($originalUrl,PHP_URL_QUERY),$originalQuery);if(isset($originalQuery['call_id'],$originalQuery['token'])){$_GET['call_id']=$originalQuery['call_id'];$_GET['token']=$originalQuery['token'];}}
    $call=voice_find_call($db,$payload,(int)($_GET['call_id']??0));
    if($call) {
        voice_event_once($db,(int)$call['call_id'],'fallback',$raw,'fallback');
        $db->prepare("UPDATE mcare_outbound_calls SET status='failed',ended_at=CURRENT_TIMESTAMP,failure_reason='Vonage fallback used after webhook error' WHERE call_id=? AND status IN ('pending','initiating','ringing','answered')")->execute([$call['call_id']]);
        $db->prepare("INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,'vonage_fallback','Vonage could not obtain IVR instructions; safe hangup returned')")->execute([$call['call_id']]);
    }
} catch(Throwable $e) { error_log('Vonage fallback webhook: '.$e->getMessage()); if(!isset($config))mcare_vonage_webhook_json(503,['error'=>'Fallback webhook is not configured']); }
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode([['action'=>'talk','text'=>'We are unable to continue this call. Please contact your care team.','language'=>'en-US'],['action'=>'hangup']]);
