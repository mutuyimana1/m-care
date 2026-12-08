<?php
declare(strict_types=1);
require_once __DIR__.'/inc/connect.php';
require_once __DIR__.'/inc/auth.php';
if(!in_array((int)$_SESSION['log_role'],[1,2,3],true)){http_response_code(403);exit('Not authorized.');}
$role=(int)$_SESSION['log_role'];$user=(int)$_SESSION['u_id'];$facility=(int)($_SESSION['facility_id']??0);
$outboundPage=match(basename($_SERVER['SCRIPT_NAME']??'')){'outbound_requests.php'=>'requests','outbound_history.php'=>'history',default=>'selection'};
$scope='';$args=[];if($role===2){$scope=' AND m.facility_id=?';$args[]=$facility;}elseif($role===3){$scope=' AND m.chw_id=?';$args[]=$user;}
$error='';$calls=[];$callbacks=[];$eligible=[];$responses=[];$stats=[];
try{
 if($outboundPage==='history'){$q=$db->prepare("SELECT c.call_id,c.call_uuid,c.vonage_uuid,c.ivr_script_key,c.purpose,c.status,c.language,c.started_at,c.answered_at,c.ended_at,c.duration_seconds,c.retry_count,c.failure_reason,c.created_at,m.mother_id,m.f_name,m.l_name FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.purpose='vonage_ivr'$scope ORDER BY c.call_id DESC LIMIT 100");$q->execute($args);$calls=$q->fetchAll(PDO::FETCH_ASSOC);
  $r=$db->prepare('SELECT step_key,digits,timed_out,received_at FROM mcare_vonage_ivr_responses WHERE call_id=? ORDER BY received_at');foreach($calls as &$call){$r->execute([$call['call_id']]);$responses[(int)$call['call_id']]=$r->fetchAll(PDO::FETCH_ASSOC);}unset($call);
  $q=$db->prepare("SELECT COUNT(*) total,SUM(c.status='completed') completed,SUM(c.status IN('pending','initiating','ringing','answered','in_progress')) active,SUM(c.status IN('failed','busy','no_answer')) unsuccessful FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.purpose='vonage_ivr' AND c.created_at>=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 30 DAY)$scope");$q->execute($args);$stats=$q->fetch(PDO::FETCH_ASSOC)?:[];
 }elseif($outboundPage==='requests'){$q=$db->prepare("SELECT b.callback_id,b.call_id,b.requested_at,b.status,m.mother_id,m.f_name,m.l_name,m.phone FROM mcare_call_back_requests b JOIN tbl_mothers m ON m.mother_id=b.mother_id WHERE b.status='pending'$scope ORDER BY b.requested_at LIMIT 100");$q->execute($args);$callbacks=$q->fetchAll(PDO::FETCH_ASSOC);
 }else{$q=$db->prepare("SELECT m.mother_id,m.f_name,m.l_name,m.phone,COALESCE(co.consent_status,'not_recorded') AS consent_status FROM tbl_mothers m LEFT JOIN mcare_call_consent co ON co.mother_id=m.mother_id WHERE m.is_active=1$scope ORDER BY m.f_name,m.l_name");$q->execute($args);$eligible=$q->fetchAll(PDO::FETCH_ASSOC);
  $q=$db->prepare("SELECT COUNT(*) total,SUM(c.status='completed') completed,SUM(c.status IN('pending','initiating','ringing','answered','in_progress')) active,SUM(c.status IN('failed','busy','no_answer')) unsuccessful FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.purpose='vonage_ivr' AND c.created_at>=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 30 DAY)$scope");$q->execute($args);$stats=$q->fetch(PDO::FETCH_ASSOC)?:[];
 }
}catch(Throwable $e){$error='Vonage call records are unavailable. Apply migrations/019_vonage_voice_calls.sql to the MySQL database.';error_log('Vonage call dashboard: '.$e->getMessage());}
$page_title=match($outboundPage){'requests'=>'Urgent and call-back requests','history'=>'Recent real call history',default=>'Select outbound call'};$breadcrumb=[['Home','home'],[$page_title,'']];include 'inc/links.php';include 'inc/header.php';$e=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES,'UTF-8');
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php';?><section role="main" class="content-body">
<?php include 'inc/inner-header.php'; ?>
<?php if($error):?><div class="alert alert-warning"><?=$e($error)?></div><?php else:?>

<?php if($outboundPage==='selection'):?>
<div class="row">
    <div class="col-sm-3"><section class="panel panel-featured-left panel-featured-primary"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-primary"><i class="fa fa-phone"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Calls · 30 days'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['total']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left panel-featured-secondary"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-success"><i class="fa fa-check"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Completed'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['completed']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left" style="border-left-color:#e67e22"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#fff3df;color:#a16b19"><i class="fa fa-refresh"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Active'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['active']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left" style="border-left-color:#e74c3c"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#fff0ef;color:#b44c4c"><i class="fa fa-phone-square"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Busy / No answer / Failed'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['unsuccessful']??0)?></strong></div></div></div></div></div></section></div>
</div>
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-phone"></i> <?=$e($t('Place one real telephone call'))?></h2>
            </header>
            <div class="panel-body">
                <form id="mcare-vonage-start" class="form-horizontal">
                    <input type="hidden" name="_csrf" value="<?=$e($_SESSION['csrf_token'])?>">
                    <div class="form-group">
                        <label class="col-md-2 control-label"><?=$e($t('Woman'))?></label>
                        <div class="col-md-4"><select id="vonage-mother" class="form-control select2" name="mother_id" required><option value=""><?=$e($t('Select a woman'))?></option><?php foreach($eligible as $m):?><option value="<?=(int)$m['mother_id']?>"><?=$e($m['f_name'].' '.$m['l_name'].' · '.(trim((string)$m['phone'])?:$t('no phone')).' · '.$t('consent').': '.$t($m['consent_status']))?></option><?php endforeach;?></select></div>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label"><?=$e($t('Language'))?></label>
                        <div class="col-md-2"><select id="vonage-language" class="form-control" name="language"><option value="rw"><?=$e($t('Kinyarwanda'))?></option><option value="en"><?=$e($t('English'))?></option></select></div>
                    </div>
                    <div class="form-group">
                        <label class="col-md-2 control-label"><?=$e($t('Approved script'))?></label>
                        <div class="col-md-3"><select id="vonage-script" class="form-control" name="ivr_script_key"><option value="maternal_wellbeing"><?=$e($t('Maternal wellbeing and follow-up'))?></option><option value="danger_signs"><?=$e($t('Danger signs and urgent care'))?></option></select></div>
                    </div>
                    <div class="form-group">
                        <div class="col-md-offset-2 col-md-6">
                            <button type="submit" class="btn btn-primary"><i class="fa fa-phone"></i> <?=$e($t('Call now'))?></button>
                            <a href="auto_call_schedule" class="btn btn-default" style="margin-left:6px;"><i class="fa fa-calendar-plus-o"></i> <?=$e($t('Schedule calls'))?></a>
                        </div>
                    </div>
                </form>
                <p id="vonage-result" aria-live="polite"></p>
                <?php if($role===1):?><p class="text-muted" style="font-size:11px;margin-top:10px;">If you have updated voice prompts in the database, <button type="button" id="refresh-prompt-cache" class="btn btn-xs btn-default">Refresh voice prompt cache</button> <span id="cache-result"></span></p><?php endif;?>
            </div>
        </section>
    </div>
</div>

<?php elseif($outboundPage==='requests'):?>
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-reply"></i> Urgent and call-back requests</h2>
            </header>
            <div class="panel-body">
                <table class="table table-bordered table-striped mb-none" id="datatable-default">
                    <thead><tr><th>Woman</th><th>Phone</th><th>Call #</th><th>Requested</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach($callbacks as $c):?>
                        <tr>
                            <td><a href="mother_profile?id=<?=(int)$c['mother_id']?>"><?=$e($c['f_name'].' '.$c['l_name'])?></a></td>
                            <td><?=$e($c['phone'])?></td>
                            <td>#<?=(int)$c['call_id']?></td>
                            <td><?=$e($c['requested_at'])?></td>
                            <td>
                                <button class="btn btn-success btn-xs callback-status" data-id="<?=(int)$c['callback_id']?>" data-status="contacted">Mark contacted</button>
                                <button class="btn btn-default btn-xs callback-status" data-id="<?=(int)$c['callback_id']?>" data-status="cancelled">Dismiss</button>
                            </td>
                        </tr>
                    <?php endforeach;?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php else:?>
<p id="vonage-result" aria-live="polite"></p>
<div class="row">
    <div class="col-sm-3"><section class="panel panel-featured-left panel-featured-primary"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-primary"><i class="fa fa-phone"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Calls · 30 days'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['total']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left panel-featured-secondary"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-success"><i class="fa fa-check"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Completed'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['completed']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left" style="border-left-color:#e67e22"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#fff3df;color:#a16b19"><i class="fa fa-refresh"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Active'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['active']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left" style="border-left-color:#e74c3c"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#fff0ef;color:#b44c4c"><i class="fa fa-phone-square"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Busy / No answer / Failed'))?></h4><div class="info"><strong class="amount"><?=(int)($stats['unsuccessful']??0)?></strong></div></div></div></div></div></section></div>
</div>
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-list-alt"></i> Recent real call history <small class="text-muted">Latest calls with outcomes and keypad activity</small></h2>
            </header>
            <div class="panel-body">
                <table class="table table-bordered table-striped mb-none" id="datatable-default">
                    <thead><tr><th>Call</th><th>Woman</th><th>Script &amp; Language</th><th>Outcome</th><th>Started</th><th>Duration</th><th>Keypad</th><th>Details</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach($calls as $c): $startTime=$c['started_at']?:$c['created_at']; ?>
                        <tr>
                            <td><span class="label label-default">#<?=(int)$c['call_id']?></span></td>
                            <td><a href="mother_profile?id=<?=(int)$c['mother_id']?>"><?=$e($c['f_name'].' '.$c['l_name'])?></a></td>
                            <td><?=$e(ucwords(str_replace('_',' ',$c['ivr_script_key'])))?> <span class="label label-info"><?=$e(strtoupper($c['language']))?></span></td>
                            <td>
                                <?php $st=strtolower($c['status']); $lc=in_array($st,['completed'],true)?'success':(in_array($st,['failed','busy','no_answer','cancelled'],true)?'danger':(in_array($st,['pending','initiating','ringing','answered','in_progress'],true)?'warning':'default')); ?>
                                <span class="label label-<?=$lc?>"><?=$e(ucwords(str_replace('_',' ',$c['status'])))?></span>
                                <?php if($c['failure_reason']):?><br><small class="text-danger"><?=$e($c['failure_reason'])?></small><?php endif;?>
                            </td>
                            <td><?=$e(date('d M Y',strtotime((string)$startTime)))?><br><small class="text-muted"><?=$e(date('H:i',strtotime((string)$startTime)))?></small></td>
                            <td><?=$c['duration_seconds']!==null?$e($c['duration_seconds']).' sec':'—'?></td>
                            <td>
                                <?php if(!empty($responses[(int)$c['call_id']])): foreach($responses[(int)$c['call_id']] as $answer):?>
                                    <small><?=$e(ucwords(str_replace('_',' ',$answer['step_key'])))?> <kbd><?=$e($answer['digits']?:'timeout')?></kbd></small><br>
                                <?php endforeach; else:?><span class="text-muted">No input</span><?php endif;?>
                            </td>
                            <td>
                                <details><summary class="btn btn-xs btn-default">View</summary>
                                <small><strong>UUID:</strong> <?=$e($c['vonage_uuid']?:'Not assigned')?><br>
                                <strong>Answered:</strong> <?=$e($c['answered_at']?date('d M Y, H:i',strtotime((string)$c['answered_at'])):'Not answered')?>
                                <?php if($c['failure_reason']):?><br><strong>Failure:</strong> <?=$e($c['failure_reason'])?><?php endif;?></small>
                                </details>
                            </td>
                            <td><?php if(in_array($c['status'],['busy','no_answer','failed'],true)&&(int)$c['retry_count']<2):?><button type="button" class="btn btn-warning btn-xs vonage-retry" data-call="<?=(int)$c['call_id']?>" data-mother="<?=(int)$c['mother_id']?>" data-language="<?=$e($c['language'])?>" data-script="<?=$e($c['ivr_script_key'])?>"><i class="fa fa-repeat"></i> Retry</button><?php else:?>—<?php endif;?></td>
                        </tr>
                    <?php endforeach;?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
<?php endif;?><?php endif;?>
<script>
document.getElementById('mcare-vonage-start')?.addEventListener('submit',async event=>{event.preventDefault();const form=event.currentTarget,button=event.submitter,result=document.getElementById('vonage-result');button.disabled=true;result.textContent='Submitting a real Vonage PSTN call…';try{const data=new FormData(form);data.append('action','start');const response=await fetch('vonage_call_api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:new URLSearchParams(data)});const body=await response.json();if(!response.ok||!body.ok){result.textContent=(body.provider_http_status?'Vonage HTTP '+body.provider_http_status+': ':'')+(body.error||JSON.stringify(body.provider_response||{}));return;}result.textContent='Vonage response: '+JSON.stringify(body.provider_response)+' — request accepted, which does not confirm ringing or answer.';setTimeout(()=>location.reload(),2500);}catch(error){result.textContent=error.message||'Could not submit the call.';}finally{button.disabled=false;}});
document.addEventListener('click',async event=>{const button=event.target.closest('.callback-status');if(!button)return;button.disabled=true;try{const response=await fetch('outbound_call_api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:new URLSearchParams({_csrf:<?=json_encode($_SESSION['csrf_token'])?>,action:'callback_resolve',callback_id:button.dataset.id,status:button.dataset.status})});const body=await response.json();if(!response.ok||!body.ok)throw new Error(body.error||'Update failed');location.reload();}catch(error){alert(error.message);button.disabled=false;}});
document.addEventListener('click',async event=>{const button=event.target.closest('.vonage-retry');if(!button)return;button.disabled=true;const result=document.getElementById('vonage-result');try{const response=await fetch('vonage_call_api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:new URLSearchParams({_csrf:<?=json_encode($_SESSION['csrf_token'])?>,action:'start',mother_id:button.dataset.mother,retry_of:button.dataset.call,language:button.dataset.language,ivr_script_key:button.dataset.script})});const body=await response.json();if(!response.ok||!body.ok)throw new Error(body.error||JSON.stringify(body.provider_response||{}));result.textContent='Vonage accepted retry '+body.vonage_uuid+'; this does not confirm ringing or answer.';setTimeout(()=>location.reload(),2000);}catch(error){result.textContent=error.message;}finally{button.disabled=false;}});
document.getElementById('refresh-prompt-cache')?.addEventListener('click',async btn=>{btn.target.disabled=true;const r=document.getElementById('cache-result');r.textContent='Refreshing…';try{const res=await fetch('vonage_refresh_cache.php',{credentials:'same-origin'});const b=await res.json();r.textContent=b.ok?'Done — '+b.prompts+' prompts cached.':(b.error||'Failed');}catch(e){r.textContent=e.message;}finally{btn.target.disabled=false;}});
if(<?=(int)($stats['active']??0)?>>0)setInterval(()=>location.reload(),10000);

</script>
</section></div>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
