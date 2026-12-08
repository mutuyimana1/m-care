<?php
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/chat_emergency_alert.php';
require_once __DIR__ . '/inc/mcare_chat_intelligence.php';
require_once __DIR__ . '/inc/mcare_llm.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if ((int)$_SESSION['log_role'] !== 5) { http_response_code(403); echo json_encode(['error'=>'Unauthorized']); exit; }
$q=$db->prepare('SELECT u.mother_id,m.preferred_language,m.chw_id,m.facility_id FROM tbl_users u JOIN tbl_mothers m ON m.mother_id=u.mother_id WHERE u.u_id=? AND u.is_active=1 AND m.is_active=1');
$q->execute([(int)$_SESSION['u_id']]);$mother=$q->fetch(PDO::FETCH_ASSOC);
if(!$mother){http_response_code(403);echo json_encode(['error'=>'No active maternal profile is linked.']);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['error'=>'Method not allowed']);exit;}
$csrf=(string)($_POST['_csrf']??'');$expectedCsrf=(string)($_SESSION['csrf_token']??'');if($expectedCsrf===''||!hash_equals($expectedCsrf,$csrf)){http_response_code(403);echo json_encode(['error'=>'Invalid request token.']);exit;}
if(($_POST['reset_conversation']??'')==='1'){mcare_chat_close_conversation($db,(int)($_SESSION['mcare_chat_conversation_id']??0),(int)$mother['mother_id'],(int)$_SESSION['u_id']);echo json_encode(['reset'=>true]);exit;}
$question=trim((string)($_POST['question']??''));$preferredLanguage=$mother['preferred_language']==='rw'?'rw':'en';$language=$preferredLanguage;
if($question===''||mb_strlen($question)>2000){http_response_code(422);echo json_encode(['error'=>mcare_s('error_question_length',$preferredLanguage)],JSON_UNESCAPED_UNICODE);exit;}
$language=mcare_chat_detect_language($question,$preferredLanguage);
$conversation=mcare_chat_open_conversation($db,(int)$mother['mother_id'],(int)$_SESSION['u_id'],$language);$conversationId=$conversation['id'];$state=$conversation['state'];
$profileContext=mcare_chat_patient_context($db,(int)$mother['mother_id']);$storedPatientContext=is_array($state['patient_context']??null)?$state['patient_context']:[];
$patientContext=$profileContext['status']!=='unknown'?$profileContext:((!empty($storedPatientContext['status'])&&$storedPatientContext['status']!=='unknown')?$storedPatientContext:$profileContext);
$state['patient_context']=$patientContext;
$extracted=mcare_chat_extract_structured($question,$language,$patientContext);$state=mcare_chat_update_state($state,$extracted);$state['language']=$language;
mcare_chat_store_turn($db,$conversationId,'mother',$question,$extracted['normalized_text'],$extracted,implode(',',$extracted['intent']));mcare_chat_save_state($db,$conversationId,$state);
$reply=function(string $text,array $sources=[],array $extra=[])use($db,$conversationId,&$state,$question,$extracted){
    $state['last_reply_intent']=$extra['intent']??($state['last_extracted']['intent'][0]??'general');
    mcare_chat_store_turn($db,$conversationId,'mcare',$text,'', ['intent'=>$state['last_reply_intent']],$state['last_reply_intent']);
    mcare_chat_save_state($db,$conversationId,$state);
    echo json_encode(array_merge(['reply'=>$text,'sources'=>$sources],$extra),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;
};
$emergencyCues=mcare_chat_emergency_cues($question);
if(in_array('headache',$extracted['symptoms'],true)&&$extracted['reported_severity']==='described_as_severe'&&!in_array('severe headache',$emergencyCues,true))$emergencyCues[]='severe headache';
if($emergencyCues&&mcare_chat_is_duplicate_urgent_report($state,$extracted,$emergencyCues)){
    $headache=in_array('headache',$extracted['symptoms'],true);
    $message=$headache?mcare_s('repeat_urgent_head',$language):mcare_s('repeat_urgent_gen',$language);
    if(!empty($state['urgent_team_notified']))$message.=' '.mcare_s('urgent_team_was_notified',$language);
    $reply($message,[],['intent'=>'repeat_urgent_acknowledgement']);
}
if($emergencyCues){
    $state['urgent_cues']=$emergencyCues;
    $state['urgent_guidance_given_at']=date(DATE_ATOM);
    $alertCreated=false;
    $alertKey=implode('|',$emergencyCues);$existingAlertId=(int)($state['alert_ids'][$alertKey]??0);
    if($existingAlertId>0){$alertStatus=$db->prepare("SELECT status FROM tbl_alerts WHERE alert_id=? AND mother_id=?");$alertStatus->execute([$existingAlertId,(int)$mother['mother_id']]);$alertCreated=in_array($alertStatus->fetchColumn(),['open','acknowledged','escalated'],true);}
    try{if(!$alertCreated){$existingAlertId=mcare_create_chat_emergency_alert($db,$mother,(int)$mother['mother_id'],(int)$_SESSION['u_id'],$question,$emergencyCues);$alertCreated=$existingAlertId>0;if($alertCreated)$state['alert_ids'][$alertKey]=$existingAlertId;}}
    catch(Throwable $error){error_log('M-CARE chatbot alert creation failed: '.$error->getMessage());}
    $state['urgent_team_notified']=$alertCreated;
    $urgentFollowup=mcare_chat_urgent_followup($state,$emergencyCues,$language);
    if(in_array('fever',$emergencyCues,true)&&count($emergencyCues)===1)$message=mcare_s('urgent_fever',$language).($urgentFollowup?' '.$urgentFollowup:'');
    elseif(in_array('severe headache',$emergencyCues,true))$message=mcare_s('urgent_headache',$language).($urgentFollowup?' '.$urgentFollowup:'');
    else $message=mcare_s('urgent_general',$language);
    $message.=$alertCreated?mcare_s('urgent_notified',$language):mcare_s('urgent_not_notified',$language);
    $reply($message.mcare_s('urgent_no_diagnosis',$language),[],['alert_created'=>$alertCreated]);
}
if(mcare_chat_detect_intents($question)===['greeting']){
    $ruleResult=mcare_chat_select_reply($question,$language,$state);
    if($ruleResult&&isset($ruleResult['reply'])&&trim($ruleResult['reply'])!==''){
        $reply($ruleResult['reply'],[],['handoff'=>$ruleResult['handoff']??false,'intent'=>$ruleResult['intent']??'rule_based']);
    }
}
// Let the configured RAG/LLM module interpret the message and conversation state.
$generated=mcare_llm_generate_reply($db,$question,$language,$state,$conversationId);
if($generated){
    try{
        $db->prepare("INSERT INTO tbl_maternal_ai_events(mother_id,actor_user_id,event_type,language,model_name,model_version,input_digest,result_summary,review_status) VALUES(?,?, 'chat_response',?,?,?, ?,?, 'pending')")
            ->execute([(int)$mother['mother_id'],(int)$_SESSION['u_id'],$language,$generated['provider'],$generated['model'],hash('sha256',$question),json_encode(['sources'=>$generated['sources'],'intent'=>$extracted['intent']],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)]);
    }catch(Throwable $error){error_log('M-CARE response event logging failed: '.$error->getMessage());}
    $reply($generated['reply'],$generated['sources'],['handoff'=>false,'intent'=>'generated_response']);
}
// Fall back to the rule-based engine when no LLM is configured.
$ruleResult=mcare_chat_select_reply($question,$language,$state);
if($ruleResult&&isset($ruleResult['reply'])&&trim($ruleResult['reply'])!==''){
    $reply($ruleResult['reply'],[],['handoff'=>$ruleResult['handoff']??false,'intent'=>$ruleResult['intent']??'rule_based']);
}
http_response_code(503);
echo json_encode(['error'=>mcare_s('error_unavailable',$language),'handoff'=>true],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
exit;
