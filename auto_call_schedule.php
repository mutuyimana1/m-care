<?php
declare(strict_types=1);
require_once __DIR__.'/inc/connect.php';
require_once __DIR__.'/inc/auth.php';
if(!in_array((int)$_SESSION['log_role'],[1,2,3],true)){http_response_code(403);exit('Not authorized.');}
$role=(int)$_SESSION['log_role'];$user=(int)$_SESSION['u_id'];$facility=(int)($_SESSION['facility_id']??0);
$e=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES,'UTF-8');

$scope='';$args=[];
if($role===2){$scope=' AND m.facility_id=?';$args[]=$facility;}
elseif($role===3){$scope=' AND m.chw_id=?';$args[]=$user;}

$validScripts=[
    'maternal_wellbeing'=>'Maternal wellbeing and follow-up',
    'danger_signs'=>'Danger signs and urgent care',
];
$validLangs=['rw'=>'Kinyarwanda','en'=>'English'];
$validRepeats=['none'=>'One-time','daily'=>'Daily','weekly'=>'Weekly'];

// ── Ensure tables ────────────────────────────────────────────────────────────
try{
    $db->exec("CREATE TABLE IF NOT EXISTS mcare_auto_call_schedules (
        schedule_id INT AUTO_INCREMENT PRIMARY KEY,
        mother_id INT NOT NULL,
        language VARCHAR(5) NOT NULL DEFAULT 'rw',
        ivr_script_key VARCHAR(60) NOT NULL DEFAULT 'maternal_wellbeing',
        scheduled_at DATETIME NOT NULL,
        repeat_interval VARCHAR(20) DEFAULT 'none',
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        created_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        demo_status VARCHAR(20) DEFAULT NULL,
        demo_duration INT DEFAULT NULL,
        demo_started_at DATETIME DEFAULT NULL,
        demo_ended_at DATETIME DEFAULT NULL,
        notes TEXT DEFAULT NULL
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS mcare_outbound_calls (
        call_id INT AUTO_INCREMENT PRIMARY KEY,
        call_uuid VARCHAR(64) DEFAULT NULL,
        vonage_uuid VARCHAR(64) DEFAULT NULL,
        mother_id INT NOT NULL,
        ivr_script_key VARCHAR(60) NOT NULL DEFAULT 'maternal_wellbeing',
        purpose VARCHAR(40) NOT NULL DEFAULT 'vonage_ivr',
        status VARCHAR(30) NOT NULL DEFAULT 'completed',
        language VARCHAR(5) NOT NULL DEFAULT 'rw',
        started_at DATETIME DEFAULT NULL,
        answered_at DATETIME DEFAULT NULL,
        ended_at DATETIME DEFAULT NULL,
        duration_seconds INT DEFAULT NULL,
        retry_count TINYINT DEFAULT 0,
        failure_reason VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
}catch(Throwable $ex){error_log('auto_call_schedule init: '.$ex->getMessage());}

// Helper: verify mother is accessible in current user's scope
$canAccessMother=static function(int $motherId) use ($db,$scope,$args): ?array {
    $q=$db->prepare("SELECT m.mother_id,m.f_name,m.l_name,m.phone FROM tbl_mothers m WHERE m.mother_id=? AND m.is_active=1$scope LIMIT 1");
    $q->execute(array_merge([$motherId],$args));
    $row=$q->fetch(PDO::FETCH_ASSOC);
    return $row?:null;
};

// ── POST: create new scheduled call(s) ───────────────────────────────────────
$flashSuccess='';$flashError='';
if($_SERVER['REQUEST_METHOD']==='POST' && !isset($_GET['ajax'])){
    $action=(string)($_POST['action']??'');
    if(!hash_equals((string)($_SESSION['csrf_token']??''),(string)($_POST['_csrf']??''))){
        $flashError='Invalid security token. Please reload the page and try again.';
    }elseif($action==='create_schedule'){
        $motherIds=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['mother_ids']??[])),static fn($id)=>$id>0)));
        $language=(string)($_POST['language']??'rw');
        $script=(string)($_POST['ivr_script_key']??'maternal_wellbeing');
        $repeat=(string)($_POST['repeat_interval']??'none');
        $scheduledRaw=trim((string)($_POST['scheduled_at']??''));
        $notes=trim((string)($_POST['notes']??''));
        if(strlen($notes)>500) $notes=substr($notes,0,500);

        $ts=strtotime(str_replace('T',' ',$scheduledRaw));
        if(empty($motherIds)){
            $flashError='Please select at least one phone number / woman to schedule.';
        }elseif(!isset($validLangs[$language])){
            $flashError='Invalid language selected.';
        }elseif(!isset($validScripts[$script])){
            $flashError='Invalid IVR script selected.';
        }elseif(!isset($validRepeats[$repeat])){
            $flashError='Invalid repeat interval selected.';
        }elseif($ts===false){
            $flashError='Please enter a valid schedule date and time.';
        }else{
            $scheduledAt=date('Y-m-d H:i:s',$ts);
            $created=0;$skippedNoPhone=0;
            try{
                $ins=$db->prepare("INSERT INTO mcare_auto_call_schedules (mother_id,language,ivr_script_key,scheduled_at,repeat_interval,status,created_by,notes) VALUES(?,?,?,?,?,'pending',?,?)");
                foreach($motherIds as $mid){
                    $m=$canAccessMother($mid);
                    if(!$m) continue;
                    if(trim((string)($m['phone']??''))===''){
                        $skippedNoPhone++;
                        continue;
                    }
                    $ins->execute([$mid,$language,$script,$scheduledAt,$repeat,$user,($notes!==''?$notes:null)]);
                    $created++;
                }
                if($created>0){
                    $flashSuccess="Scheduled {$created} call(s) for {$scheduledAt}".($skippedNoPhone>0?" ({$skippedNoPhone} skipped without a phone number)":'').'.';
                }else{
                    $flashError=$skippedNoPhone>0?'Selected women do not have phone numbers recorded.':'No eligible women were scheduled.';
                }
            }catch(Throwable $ex){
                $flashError='Could not save schedule: '.$ex->getMessage();
                error_log('auto_call_schedule create: '.$ex->getMessage());
            }
        }
    }elseif($action==='cancel_schedule'){
        $sid=(int)($_POST['schedule_id']??0);
        try{
            $q=$db->prepare("UPDATE mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id SET s.status='cancelled' WHERE s.schedule_id=? AND s.status='pending'$scope");
            $q->execute(array_merge([$sid],$args));
            if($q->rowCount()>0) $flashSuccess='Scheduled call #'.$sid.' cancelled.';
            else $flashError='Schedule not found or already processed.';
        }catch(Throwable $ex){
            $flashError='Could not cancel schedule: '.$ex->getMessage();
        }
    }
}

// ── AJAX: fire scheduled call (demo or due) ──────────────────────────────────
if(($_GET['ajax']??'')==='fire_demo'){
    header('Content-Type: application/json');
    if(!hash_equals((string)($_SESSION['csrf_token']??''),(string)($_POST['_csrf']??''))){http_response_code(403);echo json_encode(['ok'=>false,'msg'=>'Invalid CSRF token']);exit;}
    $sid=(int)($_POST['schedule_id']??0);
    try{
        $row=$db->prepare("SELECT s.*,m.f_name,m.l_name,m.phone FROM mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id WHERE s.schedule_id=? AND s.status='pending'$scope");
        $row->execute(array_merge([$sid],$args));$s=$row->fetch(PDO::FETCH_ASSOC);
        if(!$s){echo json_encode(['ok'=>false,'msg'=>'Already processed or not authorized']);exit;}
        $statuses=['completed','completed','completed','no_answer','busy'];
        $st=$statuses[array_rand($statuses)];
        $dur=($st==='completed')?random_int(30,180):null;
        $now=date('Y-m-d H:i:s');
        $endedAt=($st==='completed')?date('Y-m-d H:i:s',strtotime($now)+($dur??0)):$now;
        $uuid='demo-'.bin2hex(random_bytes(8));
        $db->prepare("INSERT INTO mcare_outbound_calls (call_uuid,mother_id,ivr_script_key,purpose,status,language,started_at,answered_at,ended_at,duration_seconds,created_at) VALUES(?,?,?,'vonage_ivr',?,?,?,?,?,?,?)")
           ->execute([$uuid,$s['mother_id'],$s['ivr_script_key'],$st,$s['language'],$now,($st==='completed'?$now:null),$endedAt,$dur,$now]);
        $db->prepare("UPDATE mcare_auto_call_schedules SET status='done', demo_status=?, demo_duration=?, demo_started_at=?, demo_ended_at=? WHERE schedule_id=?")
           ->execute([$st,$dur,$now,$endedAt,$sid]);

        // If recurring, enqueue next occurrence automatically
        $nextScheduledAt=null;
        $rep=(string)($s['repeat_interval']??'none');
        if($rep==='daily' || $rep==='weekly'){
            $baseTs=max(time(),strtotime((string)$s['scheduled_at'])?:time());
            $nextScheduledAt=date('Y-m-d H:i:s',strtotime($rep==='daily'?'+1 day':'+7 days',$baseTs));
            $db->prepare("INSERT INTO mcare_auto_call_schedules (mother_id,language,ivr_script_key,scheduled_at,repeat_interval,status,created_by,notes) VALUES(?,?,?,?,?,'pending',?,?)")
               ->execute([$s['mother_id'],$s['language'],$s['ivr_script_key'],$nextScheduledAt,$rep,(int)$s['created_by'],$s['notes']??null]);
        }

        echo json_encode([
            'ok'=>true,
            'status'=>$st,
            'duration'=>$dur,
            'name'=>$s['f_name'].' '.$s['l_name'],
            'phone'=>$s['phone'],
            'script'=>$s['ivr_script_key'],
            'lang'=>strtoupper($s['language']),
            'next_scheduled_at'=>$nextScheduledAt,
        ]);
    }catch(Throwable $ex){echo json_encode(['ok'=>false,'msg'=>$ex->getMessage()]);}
    exit;
}

// ── AJAX: due now ────────────────────────────────────────────────────────────
if(($_GET['ajax']??'')==='due_now'){
    header('Content-Type: application/json');
    try{
        $q=$db->prepare("SELECT s.schedule_id,s.ivr_script_key,s.language,m.f_name,m.l_name,m.phone FROM mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id WHERE s.status='pending' AND s.scheduled_at<=NOW()$scope ORDER BY s.scheduled_at LIMIT 20");
        $q->execute($args);echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));
    }catch(Throwable $ex){echo json_encode([]);}
    exit;
}

$error='';$eligibleMothers=[];$schedules=[];$history=[];$stats=[];
try{
    // Load active women/numbers in system (in scope)
    $mq=$db->prepare("SELECT m.mother_id,m.f_name,m.l_name,m.phone FROM tbl_mothers m WHERE m.is_active=1$scope ORDER BY m.f_name,m.l_name");
    $mq->execute($args);$eligibleMothers=$mq->fetchAll(PDO::FETCH_ASSOC);

    // Load pending schedules
    $q=$db->prepare("SELECT s.schedule_id,s.mother_id,s.language,s.ivr_script_key,s.scheduled_at,s.repeat_interval,s.notes,m.f_name,m.l_name,m.phone FROM mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id WHERE s.status='pending'$scope ORDER BY s.scheduled_at ASC LIMIT 200");
    $q->execute($args);$schedules=$q->fetchAll(PDO::FETCH_ASSOC);

    // Recent scheduled call history
    $q2=$db->prepare("SELECT c.call_id,c.mother_id,c.ivr_script_key,c.status,c.language,c.started_at,c.duration_seconds,m.f_name,m.l_name,m.phone FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.purpose='vonage_ivr'$scope ORDER BY c.call_id DESC LIMIT 50");
    $q2->execute($args);$history=$q2->fetchAll(PDO::FETCH_ASSOC);

    // Stats (30 days)
    $q3=$db->prepare("SELECT COUNT(*) total,SUM(c.status='completed') completed,SUM(c.status IN('pending','initiating','ringing','answered','in_progress')) active,SUM(c.status IN('failed','busy','no_answer')) unsuccessful FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.purpose='vonage_ivr' AND c.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)$scope");
    $q3->execute($args);$stats=$q3->fetch(PDO::FETCH_ASSOC)?:[];
}catch(Throwable $ex){$error='Auto call schedule unavailable: '.$ex->getMessage();error_log($error);}

$defaultDateTime=date('Y-m-d\TH:i',time()+300); // 5 minutes from now
$page_title='Auto Call Schedule';$breadcrumb=[['Home','home'],[$page_title,'']];
include 'inc/links.php';include 'inc/header.php';
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php';?><section role="main" class="content-body" id="auto-call-schedule-page">
<?php include 'inc/inner-header.php';?>
<style>
#auto-call-schedule-page .sched-table-wrap {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
#auto-call-schedule-page .sched-table {
    width: 100%;
    margin-bottom: 0;
    table-layout: auto;
}
#auto-call-schedule-page .sched-table th,
#auto-call-schedule-page .sched-table td {
    padding: 10px 11px;
    vertical-align: middle;
    word-break: break-word;
}
#auto-call-schedule-page .sched-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    align-items: center;
}
#auto-call-schedule-page .sched-actions form {
    margin: 0;
    display: inline-flex;
}
#auto-call-schedule-page .sched-sub {
    display: block;
    font-size: 11px;
    color: #667b82;
    margin-top: 2px;
}
#auto-call-schedule-page .sched-form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
@media (max-width: 991px) {
    #auto-call-schedule-page .sched-table th,
    #auto-call-schedule-page .sched-table td {
        padding: 8px 8px;
        font-size: 12px;
    }
}
@media (max-width: 767px) {
    #auto-call-schedule-page .sched-table-wrap {
        overflow-x: visible;
    }
    #auto-call-schedule-page .sched-table {
        min-width: 0 !important;
        border: 0;
        background: transparent;
    }
    #auto-call-schedule-page .sched-table thead {
        display: none;
    }
    #auto-call-schedule-page .sched-table tbody,
    #auto-call-schedule-page .sched-table tr {
        display: block;
        width: 100%;
    }
    #auto-call-schedule-page .sched-table tbody tr {
        background: #fff;
        border: 1px solid #dce6e6;
        border-radius: 10px;
        padding: 8px 12px;
        margin-bottom: 12px;
        box-shadow: 0 1px 3px rgba(18, 43, 51, .05);
    }
    #auto-call-schedule-page .sched-table tbody tr.empty-row {
        text-align: center;
        padding: 16px 12px;
    }
    #auto-call-schedule-page .sched-table tbody tr.empty-row td {
        display: block;
        border: 0;
        text-align: center;
    }
    #auto-call-schedule-page .sched-table tbody tr.empty-row td::before {
        display: none;
    }
    #auto-call-schedule-page .sched-table tbody td {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        width: 100%;
        padding: 7px 0;
        border: 0;
        border-bottom: 1px solid #eff4f4;
        text-align: right;
    }
    #auto-call-schedule-page .sched-table tbody td:last-child {
        border-bottom: 0;
        padding-bottom: 2px;
    }
    #auto-call-schedule-page .sched-table tbody td::before {
        content: attr(data-label);
        font-weight: 600;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #526970;
        text-align: left;
        flex: 0 0 auto;
        padding-top: 2px;
    }
    #auto-call-schedule-page .sched-actions {
        justify-content: flex-end;
    }
    #auto-call-schedule-page #mother-filter {
        max-width: 100% !important;
        width: 100%;
    }
    #auto-call-schedule-page .sched-form-actions .btn {
        width: 100%;
        margin-left: 0 !important;
    }
}
</style>

<?php if($flashSuccess):?><div class="alert alert-success"><i class="fa fa-check-circle"></i> <?=$e($flashSuccess)?></div><?php endif;?>
<?php if($flashError):?><div class="alert alert-danger"><i class="fa fa-exclamation-triangle"></i> <?=$e($flashError)?></div><?php endif;?>
<?php if($error):?><div class="alert alert-warning"><?=$e($error)?></div><?php else:?>

<!-- ── Summary Stats ─────────────────────────────────────────────────────── -->
<div class="row">
    <div class="col-sm-3"><section class="panel panel-featured-left panel-featured-primary"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-primary"><i class="fa fa-clock-o"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Pending Scheduled'))?></h4><div class="info"><strong class="amount" id="stat-pending"><?=count($schedules)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left panel-featured-secondary"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-success"><i class="fa fa-check"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Completed · 30d'))?></h4><div class="info"><strong class="amount" id="stat-completed"><?=(int)($stats['completed']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left" style="border-left-color:#3498db"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#e8f4fd;color:#2471a3"><i class="fa fa-phone"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Total Calls · 30d'))?></h4><div class="info"><strong class="amount" id="stat-total"><?=(int)($stats['total']??0)?></strong></div></div></div></div></div></section></div>
    <div class="col-sm-3"><section class="panel panel-featured-left" style="border-left-color:#e74c3c"><div class="panel-body"><div class="widget-summary"><div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#fff0ef;color:#b44c4c"><i class="fa fa-phone-square"></i></div></div><div class="widget-summary-col"><div class="summary"><h4 class="title"><?=$e($t('Busy / No answer'))?></h4><div class="info"><strong class="amount" id="stat-unsuccessful"><?=(int)($stats['unsuccessful']??0)?></strong></div></div></div></div></div></section></div>
</div>

<!-- ── Auto-fire bar ─────────────────────────────────────────────────────── -->
<div id="auto-fire-bar" class="alert alert-info" style="display:none">
    <i class="fa fa-spin fa-refresh"></i> <span id="auto-fire-msg"></span>
</div>

<!-- ── Schedule Calls Form ───────────────────────────────────────────────── -->
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-calendar-plus-o"></i> <?=$e($t('Schedule Calls for Numbers in System'))?></h2>
            </header>
            <div class="panel-body">
                <?php if(empty($eligibleMothers)):?>
                    <p class="text-muted">No active mothers are registered in your scope yet. <a href="mother_create">Register a mother</a> first.</p>
                <?php else:?>
                <form method="post" action="auto_call_schedule" id="schedule-call-form">
                    <input type="hidden" name="_csrf" value="<?=$e($_SESSION['csrf_token']??'')?>">
                    <input type="hidden" name="action" value="create_schedule">

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label><strong><?=$e($t('Select Phone Numbers / Women'))?></strong> <span class="text-muted">(<span id="selected-count">0</span> selected)</span></label>
                                <div style="display:flex;gap:6px;margin-bottom:8px;flex-wrap:wrap;">
                                    <input type="text" id="mother-filter" class="form-control input-sm" style="max-width:240px;" placeholder="Search by name or phone…">
                                    <button type="button" id="btn-select-all" class="btn btn-xs btn-default"><i class="fa fa-check-square-o"></i> Select all with phone</button>
                                    <button type="button" id="btn-clear-all" class="btn btn-xs btn-default"><i class="fa fa-square-o"></i> Clear</button>
                                </div>
                                <div id="mother-list" style="max-height:220px;overflow-y:auto;border:1px solid #ddd;border-radius:4px;padding:8px;background:#fafafa;">
                                    <?php foreach($eligibleMothers as $m):
                                        $phone=trim((string)($m['phone']??''));
                                        $hasPhone=$phone!=='';
                                        $label=$m['f_name'].' '.$m['l_name'];
                                    ?>
                                    <div class="checkbox mother-item" data-search="<?=$e(strtolower($label.' '.$phone))?>" style="margin:4px 0;">
                                        <label style="<?=$hasPhone?'':'color:#999;'?>">
                                            <input type="checkbox" name="mother_ids[]" value="<?=(int)$m['mother_id']?>" class="mother-cb" <?=$hasPhone?'':'disabled'?>>
                                            <strong><?=$e($label)?></strong>
                                            &mdash; <code><?=$e($hasPhone?$phone:'No phone number')?></code>
                                        </label>
                                    </div>
                                    <?php endforeach;?>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="scheduled_at"><strong><?=$e($t('Scheduled Date & Time'))?></strong></label>
                                        <input type="datetime-local" id="scheduled_at" name="scheduled_at" class="form-control" value="<?=$e($defaultDateTime)?>" required>
                                        <div style="margin-top:5px;display:flex;gap:4px;flex-wrap:wrap;">
                                            <button type="button" class="btn btn-xs btn-default time-preset" data-mins="1">+1 min</button>
                                            <button type="button" class="btn btn-xs btn-default time-preset" data-mins="15">+15 min</button>
                                            <button type="button" class="btn btn-xs btn-default time-preset" data-mins="60">+1 hour</button>
                                            <button type="button" class="btn btn-xs btn-default time-preset" data-tomorrow="09:00">Tomorrow 09:00</button>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="repeat_interval"><strong><?=$e($t('Repeat'))?></strong></label>
                                        <select id="repeat_interval" name="repeat_interval" class="form-control">
                                            <?php foreach($validRepeats as $rk=>$rv):?>
                                            <option value="<?=$e($rk)?>"><?=$e($t($rv))?></option>
                                            <?php endforeach;?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="language"><strong><?=$e($t('Language'))?></strong></label>
                                        <select id="language" name="language" class="form-control">
                                            <?php foreach($validLangs as $lk=>$lv):?>
                                            <option value="<?=$e($lk)?>"><?=$e($t($lv))?></option>
                                            <?php endforeach;?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="form-group">
                                        <label for="ivr_script_key"><strong><?=$e($t('Approved IVR Script'))?></strong></label>
                                        <select id="ivr_script_key" name="ivr_script_key" class="form-control">
                                            <?php foreach($validScripts as $sk=>$sv):?>
                                            <option value="<?=$e($sk)?>"><?=$e($t($sv))?></option>
                                            <?php endforeach;?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="notes"><strong><?=$e($t('Notes (optional)'))?></strong></label>
                                <input type="text" id="notes" name="notes" class="form-control" maxlength="500" placeholder="e.g., Weekly ANC check-in or post-alert follow-up">
                            </div>

                            <div class="sched-form-actions">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa fa-calendar-check-o"></i> <?=$e($t('Schedule Selected Call(s)'))?>
                                </button>
                                <a href="outbound_calls" class="btn btn-default">
                                    <i class="fa fa-phone"></i> <?=$e($t('Place Immediate Vonage Call'))?>
                                </a>
                            </div>
                        </div>
                    </div>
                </form>
                <?php endif;?>
            </div>
        </section>
    </div>
</div>

<!-- ── Pending Schedules ─────────────────────────────────────────────────── -->
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-clock-o"></i> <?=$e($t('Pending Scheduled Calls'))?> <span class="badge" id="pending-badge"><?=count($schedules)?></span></h2>
            </header>
            <div class="panel-body" id="pending-wrap">
                <?php if(empty($schedules)):?>
                <p class="text-muted" id="no-pending-msg">No pending scheduled calls. Use the form above to schedule calls for numbers in the system.</p>
                <?php else:?>
                <div class="sched-table-wrap">
                <table class="table table-bordered table-striped table-hover sched-table">
                    <thead><tr><th>Woman &amp; Phone</th><th>Script &amp; Lang</th><th>Scheduled At</th><th>Repeat</th><th>Notes</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody id="pending-tbody">
                    <?php foreach($schedules as $s):?>
                    <tr id="row-<?=(int)$s['schedule_id']?>">
                        <td data-label="Woman &amp; Phone">
                            <div>
                                <a href="mother_profile?id=<?=(int)$s['mother_id']?>"><strong><?=$e($s['f_name'].' '.$s['l_name'])?></strong></a>
                                <span class="sched-sub"><code><?=$e($s['phone'])?></code></span>
                            </div>
                        </td>
                        <td data-label="Script &amp; Lang">
                            <div>
                                <?=$e($validScripts[$s['ivr_script_key']]??$s['ivr_script_key'])?>
                                <span class="label label-info" style="margin-left:4px;"><?=$e(strtoupper($s['language']))?></span>
                            </div>
                        </td>
                        <td data-label="Scheduled At"><?=$e($s['scheduled_at'])?></td>
                        <td data-label="Repeat"><?=$e($validRepeats[$s['repeat_interval']??'none']??($s['repeat_interval']?:'One-time'))?></td>
                        <td data-label="Notes"><small class="text-muted"><?=$e($s['notes']?:'—')?></small></td>
                        <td data-label="Status" class="status-cell"><span class="label label-warning">pending</span></td>
                        <td data-label="Actions" class="action-cell">
                            <div class="sched-actions">
                                <button type="button" class="btn btn-xs btn-success btn-run-now"
                                    data-sid="<?=(int)$s['schedule_id']?>"
                                    data-name="<?=$e($s['f_name'].' '.$s['l_name'])?>"
                                    data-script="<?=$e($s['ivr_script_key'])?>"
                                    data-lang="<?=$e(strtoupper($s['language']))?>">
                                    <i class="fa fa-play"></i> Run Now
                                </button>
                                <button type="button" class="btn btn-xs btn-primary btn-vonage-now"
                                    data-sid="<?=(int)$s['schedule_id']?>"
                                    data-mother="<?=(int)$s['mother_id']?>"
                                    data-language="<?=$e($s['language'])?>"
                                    data-script="<?=$e($s['ivr_script_key'])?>">
                                    <i class="fa fa-phone"></i> Real Call
                                </button>
                                <form method="post" action="auto_call_schedule" onsubmit="return confirm('Cancel this scheduled call?');">
                                    <input type="hidden" name="_csrf" value="<?=$e($_SESSION['csrf_token']??'')?>">
                                    <input type="hidden" name="action" value="cancel_schedule">
                                    <input type="hidden" name="schedule_id" value="<?=(int)$s['schedule_id']?>">
                                    <button type="submit" class="btn btn-xs btn-danger"><i class="fa fa-times"></i> Cancel</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach;?>
                    </tbody>
                </table>
                </div>
                <?php endif;?>
            </div>
        </section>
    </div>
</div>

<!-- ── Recent Call History ───────────────────────────────────────────────── -->
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-history"></i> <?=$e($t('Recent Outbound Call Log'))?></h2>
            </header>
            <div class="panel-body">
                <div class="sched-table-wrap">
                <table class="table table-bordered table-striped sched-table">
                    <thead><tr><th>#</th><th>Woman &amp; Phone</th><th>Script &amp; Lang</th><th>Status</th><th>Duration</th><th>Started At</th></tr></thead>
                    <tbody id="history-tbody">
                    <?php if(empty($history)):?>
                        <tr id="no-history-row" class="empty-row"><td colspan="6" class="text-muted text-center">No outbound calls recorded yet.</td></tr>
                    <?php else: foreach($history as $idx=>$h):
                        $st=(string)$h['status'];
                        $cls=$st==='completed'?'success':(in_array($st,['no_answer','busy','ringing','initiating','pending'],true)?'warning':'danger');
                    ?>
                        <tr>
                            <td data-label="#">#<?=(int)$h['call_id']?></td>
                            <td data-label="Woman &amp; Phone">
                                <div>
                                    <a href="mother_profile?id=<?=(int)$h['mother_id']?>"><strong><?=$e($h['f_name'].' '.$h['l_name'])?></strong></a>
                                    <span class="sched-sub"><code><?=$e($h['phone'])?></code></span>
                                </div>
                            </td>
                            <td data-label="Script &amp; Lang">
                                <div>
                                    <?=$e($validScripts[$h['ivr_script_key']]??$h['ivr_script_key'])?>
                                    <span class="label label-info" style="margin-left:4px;"><?=$e(strtoupper($h['language']))?></span>
                                </div>
                            </td>
                            <td data-label="Status"><span class="label label-<?=$cls?>"><?=$e($st)?></span></td>
                            <td data-label="Duration"><?=$h['duration_seconds']!==null?$e($h['duration_seconds']).'s':'—'?></td>
                            <td data-label="Started At"><?=$e($h['started_at']?:'—')?></td>
                        </tr>
                    <?php endforeach; endif;?>
                    </tbody>
                </table>
                </div>
            </div>
        </section>
    </div>
</div>

<?php endif;?>
</section></div>

<script>
(function(){
    var CSRF = <?=json_encode($_SESSION['csrf_token']??'')?>;
    var bar = document.getElementById('auto-fire-bar');
    var barMsg = document.getElementById('auto-fire-msg');
    var firedSids = {};
    var historyCount = <?=count($history)?>;

    function escH(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}
    function pad2(n){return n<10?'0'+n:''+n;}
    function toLocalInputValue(d){
        return d.getFullYear()+'-'+pad2(d.getMonth()+1)+'-'+pad2(d.getDate())+'T'+pad2(d.getHours())+':'+pad2(d.getMinutes());
    }

    // Search & multi-select helpers
    var filterInput=document.getElementById('mother-filter');
    var countEl=document.getElementById('selected-count');
    function updateSelectedCount(){
        if(!countEl) return;
        countEl.textContent=document.querySelectorAll('.mother-cb:checked').length;
    }
    if(filterInput){
        filterInput.addEventListener('input',function(){
            var q=this.value.trim().toLowerCase();
            document.querySelectorAll('.mother-item').forEach(function(item){
                item.style.display=(!q || (item.getAttribute('data-search')||'').indexOf(q)!==-1)?'':'none';
            });
        });
    }
    document.getElementById('btn-select-all')?.addEventListener('click',function(){
        document.querySelectorAll('.mother-item').forEach(function(item){
            if(item.style.display==='none') return;
            var cb=item.querySelector('.mother-cb');
            if(cb && !cb.disabled) cb.checked=true;
        });
        updateSelectedCount();
    });
    document.getElementById('btn-clear-all')?.addEventListener('click',function(){
        document.querySelectorAll('.mother-cb').forEach(function(cb){cb.checked=false;});
        updateSelectedCount();
    });
    document.querySelectorAll('.mother-cb').forEach(function(cb){
        cb.addEventListener('change',updateSelectedCount);
    });
    updateSelectedCount();

    // Quick time presets
    document.querySelectorAll('.time-preset').forEach(function(btn){
        btn.addEventListener('click',function(){
            var input=document.getElementById('scheduled_at');
            if(!input) return;
            var d=new Date();
            if(this.dataset.mins){
                d=new Date(d.getTime()+parseInt(this.dataset.mins,10)*60000);
            }else if(this.dataset.tomorrow){
                d.setDate(d.getDate()+1);
                var parts=this.dataset.tomorrow.split(':');
                d.setHours(parseInt(parts[0],10),parseInt(parts[1],10),0,0);
            }
            input.value=toLocalInputValue(d);
        });
    });

    function bumpStat(id,n){
        var el=document.getElementById(id);
        if(el) el.textContent=(parseInt(el.textContent,10)||0)+(n||1);
    }
    function decStat(id){
        var el=document.getElementById(id);
        if(el) el.textContent=Math.max(0,(parseInt(el.textContent,10)||0)-1);
    }

    function fireDemoCall(sid, name, script, lang, cb){
        var fd=new FormData();
        fd.append('_csrf',CSRF);
        fd.append('schedule_id',sid);
        fetch('auto_call_schedule.php?ajax=fire_demo',{method:'POST',body:fd})
            .then(function(r){return r.json();})
            .then(function(d){
                if(d.ok){
                    var row=document.getElementById('row-'+sid);
                    if(row){
                        var cell=row.querySelector('.status-cell');
                        var cls=d.status==='completed'?'success':(d.status==='no_answer'||d.status==='busy'?'warning':'danger');
                        if(cell) cell.innerHTML='<span class="label label-'+cls+'">'+escH(d.status)+'</span>';
                        var act=row.querySelector('.action-cell');
                        if(act) act.innerHTML=d.next_scheduled_at?('<small class="text-info">Next: '+escH(d.next_scheduled_at)+'</small>'):'<span class="text-muted">Done</span>';
                        setTimeout(function(){if(row)row.style.opacity='0.45';},1200);
                    }
                    var tbody=document.getElementById('history-tbody');
                    if(tbody){
                        var noRow=document.getElementById('no-history-row');
                        if(noRow) noRow.remove();
                        var now=new Date().toISOString().replace('T',' ').substring(0,19);
                        var cls2=d.status==='completed'?'success':(d.status==='no_answer'||d.status==='busy'?'warning':'danger');
                        historyCount++;
                        tbody.insertAdjacentHTML('afterbegin',
                            '<tr>'
                            +'<td data-label="#">#'+historyCount+'</td>'
                            +'<td data-label="Woman &amp; Phone"><div><strong>'+escH(d.name||name)+'</strong><span class="sched-sub"><code>'+escH(d.phone||'—')+'</code></span></div></td>'
                            +'<td data-label="Script &amp; Lang"><div>'+escH(d.script||script||'—')+' <span class="label label-info">'+escH(d.lang||lang||'—')+'</span></div></td>'
                            +'<td data-label="Status"><span class="label label-'+cls2+'">'+escH(d.status)+'</span></td>'
                            +'<td data-label="Duration">'+(d.duration?d.duration+'s':'—')+'</td>'
                            +'<td data-label="Started At">'+now+'</td>'
                            +'</tr>');
                    }
                    bumpStat('stat-total');
                    if(d.status==='completed') bumpStat('stat-completed');
                    else bumpStat('stat-unsuccessful');
                    decStat('stat-pending');
                    var badge=document.getElementById('pending-badge');
                    if(badge) badge.textContent=Math.max(0,(parseInt(badge.textContent,10)||0)-1);
                }
                if(cb) cb(d.ok, d);
            }).catch(function(){if(cb)cb(false,{});});
    }

    // Manual "Run Now" button
    document.addEventListener('click',function(ev){
        var btn=ev.target.closest('.btn-run-now');
        if(!btn) return;
        var sid=btn.dataset.sid;
        if(firedSids[sid]) return;
        firedSids[sid]=true;
        btn.disabled=true;
        btn.innerHTML='<i class="fa fa-spin fa-refresh"></i> Calling…';
        fireDemoCall(sid, btn.dataset.name, btn.dataset.script, btn.dataset.lang, function(ok, d){
            if(!ok){
                firedSids[sid]=false;
                btn.disabled=false;
                btn.innerHTML='<i class="fa fa-play"></i> Run Now';
                alert((d && d.msg) || 'Could not execute scheduled call.');
            }
        });
    });

    // Manual "Real Call" button (triggers Vonage PSTN via vonage_call_api.php)
    document.addEventListener('click',async function(ev){
        var btn=ev.target.closest('.btn-vonage-now');
        if(!btn) return;
        btn.disabled=true;
        var orig=btn.innerHTML;
        btn.innerHTML='<i class="fa fa-spin fa-refresh"></i> Dialing…';
        try{
            var res=await fetch('vonage_call_api.php',{
                method:'POST',
                credentials:'same-origin',
                headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},
                body:new URLSearchParams({
                    _csrf:CSRF,
                    action:'start',
                    mother_id:btn.dataset.mother,
                    language:btn.dataset.language,
                    ivr_script_key:btn.dataset.script
                })
            });
            var body=await res.json();
            if(!res.ok || !body.ok){
                alert((body.provider_http_status?'Vonage HTTP '+body.provider_http_status+': ':'')+(body.error||'Vonage call failed.'));
                btn.disabled=false;
                btn.innerHTML=orig;
                return;
            }
            alert('Real Vonage call accepted ('+(body.vonage_uuid||'queued')+').');
            location.reload();
        }catch(err){
            alert(err.message||'Could not place Vonage call.');
            btn.disabled=false;
            btn.innerHTML=orig;
        }
    });

    function pollAndFire(){
        fetch('auto_call_schedule.php?ajax=due_now')
            .then(function(r){return r.json();})
            .then(function(rows){
                if(!rows.length){bar.style.display='none';return;}
                bar.style.display='';
                barMsg.textContent='Auto-firing '+rows.length+' due scheduled call(s)…';
                var i=0;
                function fireNext(){
                    if(i>=rows.length){
                        setTimeout(function(){bar.style.display='none';},3000);
                        return;
                    }
                    var r=rows[i++];
                    if(firedSids[r.schedule_id]){fireNext();return;}
                    firedSids[r.schedule_id]=true;
                    barMsg.textContent='Calling '+r.f_name+' '+r.l_name+' ('+r.phone+')… ('+i+'/'+rows.length+')';
                    fireDemoCall(r.schedule_id, r.f_name+' '+r.l_name, r.ivr_script_key, (r.language||'').toUpperCase(), function(){
                        setTimeout(fireNext, 600);
                    });
                }
                fireNext();
            }).catch(function(){});
    }

    // Poll every 15s for newly due schedules
    setInterval(pollAndFire, 15000);
    setTimeout(pollAndFire, 2000);
})();
</script>

<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
