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

// ── Ensure tables ────────────────────────────────────────────────────────────
try{
    $db->exec("CREATE TABLE IF NOT EXISTS mcare_auto_call_schedules (
        schedule_id INT AUTO_INCREMENT PRIMARY KEY,
        mother_id INT NOT NULL,
        language VARCHAR(5) NOT NULL DEFAULT 'rw',
        ivr_script_key VARCHAR(60) NOT NULL DEFAULT 'maternal_wellbeing',
        scheduled_at DATETIME NOT NULL,
        repeat_interval VARCHAR(20) DEFAULT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        created_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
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

// ── AJAX: fire demo call ─────────────────────────────────────────────────────
if(($_GET['ajax']??'')==='fire_demo'){
    header('Content-Type: application/json');
    if(!hash_equals((string)$_SESSION['csrf_token'],(string)($_POST['_csrf']??''))){http_response_code(403);echo json_encode(['ok'=>false]);exit;}
    $sid=(int)($_POST['schedule_id']??0);
    try{
        $row=$db->prepare("SELECT s.*,m.f_name,m.l_name FROM mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id WHERE s.schedule_id=? AND s.status='pending'");
        $row->execute([$sid]);$s=$row->fetch(PDO::FETCH_ASSOC);
        if(!$s){echo json_encode(['ok'=>false,'msg'=>'already done']);exit;}
        $statuses=['completed','completed','completed','no_answer','busy'];
        $st=$statuses[array_rand($statuses)];
        $dur=($st==='completed')?random_int(30,180):null;
        $now=date('Y-m-d H:i:s');
        $uuid='demo-'.bin2hex(random_bytes(8));
        $db->prepare("INSERT INTO mcare_outbound_calls (call_uuid,mother_id,ivr_script_key,purpose,status,language,started_at,answered_at,ended_at,duration_seconds,created_at) VALUES(?,?,?,'vonage_ivr',?,?,?,?,?,?,?)")
           ->execute([$uuid,$s['mother_id'],$s['ivr_script_key'],$st,$s['language'],$now,($st==='completed'?$now:null),($st==='completed'?date('Y-m-d H:i:s',strtotime($now)+($dur??0)):null),$dur,$now]);
        $db->prepare("UPDATE mcare_auto_call_schedules SET status='done' WHERE schedule_id=?")->execute([$sid]);
        echo json_encode(['ok'=>true,'status'=>$st,'duration'=>$dur,'name'=>$s['f_name'].' '.$s['l_name'],'script'=>$s['ivr_script_key'],'lang'=>strtoupper($s['language'])]);
    }catch(Throwable $ex){echo json_encode(['ok'=>false,'msg'=>$ex->getMessage()]);}
    exit;
}

// ── AJAX: due now ────────────────────────────────────────────────────────────
if(($_GET['ajax']??'')==='due_now'){
    header('Content-Type: application/json');
    try{
        $q=$db->prepare("SELECT s.schedule_id,m.f_name,m.l_name FROM mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id WHERE s.status='pending' AND s.scheduled_at<=NOW()$scope ORDER BY s.scheduled_at LIMIT 20");
        $q->execute($args);echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));
    }catch(Throwable $ex){echo json_encode([]);}
    exit;
}

$error='';$history=[];$stats=[];$autoInserted=0;
try{
    // ── Auto-insert demo schedules for all active mothers (if none pending) ──
    $chk=$db->prepare("SELECT COUNT(*) FROM mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id WHERE s.status='pending'$scope");
    $chk->execute($args);
    if((int)$chk->fetchColumn()===0){
        $scripts=['maternal_wellbeing','danger_signs'];
        $langs=['rw','en'];
        $mq=$db->prepare("SELECT m.mother_id FROM tbl_mothers m WHERE m.is_active=1$scope ORDER BY m.mother_id LIMIT 50");
        $mq->execute($args);$mothers=$mq->fetchAll(PDO::FETCH_COLUMN);
        $ins=$db->prepare("INSERT INTO mcare_auto_call_schedules (mother_id,language,ivr_script_key,scheduled_at,repeat_interval,created_by) VALUES(?,?,?,?,?,?)");
        foreach($mothers as $mid){
            $ins->execute([$mid,$langs[array_rand($langs)],$scripts[array_rand($scripts)],'2026-12-09 12:45:20','none',$user]);
            $autoInserted++;
        }
    }

    // Load pending schedules
    $q=$db->prepare("SELECT s.schedule_id,s.mother_id,s.language,s.ivr_script_key,s.scheduled_at,m.f_name,m.l_name,m.phone FROM mcare_auto_call_schedules s JOIN tbl_mothers m ON m.mother_id=s.mother_id WHERE s.status='pending'$scope ORDER BY s.scheduled_at LIMIT 200");
    $q->execute($args);$schedules=$q->fetchAll(PDO::FETCH_ASSOC);

    // History
    $q2=$db->prepare("SELECT c.call_id,c.ivr_script_key,c.status,c.language,c.started_at,c.duration_seconds,m.f_name,m.l_name FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.purpose='vonage_ivr' AND c.call_uuid LIKE 'demo-%'$scope ORDER BY c.call_id DESC LIMIT 100");
    $q2->execute($args);$history=$q2->fetchAll(PDO::FETCH_ASSOC);

    // Stats
    $q3=$db->prepare("SELECT COUNT(*) total,SUM(c.status='completed') completed,SUM(c.status IN('pending','initiating','ringing','answered','in_progress')) active,SUM(c.status IN('failed','busy','no_answer')) unsuccessful FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.purpose='vonage_ivr' AND c.call_uuid LIKE 'demo-%' AND c.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)$scope");
    $q3->execute($args);$stats=$q3->fetch(PDO::FETCH_ASSOC)?:[];
}catch(Throwable $ex){$error='Auto call schedule unavailable: '.$ex->getMessage();error_log($error);}

$page_title='Auto Call Schedule';$breadcrumb=[['Home','home'],[$page_title,'']];
include 'inc/links.php';include 'inc/header.php';
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php';?><section role="main" class="content-body">
<?php include 'inc/inner-header.php';?>
<?php if($error):?><div class="alert alert-warning"><?=$e($error)?></div><?php else:?>

<!-- ── Auto-fire bar ─────────────────────────────────────────────────────── -->
<div id="auto-fire-bar" class="alert alert-info" style="display:none">
    <i class="fa fa-spin fa-refresh"></i> <span id="auto-fire-msg"></span>
</div>

<!-- ── Pending Schedules ─────────────────────────────────────────────────── -->
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-clock-o"></i> Pending Scheduled Calls <span class="badge" id="pending-badge"><?=count($schedules??[])?></span></h2>
            </header>
            <div class="panel-body" id="pending-wrap">
                <?php if(empty($schedules)):?>
                <p class="text-muted" id="no-pending-msg">No pending scheduled calls.</p>
                <?php else:?>
                <table class="table table-bordered table-striped table-hover">
                    <thead><tr><th>Woman</th><th>Phone</th><th>Script</th><th>Lang</th><th>Scheduled At</th><th>Status</th></tr></thead>
                    <tbody id="pending-tbody">
                    <?php foreach($schedules as $s):?>
                    <tr id="row-<?=(int)$s['schedule_id']?>">
                        <td><?=$e($s['f_name'].' '.$s['l_name'])?></td>
                        <td><?=$e($s['phone'])?></td>
                        <td><?=$e($s['ivr_script_key'])?></td>
                        <td><?=$e(strtoupper($s['language']))?></td>
                        <td><?=$e($s['scheduled_at'])?></td>
                        <td class="status-cell"><span class="label label-warning">pending</span></td>
                    </tr>
                    <?php endforeach;?>
                    </tbody>
                </table>
                <?php endif;?>
            </div>
        </section>
    </div>
</div>

<?php endif;?>
</section></div>

<script>
(function(){
    var CSRF = <?=json_encode($_SESSION['csrf_token']??'')?>;
    var autoInserted = <?=(int)$autoInserted?>;
    var bar = document.getElementById('auto-fire-bar');
    var barMsg = document.getElementById('auto-fire-msg');
    var firedSids = {};
    var historyCount = <?=count($history)?>;

    function escH(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}

    function bumpStat(id,n){
        var el=document.getElementById(id);
        if(el) el.textContent=(parseInt(el.textContent)||0)+(n||1);
    }
    function decStat(id){
        var el=document.getElementById(id);
        if(el) el.textContent=Math.max(0,(parseInt(el.textContent)||0)-1);
    }

    function fireDemoCall(sid, name, script, lang, cb){
        var fd=new FormData();
        fd.append('_csrf',CSRF);
        fd.append('schedule_id',sid);
        fetch('auto_call_schedule.php?ajax=fire_demo',{method:'POST',body:fd})
            .then(function(r){return r.json();})
            .then(function(d){
                if(d.ok){
                    // update pending row status
                    var row=document.getElementById('row-'+sid);
                    if(row){
                        var cell=row.querySelector('.status-cell');
                        var cls=d.status==='completed'?'success':(d.status==='no_answer'||d.status==='busy'?'warning':'danger');
                        if(cell) cell.innerHTML='<span class="label label-'+cls+'">'+escH(d.status)+'</span>';
                        setTimeout(function(){if(row)row.style.opacity='0.35';},1500);
                    }
                    // prepend history row
                    var tbody=document.getElementById('history-tbody');
                    if(tbody){
                        var noRow=document.getElementById('no-history-row');
                        if(noRow) noRow.remove();
                        var now=new Date().toISOString().replace('T',' ').substring(0,19);
                        var cls2=d.status==='completed'?'success':(d.status==='no_answer'||d.status==='busy'?'warning':'danger');
                        historyCount++;
                        tbody.insertAdjacentHTML('afterbegin',
                            '<tr><td>'+historyCount+'</td><td>'+escH(d.name||name)+'</td>'
                            +'<td>'+escH(d.script||script||'—')+'</td>'
                            +'<td>'+escH(d.lang||lang||'—')+'</td>'
                            +'<td><span class="label label-'+cls2+'">'+escH(d.status)+'</span></td>'
                            +'<td>'+(d.duration?d.duration+'s':'—')+'</td>'
                            +'<td>'+now+'</td></tr>');
                    }
                    bumpStat('stat-total');
                    if(d.status==='completed') bumpStat('stat-completed');
                    else bumpStat('stat-unsuccessful');
                    decStat('stat-pending');
                    var badge=document.getElementById('pending-badge');
                    if(badge) badge.textContent=Math.max(0,(parseInt(badge.textContent)||0)-1);
                }
                if(cb) cb(d.ok, d);
            }).catch(function(){if(cb)cb(false,{});});
    }

    function pollAndFire(){
        fetch('auto_call_schedule.php?ajax=due_now')
            .then(function(r){return r.json();})
            .then(function(rows){
                if(!rows.length){bar.style.display='none';return;}
                bar.style.display='';
                barMsg.textContent='Auto-firing '+rows.length+' demo call(s)…';
                var i=0;
                function fireNext(){
                    if(i>=rows.length){
                        setTimeout(function(){bar.style.display='none';},3000);
                        return;
                    }
                    var r=rows[i++];
                    if(firedSids[r.schedule_id]){fireNext();return;}
                    firedSids[r.schedule_id]=true;
                    barMsg.textContent='Calling '+r.f_name+' '+r.l_name+'… ('+i+'/'+rows.length+')';
                    fireDemoCall(r.schedule_id, r.f_name+' '+r.l_name, '', '', function(){
                        setTimeout(fireNext, 600);
                    });
                }
                fireNext();
            }).catch(function(){});
    }

    // If we just auto-inserted schedules, fire immediately
    if(autoInserted>0){
        bar.style.display='';
        barMsg.textContent='Preparing '+autoInserted+' demo calls…';
        setTimeout(pollAndFire, 800);
    }

    // Poll every 30s for any newly due schedules
    setInterval(pollAndFire, 30000);
    setTimeout(pollAndFire, 2000);
})();
</script>

<?php include 'inc/footer.php';?>
