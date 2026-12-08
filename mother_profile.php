<?php
require 'inc/connect.php'; require 'inc/auth.php';
$id=(int)($_GET['id']??0); $role=(int)$_SESSION['log_role'];
$q=$db->prepare("SELECT m.*,f.facility_name,CONCAT(u.f_name,' ',u.l_name) chw_name FROM tbl_mothers m LEFT JOIN tbl_facilities f ON f.facility_id=m.facility_id LEFT JOIN tbl_users u ON u.u_id=m.chw_id WHERE m.mother_id=?");$q->execute([$id]);$mother=$q->fetch(PDO::FETCH_ASSOC);
if(!$mother || ($role===3 && (int)$mother['chw_id']!==(int)$_SESSION['u_id']) || (in_array($role,[2,4],true) && (empty($_SESSION['facility_id']) || (int)$mother['facility_id']!==(int)$_SESSION['facility_id']))){http_response_code(404);exit('Mother record not found.');}
$err='';$msg='';
if($_SERVER['REQUEST_METHOD']==='POST' && (int)isset($_POST['save_history'])){
 if(!in_array($role,[1,2,3],true)){http_response_code(403);exit('Not authorized.');}
 try{$p=(int)$_POST['pregnancy_id'];$valid=$db->prepare("SELECT pregnancy_id FROM tbl_pregnancies WHERE pregnancy_id=? AND mother_id=?");$valid->execute([$p,$id]);if(!$valid->fetchColumn())throw new RuntimeException('Choose a pregnancy for this mother.');
 $sql="INSERT INTO tbl_maternal_history(mother_id,pregnancy_id,previous_preeclampsia,chronic_hypertension,diabetes,kidney_disease,multiple_pregnancy,previous_stillbirth,previous_severe_complication,medical_history,obstetric_history,recorded_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE previous_preeclampsia=VALUES(previous_preeclampsia),chronic_hypertension=VALUES(chronic_hypertension),diabetes=VALUES(diabetes),kidney_disease=VALUES(kidney_disease),multiple_pregnancy=VALUES(multiple_pregnancy),previous_stillbirth=VALUES(previous_stillbirth),previous_severe_complication=VALUES(previous_severe_complication),medical_history=VALUES(medical_history),obstetric_history=VALUES(obstetric_history),recorded_by=VALUES(recorded_by)";
 $db->prepare($sql)->execute([$id,$p,(int)isset($_POST['previous_preeclampsia']),(int)isset($_POST['chronic_hypertension']),(int)isset($_POST['diabetes']),(int)isset($_POST['kidney_disease']),(int)isset($_POST['multiple_pregnancy']),(int)isset($_POST['previous_stillbirth']),(int)isset($_POST['previous_severe_complication']),trim($_POST['medical_history']),trim($_POST['obstetric_history']),$_SESSION['u_id']]);
 audit_log($db,$_SESSION['u_id'],'SAVE_MATERNAL_HISTORY','tbl_maternal_history',$p);$msg='History saved for clinician review.';
 }catch(Throwable $e){$err=$e instanceof RuntimeException?$e->getMessage():'Unable to save history.';error_log($e->getMessage());}
}
if($_SERVER['REQUEST_METHOD']==='POST' && (int)isset($_POST['review_history']) && in_array($role,[1,2],true)){$p=(int)$_POST['pregnancy_id'];$db->prepare('UPDATE tbl_maternal_history SET reviewed_by=?,reviewed_at=CURRENT_TIMESTAMP WHERE pregnancy_id=? AND mother_id=?')->execute([$_SESSION['u_id'],$p,$id]);audit_log($db,$_SESSION['u_id'],'REVIEW_MATERNAL_HISTORY','tbl_maternal_history',$p);$msg='History review recorded.';}
if($_SERVER['REQUEST_METHOD']==='POST' && (int)isset($_POST['save_call_consent'])){
 if(!in_array($role,[1,2,3],true)){http_response_code(403);exit('Not authorized to manage call consent.');}
 try{
  $status=(string)($_POST['call_consent_status']??'');$source=trim((string)($_POST['call_consent_source']??''));
  if(!in_array($status,['granted','withdrawn'],true))throw new RuntimeException('Choose granted or withdrawn.');
  if($source===''||mb_strlen($source)>255)throw new RuntimeException('Record where the consent or withdrawal was documented (1-255 characters).');
  $db->beginTransaction();$motherLock=$db->prepare('SELECT mother_id FROM tbl_mothers WHERE mother_id=? FOR UPDATE');$motherLock->execute([$id]);if(!$motherLock->fetchColumn())throw new RuntimeException('Mother record not found.');
  $stmt=$db->prepare("INSERT INTO mcare_call_consent(mother_id,consent_status,consent_source,consented_at,withdrawn_at,recorded_by) VALUES(?,?,?,IF(?='granted',CURRENT_TIMESTAMP,NULL),IF(?='withdrawn',CURRENT_TIMESTAMP,NULL),?) ON DUPLICATE KEY UPDATE consent_status=VALUES(consent_status),consent_source=VALUES(consent_source),consented_at=IF(VALUES(consent_status)='granted',CURRENT_TIMESTAMP,consented_at),withdrawn_at=IF(VALUES(consent_status)='withdrawn',CURRENT_TIMESTAMP,NULL),recorded_by=VALUES(recorded_by)");
  $stmt->execute([$id,$status,$source,$status,$status,(int)$_SESSION['u_id']]);
  $activeChannels=[];if($status==='withdrawn'){$db->prepare("UPDATE mcare_outbound_calls SET status='cancelled',ended_at=CURRENT_TIMESTAMP,failure_reason='Automated-call consent withdrawn' WHERE mother_id=? AND status IN ('queued','pending')")->execute([$id]);$aq=$db->prepare("SELECT call_id,asterisk_channel FROM mcare_outbound_calls WHERE mother_id=? AND status IN ('initiating','ringing','answered','in_progress')");$aq->execute([$id]);$activeChannels=$aq->fetchAll(PDO::FETCH_ASSOC);}
  audit_log($db,(int)$_SESSION['u_id'],'AUTOMATED_CALL_CONSENT','mcare_call_consent',$id,null,['status'=>$status]);
  $db->commit();
  if($status==='withdrawn'&&$activeChannels){require_once __DIR__.'/inc/asterisk_ami.php';foreach($activeChannels as $activeCall){if(empty($activeCall['asterisk_channel']))continue;try{mcare_ami_hangup(mcare_ami_settings(),(string)$activeCall['asterisk_channel'],'mcare-optout-'.bin2hex(random_bytes(10)));$db->prepare("UPDATE mcare_outbound_calls SET status='cancelled',ended_at=CURRENT_TIMESTAMP,failure_reason='Automated-call consent withdrawn' WHERE call_id=? AND status IN ('initiating','ringing','answered','in_progress')")->execute([(int)$activeCall['call_id']]);$db->prepare("INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,'cancelled','Active call ended after automated-call consent withdrawal')")->execute([(int)$activeCall['call_id']]);}catch(Throwable $hangupError){error_log('Could not hang up call after consent withdrawal: '.$hangupError->getMessage());$err='Consent was withdrawn, but an active call could not be ended automatically. Hang up the channel in Asterisk immediately.';}}}
  $msg=$status==='granted'?'Automated-call consent recorded.':'Automated calls withdrawn; no new calls can be placed.';
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$err=$e instanceof RuntimeException?$e->getMessage():'Could not update automated-call consent.';if(!($e instanceof RuntimeException))error_log('M-CARE call consent error: '.$e->getMessage());}
}
$callConsent=['consent_status'=>'not_recorded','consent_source'=>null,'consented_at'=>null,'withdrawn_at'=>null];$callConsentAvailable=true;
try{$cq=$db->prepare('SELECT consent_status,consent_source,consented_at,withdrawn_at FROM mcare_call_consent WHERE mother_id=?');$cq->execute([$id]);$callConsent=array_merge($callConsent,$cq->fetch(PDO::FETCH_ASSOC)?:[]);}catch(Throwable $e){$callConsentAvailable=false;}
$s=$db->prepare("SELECT p.*,FLOOR((CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp) WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE) ELSE NULL END)/7) ga_weeks,MOD(CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp) WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE) ELSE NULL END,7) ga_days,h.* FROM tbl_pregnancies p LEFT JOIN tbl_maternal_history h ON h.pregnancy_id=p.pregnancy_id WHERE p.mother_id=? ORDER BY p.created_at DESC");$s->execute([$id]);$pregnancies=$s->fetchAll(PDO::FETCH_ASSOC);
$s=$db->prepare("SELECT a.*,CONCAT(u.f_name,' ',u.l_name) recorder FROM tbl_anc_visits a LEFT JOIN tbl_users u ON u.u_id=a.recorded_by WHERE a.mother_id=? ORDER BY a.visit_date DESC");$s->execute([$id]);$anc=$s->fetchAll(PDO::FETCH_ASSOC);
$s=$db->prepare("SELECT a.*,r.report_date,r.symptoms_json FROM tbl_alerts a LEFT JOIN tbl_symptom_reports r ON r.report_id=a.report_id WHERE a.mother_id=? ORDER BY a.created_at DESC LIMIT 10");$s->execute([$id]);$alerts=$s->fetchAll(PDO::FETCH_ASSOC);
$s=$db->prepare("SELECT r.*,f.facility_name FROM tbl_referrals r LEFT JOIN tbl_facilities f ON f.facility_id=r.referred_to_facility WHERE r.mother_id=? ORDER BY r.referral_date DESC LIMIT 10");$s->execute([$id]);$referrals=$s->fetchAll(PDO::FETCH_ASSOC);
$page_title='Mother Case Profile';$breadcrumb=[['Home','home'],['Mothers','mothers'],['Case Profile','']];include 'inc/links.php';include 'inc/header.php';$e=fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES,'UTF-8');
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php';?><section role="main" class="content-body"><?php include 'inc/inner-header.php';?>
<div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i> <strong>Emergency pathway:</strong> This dashboard does not provide emergency care. For an emergency, follow the approved facility protocol and arrange immediate clinical assessment.</div>
<?php if($msg):?><div class="alert alert-success"><?=$e($msg)?></div><?php endif;?>
<?php if($err):?><div class="alert alert-danger"><?=$e($err)?></div><?php endif;?>
<div class="row">
  <div class="col-md-4">

    <section class="panel">
      <header class="panel-heading">
        <div class="panel-actions">
          <a class="btn btn-xs btn-primary" href="pregnancies?mother_id=<?=$id?>">Pregnancy</a>
          <a class="btn btn-xs btn-success" href="mother_roadmap?mother_id=<?=$id?>">Roadmap</a>
          <a class="btn btn-xs btn-info" href="anc_visits">ANC</a>
          <a class="btn btn-xs btn-warning" href="symptom_reports?action=add">Report symptom</a>
        </div>
        <h2 class="panel-title"><i class="fa fa-female"></i> <?=$e($mother['f_name'].' '.$mother['l_name'])?></h2>
      </header>
      <div class="panel-body">
        <dl class="dl-horizontal" style="margin-bottom:0">
          <dt>Phone</dt><dd><?=$e($mother['phone']?:'Not recorded')?></dd>
          <dt>Location</dt><dd><?=$e(implode(', ',array_filter([$mother['village'],$mother['cell'],$mother['sector'],$mother['district']]))?:'Not recorded')?></dd>
          <dt>CHW</dt><dd><?=$e($mother['chw_name']?:'Not assigned')?></dd>
          <dt>Facility</dt><dd><?=$e($mother['facility_name']?:'Not assigned')?></dd>
          <dt>Language</dt><dd><?=$e(strtoupper($mother['preferred_language']?:'rw'))?></dd>
          <dt>Consent</dt><dd><?=$mother['consent_given']?'Yes':'Not recorded'?></dd>
        </dl>
      </div>
    </section>

    <?php include __DIR__.'/inc/outbound_call_controls.php'; ?>

    <section class="panel">
      <header class="panel-heading">
        <h2 class="panel-title">Record first assessment history</h2>
      </header>
      <div class="panel-body">
        <?php if(in_array($role,[1,2,3],true)): ?>
        <form method="post" class="form-horizontal">
          <input type="hidden" name="save_history" value="1">
          <div class="form-group">
            <label class="col-md-3 control-label">Pregnancy</label>
            <div class="col-md-9">
              <select class="form-control" name="pregnancy_id" required>
                <option value="">Choose pregnancy</option>
                <?php foreach($pregnancies as $p):?>
                <option value="<?=$p['pregnancy_id']?>">Episode <?=$p['pregnancy_id']?> &middot; <?=ucfirst($p['pregnancy_status'])?></option>
                <?php endforeach;?>
              </select>
            </div>
          </div>
          <p class="text-muted" style="margin-left:15px;font-size:12px">Record reported history for professional review. These flags do not diagnose or determine treatment.</p>
          <?php foreach(['previous_preeclampsia'=>'Preeclampsia','chronic_hypertension'=>'Hypertension','diabetes'=>'Diabetes','kidney_disease'=>'Kidney disease','multiple_pregnancy'=>'Multiple pregnancy','previous_stillbirth'=>'Stillbirth','previous_severe_complication'=>'Severe complication'] as $n=>$label):?>
          <div class="form-group" style="margin-bottom:4px">
            <div class="col-md-offset-3 col-md-9">
              <label class="checkbox-inline"><input type="checkbox" name="<?=$n?>"> <?=$label?></label>
            </div>
          </div>
          <?php endforeach;?>
          <div class="form-group">
            <label class="col-md-3 control-label">Medical history</label>
            <div class="col-md-9"><textarea class="form-control" rows="2" name="medical_history"></textarea></div>
          </div>
          <div class="form-group">
            <label class="col-md-3 control-label">Obstetric history</label>
            <div class="col-md-9"><textarea class="form-control" rows="2" name="obstetric_history"></textarea></div>
          </div>
          <div class="form-group">
            <div class="col-md-offset-3 col-md-9">
              <button class="btn btn-primary">Save history</button>
            </div>
          </div>
        </form>
        <?php else: ?>
        <p class="text-muted">History entry is performed by the assigned CHW or healthcare professional.</p>
        <?php endif; ?>
      </div>
    </section>

  </div><!-- /.col-md-4 -->

  <div class="col-md-8">

    <section class="panel">
      <header class="panel-heading">
        <h2 class="panel-title">Pregnancy and dating summary</h2>
      </header>
      <div class="panel-body">
        <div class="table-responsive">
          <table class="table table-bordered table-striped mb-none" id="datatable-default">
            <thead><tr><th>Episode</th><th>Gestation</th><th>EDD</th><th>Dating</th><th>Trimester</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach($pregnancies as $p):$w=max(0,(int)$p['ga_weeks']);$trim=$w<14?1:($w<28?2:3);?>
              <tr>
                <td>#<?=$p['pregnancy_id']?></td>
                <td><?=($p['lmp']||$p['ultrasound_edd'])?$w.'w '.(int)$p['ga_days'].'d':'Needs dating'?></td>
                <td><?=$e($p['edd']?:'Not set')?></td>
                <td><?=$e($p['dating_source']?:'LMP')?> <small>(<?=$e($p['dating_confidence']?:'unknown')?>)</small></td>
                <td><?=($p['lmp']||$p['ultrasound_edd'])?'Trimester '.$trim:'&mdash;'?></td>
                <td><span class="label label-<?=$p['pregnancy_status']==='active'?'success':($p['pregnancy_status']==='completed'?'primary':'default')?>"><?=$e(ucfirst($p['pregnancy_status']))?></span></td>
              </tr>
              <?php endforeach;?>

            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section class="panel">
      <header class="panel-heading">
        <h2 class="panel-title">Risk history and missing baseline items</h2>
      </header>
      <div class="panel-body">
        <?php if($pregnancies):$latest=$pregnancies[0];$riskLabels=['previous_preeclampsia'=>'Previous preeclampsia','chronic_hypertension'=>'Chronic hypertension','diabetes'=>'Diabetes','kidney_disease'=>'Kidney disease','multiple_pregnancy'=>'Multiple pregnancy','previous_stillbirth'=>'Previous stillbirth','previous_severe_complication'=>'Previous severe complication'];?>
        <div class="row">
          <div class="col-sm-7">
            <strong>Reported factors for latest pregnancy</strong>
            <ul class="mt-xs">
              <?php $any=false;foreach($riskLabels as $k=>$l)if(!empty($latest[$k])){$any=true;echo '<li>'.$e($l).' &mdash; needs clinician review</li>';}if(!$any)echo '<li>No history recorded yet</li>';?>
            </ul>
            <?php if(!empty($latest['history_id'])):?>
            <p>Clinician review: <?=$latest['reviewed_at']?$e('Reviewed '.$latest['reviewed_at']):'Pending'?></p>
            <?php if(in_array($role,[1,2],true)):?>
            <form method="post">
              <input type="hidden" name="review_history" value="1">
              <input type="hidden" name="pregnancy_id" value="<?=$latest['pregnancy_id']?>">
              <button class="btn btn-xs btn-info">Record review</button>
            </form>
            <?php endif;endif;?>
          </div>
          <div class="col-sm-5">
            <strong>Completeness prompts</strong>
            <ul class="mt-xs">
              <li>Blood pressure: <?=!empty($anc[0]['bp_systolic'])?'<span class="label label-success">recorded</span>':'<span class="label label-default">not recorded</span>'?></li>
              <li>Urine protein: <?=!empty($anc[0]['urine_protein'])?'<span class="label label-success">recorded</span>':'<span class="label label-default">not recorded</span>'?></li>
              <li>HIV screening: <?=!empty($anc[0]['hiv_status'])?'<span class="label label-success">recorded</span>':'<span class="label label-default">not recorded</span>'?></li>
              <li>Syphilis screening: <?=!empty($anc[0]['syphilis_status'])?'<span class="label label-success">recorded</span>':'<span class="label label-default">not recorded</span>'?></li>
            </ul>
          </div>
        </div>
        <p class="text-muted" style="font-size:12px;margin-top:8px">Completeness prompts are administrative; clinicians determine assessment, urgency, and care plans.</p>
        <?php endif;?>
      </div>
    </section>

    <section class="panel">
      <header class="panel-heading">
        <h2 class="panel-title">Recent ANC observations</h2>
      </header>
      <div class="panel-body">
        <div class="table-responsive">
          <table class="table table-bordered table-striped mb-none">
            <thead><tr><th>Date</th><th>GA (wks)</th><th>BP</th><th>Temp</th><th>Weight</th><th>Provider</th></tr></thead>
            <tbody>
              <?php foreach(array_slice($anc,0,8) as $a):?>
              <tr>
                <td><?=$e($a['visit_date'])?></td>
                <td><?=$e($a['gestational_age_weeks']?:'&mdash;')?></td>
                <td><?=$e(($a['bp_systolic']&&$a['bp_diastolic'])?$a['bp_systolic'].'/'.$a['bp_diastolic']:'&mdash;')?></td>
                <td><?=$e($a['temperature_c']?:'&mdash;')?></td>
                <td><?=$e($a['weight']?:'&mdash;')?></td>
                <td><?=$e($a['recorder']?:'&mdash;')?></td>
              </tr>
              <?php endforeach;?>

            </tbody>
          </table>
        </div>
      </div>
    </section>

    <div class="row">
      <div class="col-md-6">
        <section class="panel">
          <header class="panel-heading">
            <h2 class="panel-title">Alerts</h2>
          </header>
          <div class="panel-body">
            <?php if($alerts): foreach($alerts as $a):
              $lvl=$a['alert_level'];
              $lc=$lvl==='high'?'danger':($lvl==='medium'?'warning':($lvl==='low'?'info':'default'));
            ?>
            <p>
              <span class="label label-<?=$lc?>"><?=$e(strtoupper($lvl))?></span>
              <?=$e($a['status'])?> &middot; <small><?=$e($a['created_at'])?></small>
            </p>
            <?php endforeach; else:?>
            <p class="text-muted">No alert history.</p>
            <?php endif;?>
          </div>
        </section>
      </div>
      <div class="col-md-6">
        <section class="panel">
          <header class="panel-heading">
            <h2 class="panel-title">Referral tracking</h2>
          </header>
          <div class="panel-body">
            <?php if($referrals): foreach($referrals as $r):
              $rs=$r['status'];
              $rc=$rs==='completed'?'success':($rs==='pending'?'warning':($rs==='cancelled'?'danger':'default'));
            ?>
            <p>
              <b><?=$e($r['facility_name']?:'Facility not assigned')?></b>
              <span class="label label-<?=$rc?>"><?=$e(ucfirst($rs))?></span>
              &middot; <small><?=$e($r['referral_date'])?></small>
            </p>
            <?php endforeach; else:?>
            <p class="text-muted">No referral history.</p>
            <?php endif;?>
          </div>
        </section>
      </div>
    </div>

  </div><!-- /.col-md-8 -->
</div><!-- /.row -->
</section></div><?php include 'inc/footer.php';include 'inc/scripts.php';?>
