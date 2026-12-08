<?php
require_once __DIR__ . '/inc/mother_session.php';
require_once __DIR__ . '/inc/report_analysis.php';
require_once __DIR__ . '/inc/report_guidance.php';
$error='';$immediateGuidance='';
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='report'){
    try{
        $selected=array_values(array_unique(array_filter(array_map('intval',$_POST['symptoms']??[]))));
        if(!$selected)throw new RuntimeException('Choose at least one symptom.');
        $marks=implode(',',array_fill(0,count($selected),'?'));
        $q=$db->prepare("SELECT symptom_id,symptom_name,symptom_name_rw,severity_weight FROM tbl_symptoms WHERE is_active=1 AND symptom_id IN ($marks)");$q->execute($selected);$symptomRows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!$symptomRows)throw new RuntimeException('Choose a symptom from the list.');
        $selected=array_map('intval',array_column($symptomRows,'symptom_id'));
        $q=$db->prepare("SELECT pregnancy_id FROM tbl_pregnancies WHERE mother_id=? AND pregnancy_status='active' ORDER BY created_at DESC LIMIT 1");$q->execute([$motherId]);$pregnancyId=$q->fetchColumn()?:null;
        $reference='MC-'.strtoupper(bin2hex(random_bytes(5)));$onset=trim((string)($_POST['onset_at']??''));$onset=$onset?str_replace('T',' ',$onset):null;
        $db->beginTransaction();
        $db->prepare('INSERT INTO tbl_symptom_reports (mother_id,pregnancy_id,reported_by,symptoms_json,onset_at,severity,symptom_pattern,worsening,already_sought_care,reported_temperature,reported_systolic,reported_diastolic,reference_code,additional_notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$motherId,$pregnancyId,(int)$_SESSION['u_id'],json_encode($selected),$onset,($_POST['severity']??'')?:null,($_POST['symptom_pattern']??'')?:null,(int)isset($_POST['worsening']),(int)isset($_POST['already_sought_care']),($_POST['temperature']??'')?:null,($_POST['systolic']??'')?:null,($_POST['diastolic']??'')?:null,$reference,trim($_POST['notes']??'')]);
        $reportId=(int)$db->lastInsertId();
        $analysis=mcare_create_report_analysis($db,$reportId,$motherId,$reference,[
            'onset_at'=>$onset,'severity'=>(string)($_POST['severity']??''),'symptom_pattern'=>(string)($_POST['symptom_pattern']??''),
            'worsening'=>(int)isset($_POST['worsening']),'already_sought_care'=>(int)isset($_POST['already_sought_care']),
            'reported_temperature'=>(string)($_POST['temperature']??''),'reported_systolic'=>(string)($_POST['systolic']??''),
            'reported_diastolic'=>(string)($_POST['diastolic']??''),'additional_notes'=>trim((string)($_POST['notes']??'')),
        ],$symptomRows);
        $maxWeight=max(array_map('intval',array_column($symptomRows,'severity_weight')));$level=$maxWeight>=3?'critical':($maxWeight===2?'high':'medium');
        $db->prepare('INSERT INTO tbl_alerts (report_id,mother_id,pregnancy_id,alert_level,alert_message,assigned_to,facility_id) VALUES (?,?,?,?,?,?,?)')->execute([$reportId,$motherId,$pregnancyId,$level,'Woman-submitted symptom report. Priority source: configured symptom catalogue weights ('.$maxWeight.'); this is a routing priority, not a diagnosis.',$mother['chw_id']?:null,$mother['facility_id']?:null]);
        $alertId=(int)$db->lastInsertId();
        $db->prepare('INSERT INTO tbl_alert_events(alert_id,actor_user_id,event_type,to_user_id,event_note) VALUES(?,?,?,?,?)')->execute([$alertId,(int)$_SESSION['u_id'],'created',$mother['chw_id']?:null,'Generated from selected symptom catalogue entries; maximum configured weight '.$maxWeight.' produced '.$level.' priority.']);
        if($mother['chw_id'])$db->prepare('INSERT INTO tbl_alert_events(alert_id,event_type,to_user_id,event_note) VALUES(?,?,?,?)')->execute([$alertId,'assigned',(int)$mother['chw_id'],'Assigned to the mother’s linked CHW.']);
        $db->prepare('UPDATE tbl_symptom_reports SET alert_generated=1 WHERE report_id=?')->execute([$reportId]);
        $recipients=mcare_notify_report_reviewers($db,$mother,$reportId,$reference,$level);
        foreach($recipients as $recipient)$db->prepare('INSERT INTO tbl_alert_events(alert_id,actor_user_id,event_type,to_user_id,event_note) VALUES(?,?,?,?,?)')->execute([$alertId,(int)$_SESSION['u_id'],'notified',$recipient,'In-app report review notification sent; generated intake summary is available.']);
        audit_log($db,$_SESSION['u_id'],'MOTHER_SYMPTOM_REPORT','tbl_symptom_reports',$reportId,null,['mother_id'=>$motherId]);$db->commit();
        $immediateGuidance=mcare_build_immediate_report_guidance($symptomRows,(string)($_POST['severity']??''),isset($_POST['worsening']),$language,$reference);
        try{$db->prepare("INSERT INTO tbl_notifications(user_id,notif_type,notif_message,reference_id,reference_type) VALUES(?,?,?,?, 'symptom_guidance')")
            ->execute([(int)$_SESSION['u_id'],'guidance',$immediateGuidance,$reportId]);}
        catch(Throwable $notificationError){error_log('Could not save mother symptom guidance notification: '.$notificationError->getMessage());}
    }catch(Throwable $ex){if($db->inTransaction())$db->rollBack();$error=$ex instanceof RuntimeException?mcare_mother_t($ex->getMessage(),$language):$t('We could not save that request. Please try again or contact your care team.');}
}
$symptoms=$db->query('SELECT symptom_id,symptom_name,symptom_name_rw FROM tbl_symptoms WHERE is_active=1 ORDER BY symptom_name')->fetchAll(PDO::FETCH_ASSOC);
$page_title=$t('Report a symptom');include 'inc/links.php';include 'inc/header.php';
?>
<style>
.mother-create-page,.mother-create-page *{font-family:"Open Sans",Arial,sans-serif;font-size:13px;line-height:22px;color:#777}
.mother-create-heading h1{font-size:20px;font-weight:400;color:#33353f;letter-spacing:-1px;margin:0 0 4px}
.mother-create-eyebrow{font-size:12px;color:#999;display:block;margin-bottom:4px}
.mother-create-heading p{color:#999;margin:0}
.mother-create-panel{border-radius:5px;border:1px solid #dadada}
.mother-create-panel .panel-heading{background:#f6f6f6;border-bottom:1px solid #dadada;border-radius:5px 5px 0 0;padding:10px 15px}
.mother-create-panel .panel-title{font-size:16px;font-weight:400;color:#33353f;letter-spacing:-0.5px}
.mother-create-panel .panel-body{background:#fdfdfd;padding:20px}
.mother-create-panel .mother-create-required{font-size:12px;color:#999}
.mother-form-section h3{font-size:14px;font-weight:600;color:#33353f;margin:0 0 4px}
.mother-form-section h4{font-size:13px;font-weight:600;color:#33353f;margin:0 0 4px}
.mother-form-section .text-muted{color:#999}
.mother-form-section label{font-size:13px;color:#555;font-weight:500}
.mother-form-section input[type=checkbox]+span{font-size:13px;color:#555}
.mother-form-section .form-control{font-family:"Open Sans",Arial,sans-serif;font-size:13px;border:1px solid #e5e7e9;border-radius:4px;color:#555}
.mother-consent-box{font-size:13px;color:#555}
.mother-create-actions .btn{font-size:13px;border-radius:4px}
.mother-create-actions .btn-primary{background:#053b20;border-color:#053b20;color:#fff}
.mother-create-actions .btn-primary:hover{background:#0d625e;border-color:#0d625e}
.mother-create-back{font-size:13px;border-radius:4px}
.alert-danger{font-size:13px}
</style>
<div class="inner-wrapper"><?php include 'inc/sidebar.php'; ?><section role="main" class="content-body"><?php include 'inc/inner-header.php'; ?>
<div class="mother-create-page">
<div class="mother-create-heading"><div><span class="mother-create-eyebrow"><i class="fa fa-heartbeat" aria-hidden="true"></i> <?=$t('Your care team is here to help')?></span><h1><?=$t('Report a symptom')?></h1><p><?=$t('Tell your care team what you’re experiencing. Add a few details so they can understand your concern.')?></p></div><a href="mother_followup" class="btn btn-default mother-create-back"><i class="fa fa-list" aria-hidden="true"></i> <?=$t('View my reports')?></a></div>
<?php if($error): ?><div class="alert alert-danger" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i> <?=$e($error)?></div><?php endif; ?>
<section class="panel mother-create-panel"><header class="panel-heading"><h2 class="panel-title"><i class="fa fa-heartbeat" aria-hidden="true"></i> <?=$t('Share how you’re feeling')?></h2><span class="mother-create-required"><?=$t('Your care team will review your report')?></span></header><div class="panel-body">
<form method="post"><input type="hidden" name="_csrf" value="<?=$e($_SESSION['csrf_token'])?>"><input type="hidden" name="action" value="report">
<section class="mother-form-section"><h3><?=$t('What are you experiencing?')?> <small id="mcare-symptom-count" class="text-muted" aria-live="polite">(0)</small></h3><p class="text-muted"><?=$t('Choose all symptoms that apply. Your care team will review your report.')?></p><fieldset style="border:0;padding:0;margin:0"><legend class="sr-only"><?=$t('Select your symptoms')?></legend><div class="row"><?php foreach($symptoms as $s): ?><div class="col-sm-6 col-md-4"><label style="display:flex;align-items:flex-start;gap:8px;padding:10px 12px;margin:0 0 8px;border:1px solid #e1ebe8;border-radius:8px;font-weight:500"><input type="checkbox" name="symptoms[]" value="<?=$s['symptom_id']?>" style="margin:2px 0 0;accent-color:#147d78"><span><?= $e(($language==='rw'&&$s['symptom_name_rw'])?$s['symptom_name_rw']:$s['symptom_name']) ?></span></label></div><?php endforeach; ?></div></fieldset></section>
<section class="mother-form-section"><h3><?=$t('Tell us a little more')?></h3><p class="text-muted"><?=$t('These details are optional, but may help your care team follow up.')?></p>
<div class="mother-form-grid mother-form-grid-three"><div class="form-group"><label for="mcare-onset"><?=$t('When did it start?')?></label><input id="mcare-onset" class="form-control" type="datetime-local" name="onset_at"></div><div class="form-group"><label for="mcare-severity"><?=$t('How severe does it feel?')?></label><select id="mcare-severity" class="form-control" name="severity"><option value=""><?=$t('Select')?></option><option value="mild"><?=$t('Mild')?></option><option value="moderate"><?=$t('Moderate')?></option><option value="severe"><?=$t('Severe')?></option></select></div><div class="form-group"><label for="mcare-pattern"><?=$t('Pattern')?></label><select id="mcare-pattern" class="form-control" name="symptom_pattern"><option value=""><?=$t('Select')?></option><option value="continuous"><?=$t('Continuous')?></option><option value="comes_goes"><?=$t('Comes and goes')?></option></select></div>
<label class="mother-consent-box"><input type="checkbox" name="worsening"> <?=$t('Getting worse')?></label><label class="mother-consent-box"><input type="checkbox" name="already_sought_care"> <?=$t('I have already sought care')?></label><div class="mother-form-span-all"><h4><?=$t('Vitals (if known)')?></h4></div><div class="form-group"><label for="mcare-temperature"><?=$t('Temperature (if known)')?></label><div class="input-group"><input id="mcare-temperature" class="form-control" type="number" step="0.1" name="temperature" inputmode="decimal"><span class="input-group-addon">°C</span></div></div><div class="form-group"><label><?=$t('Blood pressure (if known)')?></label><div class="input-group"><input class="form-control" type="number" name="systolic" inputmode="numeric" aria-label="<?=$e($t('Systolic'))?>" placeholder="<?=$e($t('Systolic'))?>"><span class="input-group-addon">/</span><input class="form-control" type="number" name="diastolic" inputmode="numeric" aria-label="<?=$e($t('Diastolic'))?>" placeholder="<?=$e($t('Diastolic'))?>"><span class="input-group-addon">mmHg</span></div></div></div></section>
<section class="mother-form-section"><h3><?=$t('Anything else you want us to know?')?></h3><div class="form-group"><label for="mcare-report-notes"><?=$t('Share any extra details in your own words.')?></label><textarea id="mcare-report-notes" class="form-control" name="notes" rows="4" maxlength="4000" placeholder="<?=$e($t('Type any additional details here'))?>"></textarea></div><p class="text-muted"><i class="fa fa-lock" aria-hidden="true"></i> <?=$t('Your report is shared with your assigned care team.')?></p></section>
<div class="mother-create-actions"><a href="mother_messages" class="btn btn-default"><i class="fa fa-comments-o" aria-hidden="true"></i> <?=$t('Chat with your care team')?></a><button class="btn btn-primary" type="submit"><i class="fa fa-paper-plane" aria-hidden="true"></i> <?=$t('Send symptom report')?></button></div>
</form></div></section></div>
</section></div><?php include 'inc/footer.php';include 'inc/scripts.php'; ?>
<script>
(function(){
const symptomChecks=document.querySelectorAll('input[name="symptoms[]"]'),symptomCount=document.getElementById('mcare-symptom-count');
function updateSymptomCount(){const total=document.querySelectorAll('input[name="symptoms[]"]:checked').length;symptomCount.textContent=String(total);symptomCount.classList.toggle('has-selection',total>0);}
symptomChecks.forEach(input=>input.addEventListener('change',updateSymptomCount));
})();
</script>
