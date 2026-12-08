<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/inc/connect.php';
require_once dirname(__DIR__).'/inc/vonage_voice.php';

function voice_request_payload(): array
{
    $raw=file_get_contents('php://input') ?: '';
    $json=json_decode($raw,true);
    if (is_array($json)) return [$json,$raw];
    return [$_POST,$raw];
}

function voice_require_signature(array $config): void
{
    if (!mcare_vonage_verify_webhook($config)) mcare_vonage_webhook_json(401,['error'=>'Invalid Vonage signature']);
}

function voice_find_call(PDO $db, array $payload, int $callId): ?array
{
    $token=(string)($_GET['token']??'');
    if(strlen($token)<32)return null;
    if ($callId>0) {
        $q=$db->prepare('SELECT * FROM mcare_outbound_calls WHERE call_id=?');$q->execute([$callId]);
    } else {
        $uuid=(string)($payload['uuid']??''); if($uuid==='')return null;
        $q=$db->prepare('SELECT * FROM mcare_outbound_calls WHERE vonage_uuid=?');$q->execute([$uuid]);
    }
    $call=$q->fetch(PDO::FETCH_ASSOC) ?: null;
    if(!$call||empty($call['webhook_token_hash'])||!hash_equals((string)$call['webhook_token_hash'],hash('sha256',$token)))return null;
    return $call;
}

function voice_event_once(PDO $db, int $callId, string $type, string $raw, string $scope='event'): bool
{
    $eventKey=hash('sha256',$scope.'|'.$callId.'|'.$raw);
    $q=$db->prepare('INSERT IGNORE INTO mcare_vonage_webhook_events(call_id,event_key,event_type,payload) VALUES(?,?,?,?)');
    $q->execute([$callId,$eventKey,$type,$raw!==''?$raw:'{}']);
    return $q->rowCount()===1;
}

function voice_create_urgent_alert(PDO $db, array $call): void
{
    $motherQ=$db->prepare('SELECT mother_id,chw_id,facility_id FROM tbl_mothers WHERE mother_id=?');
    $motherQ->execute([$call['mother_id']]);$mother=$motherQ->fetch(PDO::FETCH_ASSOC);
    if(!$mother)return;
    $assigned=!empty($mother['chw_id'])?(int)$mother['chw_id']:null;
    $facility=!empty($mother['facility_id'])?(int)$mother['facility_id']:null;
    $message='A caller selected urgent help during M-CARE call #'.(int)$call['call_id'].' and requested a prompt care-team callback. Review the call record and follow the approved care pathway. This is not a diagnosis.';
    $insert=$db->prepare("INSERT INTO tbl_alerts(report_id,mother_id,pregnancy_id,alert_level,alert_message,assigned_to,facility_id) VALUES(NULL,?,NULL,'critical',?,?,?)");
    $insert->execute([(int)$mother['mother_id'],$message,$assigned,$facility]);$alertId=(int)$db->lastInsertId();
    $event=$db->prepare('INSERT INTO tbl_alert_events(alert_id,actor_user_id,event_type,to_user_id,event_note) VALUES(?,NULL,?,?,?)');
    $event->execute([$alertId,'created',null,'Generated from caller keypad selection; urgent human review is required.']);
    $recipients=[];
    if($assigned)$recipients[$assigned]=true;
    if($facility){$staff=$db->prepare('SELECT u_id FROM tbl_users WHERE facility_id=? AND log_role IN(2,4) AND is_active=1 AND log_status=1');$staff->execute([$facility]);foreach($staff->fetchAll(PDO::FETCH_COLUMN) as $staffId)$recipients[(int)$staffId]=true;}
    $notification=$db->prepare("INSERT INTO tbl_notifications(user_id,notif_type,notif_message,reference_id,reference_type) VALUES(?,'alert',?,?, 'alert')");
    foreach(array_keys($recipients) as $staffId){
        $notification->execute([$staffId,$message,$alertId]);
        $event->execute([$alertId,'notified',$staffId,'In-app urgent alert notification sent to an authorized facility care-team member.']);
    }
}
