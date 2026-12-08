<?php
require_once __DIR__ . '/inc/mother_session.php';

// Counts
$q=$db->prepare("SELECT COUNT(*) FROM tbl_symptom_reports WHERE mother_id=? AND status IN ('pending','reviewed')");$q->execute([$motherId]);$openReports=(int)$q->fetchColumn();
$q=$db->prepare("SELECT COUNT(*) FROM tbl_referrals WHERE mother_id=? AND status IN ('pending','in_transit','arrived')");$q->execute([$motherId]);$openReferrals=(int)$q->fetchColumn();
$q=$db->prepare('SELECT COUNT(*) FROM tbl_notifications WHERE user_id=? AND is_read=0');$q->execute([(int)$_SESSION['u_id']]);$unreadUpdates=(int)$q->fetchColumn();

// Upcoming reminders
$q=$db->prepare('SELECT reminder_type,reminder_message,reminder_date FROM tbl_reminders WHERE mother_id=? AND reminder_date>=CURRENT_TIMESTAMP ORDER BY reminder_date LIMIT 3');$q->execute([$motherId]);$reminders=$q->fetchAll(PDO::FETCH_ASSOC);

// Active pregnancy
$q=$db->prepare("SELECT pregnancy_id,lmp,edd,ultrasound_edd,pregnancy_status FROM tbl_pregnancies WHERE mother_id=? AND pregnancy_status='active' ORDER BY pregnancy_id DESC LIMIT 1");$q->execute([$motherId]);$pregnancy=$q->fetch(PDO::FETCH_ASSOC);
$gaWeeks=null;$trimester='';$edd=null;
if($pregnancy){
    $edd=$pregnancy['ultrasound_edd']??$pregnancy['edd']??null;
    if($pregnancy['lmp']){
        $days=(int)round((time()-strtotime($pregnancy['lmp']))/86400);
        $gaWeeks=max(0,(int)floor($days/7));
        $trimester=$gaWeeks<=12?$t('First trimester'):($gaWeeks<=27?$t('Second trimester'):$t('Third trimester'));
    }
}

// ANC visits for charts (last 8)
$ancData=[];
if($pregnancy){
    $q=$db->prepare('SELECT visit_date,weight,bp_systolic,bp_diastolic,gestational_age_weeks FROM tbl_anc_visits WHERE mother_id=? ORDER BY visit_date ASC LIMIT 8');
    $q->execute([$motherId]);$ancData=$q->fetchAll(PDO::FETCH_ASSOC);
}

// Symptom reports last 6 months by month
$q=$db->prepare("SELECT DATE_FORMAT(report_date,'%Y-%m') AS mo, COUNT(*) AS cnt FROM tbl_symptom_reports WHERE mother_id=? AND report_date>=DATE_SUB(NOW(),INTERVAL 6 MONTH) GROUP BY mo ORDER BY mo ASC");
$q->execute([$motherId]);$symRows=$q->fetchAll(PDO::FETCH_ASSOC);
$symMap=[];foreach($symRows as $r)$symMap[$r['mo']]=(int)$r['cnt'];
$symLabels=[];$symCounts=[];
for($i=5;$i>=0;$i--){$mo=date('Y-m',strtotime("-$i months"));$symLabels[]=date('M',strtotime($mo.'-01'));$symCounts[]=$symMap[$mo]??0;}

// Nutrition check-ins last 6
$q=$db->prepare('SELECT checkin_date,has_eaten,fruit_vegetable,nausea_or_difficulty FROM tbl_nutrition_checkins WHERE mother_id=? ORDER BY checkin_date DESC LIMIT 6');
$q->execute([$motherId]);$nutRows=array_reverse($q->fetchAll(PDO::FETCH_ASSOC));

$page_title=$t('Dashboard');include 'inc/links.php';include 'inc/header.php';
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php'; ?><section role="main" class="content-body"><?php include 'inc/inner-header.php'; ?>

<!-- Quick actions -->
<div class="row mcare-mother-actions" style="margin-bottom:18px">
  <div class="col-xs-6 col-sm-4 col-md-2"><a class="btn btn-danger btn-block" href="mother_report"><i class="fa fa-heartbeat"></i><br><?=$t('Report a symptom')?></a></div>
  <div class="col-xs-6 col-sm-4 col-md-2"><a class="btn btn-primary btn-block" href="mother_messages"><i class="fa fa-comments-o"></i><br><?=$t('Live chat')?></a></div>
  <div class="col-xs-6 col-sm-4 col-md-2"><a class="btn btn-success btn-block" href="mother_nutrition"><i class="fa fa-leaf"></i><br><?=$t('Nutrition check-in')?></a></div>
  <div class="col-xs-6 col-sm-4 col-md-2"><a class="btn btn-info btn-block" href="mother_education"><i class="fa fa-book"></i><br><?=$t('Health education')?></a></div>
  <div class="col-xs-6 col-sm-4 col-md-2"><a class="btn btn-warning btn-block" href="mother_followup"><i class="fa fa-list-alt"></i><br><?=$t('My reports and referrals')?></a></div>
  <div class="col-xs-6 col-sm-4 col-md-2"><a class="btn btn-default btn-block" href="mother_updates"><i class="fa fa-bell"></i><br><?=$t('Updates')?> (<?=$unreadUpdates?>)</a></div>
</div>

<!-- Summary cards -->
<div class="row">
  <div class="col-sm-3">
    <section class="panel panel-default">
      <div class="panel-body text-center">
        <i class="fa fa-heartbeat fa-2x text-danger" style="margin-bottom:6px"></i>
        <h4 style="margin:4px 0"><?=$openReports?></h4>
        <p class="text-muted" style="margin:0"><?=$t('Open symptom reports')?></p>
        <a class="btn btn-xs btn-default" style="margin-top:8px" href="mother_followup"><?=$t('View follow-up')?></a>
      </div>
    </section>
  </div>
  <div class="col-sm-3">
    <section class="panel panel-default">
      <div class="panel-body text-center">
        <i class="fa fa-ambulance fa-2x text-warning" style="margin-bottom:6px"></i>
        <h4 style="margin:4px 0"><?=$openReferrals?></h4>
        <p class="text-muted" style="margin:0"><?=$t('Open referrals')?></p>
        <a class="btn btn-xs btn-default" style="margin-top:8px" href="mother_followup"><?=$t('View follow-up')?></a>
      </div>
    </section>
  </div>
  <div class="col-sm-3">
    <section class="panel panel-default">
      <div class="panel-body text-center">
        <i class="fa fa-bell fa-2x text-info" style="margin-bottom:6px"></i>
        <h4 style="margin:4px 0"><?=$unreadUpdates?></h4>
        <p class="text-muted" style="margin:0"><?=$t('Updates')?></p>
        <a class="btn btn-xs btn-default" style="margin-top:8px" href="mother_updates"><?=$t('View all updates')?></a>
      </div>
    </section>
  </div>
  <div class="col-sm-3">
    <section class="panel panel-default">
      <div class="panel-body text-center">
        <i class="fa fa-child fa-2x text-success" style="margin-bottom:6px"></i>
        <?php if($gaWeeks!==null): ?>
          <h4 style="margin:4px 0"><?=$gaWeeks?> <small><?=$t('weeks pregnant')?></small></h4>
          <p class="text-muted" style="margin:0"><?=$trimester?></p>
        <?php elseif($pregnancy): ?>
          <p class="text-muted" style="margin:8px 0"><?=$t('Pregnancy status')?></p>
          <span class="label label-success"><?=$t('Active')?></span>
        <?php else: ?>
          <p class="text-muted" style="margin:8px 0"><?=$t('Pregnancy status')?></p>
          <span class="label label-default"><?=$t('Not recorded')?></span>
        <?php endif; ?>
        <?php if($edd): ?>
          <p style="margin-top:6px;font-size:12px"><?=$t('Estimated due date')?>: <strong><?=$e($edd)?></strong></p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<!-- Charts row -->
<div class="row">
  <!-- ANC weight & BP chart -->
  <div class="col-md-7">
    <section class="panel">
      <header class="panel-heading"><h2 class="panel-title"><?=$t('Pregnancy progress')?> — ANC <?=$t('View')?></h2></header>
      <div class="panel-body">
        <?php if(count($ancData)>=2): ?>
          <canvas id="ancChart" height="120"></canvas>
        <?php elseif(count($ancData)===1): ?>
          <p class="text-muted"><?=$t('Not recorded')?> — <?=$t('only one ANC visit recorded; more visits needed for a trend.')?></p>
        <?php else: ?>
          <p class="text-muted"><?=$t('No ANC visits recorded yet.')?></p>
        <?php endif; ?>
      </div>
    </section>
  </div>
  <!-- Symptom reports bar chart -->
  <div class="col-md-5">
    <section class="panel">
      <header class="panel-heading"><h2 class="panel-title"><?=$t('Symptom reports')?> — <?=$t('last 6 months')?></h2></header>
      <div class="panel-body">
        <canvas id="symChart" height="120"></canvas>
      </div>
    </section>
  </div>
</div>

<!-- Reminders + Guidance row -->
<div class="row">
  <?php if($reminders): ?>
  <div class="col-sm-6">
    <section class="panel">
      <header class="panel-heading"><h2 class="panel-title"><?=$t('Upcoming')?></h2></header>
      <div class="panel-body">
        <ul class="list-unstyled" style="margin:0">
          <?php foreach($reminders as $r): ?>
          <li class="well mcare-update-item" style="margin-bottom:8px">
            <div class="mcare-update-heading"><strong><?=$e($t(ucwords(str_replace('_',' ',$r['reminder_type']))))?></strong> · <?=$e($r['reminder_date'])?></div>
            <p class="mcare-update-message" style="margin:0"><?=$e($r['reminder_message'])?></p>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>
  </div>
  <?php endif; ?>
  <div class="col-sm-<?=$reminders?'6':'12'?>">
    <section class="panel">
      <header class="panel-heading"><h2 class="panel-title"><?=$t('Personal health guidance')?></h2></header>
      <div class="panel-body">
        <p><?=$t('Read approved pregnancy nutrition and postnatal information.')?></p>
        <a class="btn btn-sm btn-info" href="mother_chatbot"><?=$t('Chat with M-CARE')?></a>
        <a class="btn btn-sm btn-default" href="mother_education" style="margin-left:6px"><?=$t('Health education')?></a>
      </div>
    </section>
  </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function(){
  var _c={weight:'#27ae60',sys:'#e74c3c',dia:'#f39c12',bar:'#3498db',barHov:'#2980b9'};
  function grad(ctx,top,bot){var g=ctx.createLinearGradient(0,0,0,ctx.canvas.offsetHeight||200);g.addColorStop(0,top);g.addColorStop(1,bot);return g;}
<?php if(count($ancData)>=2): ?>
  (function(){
    var ctx=document.getElementById('ancChart').getContext('2d');
    var ancLabels=<?=json_encode(array_map(fn($r)=>$r['visit_date'],$ancData))?>;
    var ancWeight=<?=json_encode(array_map(fn($r)=>$r['weight']!==null?(float)$r['weight']:null,$ancData))?>;
    var ancSys=<?=json_encode(array_map(fn($r)=>$r['bp_systolic']!==null?(int)$r['bp_systolic']:null,$ancData))?>;
    var ancDia=<?=json_encode(array_map(fn($r)=>$r['bp_diastolic']!==null?(int)$r['bp_diastolic']:null,$ancData))?>;
    new Chart(ctx,{
      type:'line',
      data:{
        labels:ancLabels,
        datasets:[
          {label:'Weight (kg)',data:ancWeight,borderColor:_c.weight,backgroundColor:grad(ctx,'rgba(39,174,96,.18)','rgba(39,174,96,.01)'),fill:true,yAxisID:'yW',tension:.4,spanGaps:true,pointRadius:5,pointHoverRadius:7,pointBackgroundColor:_c.weight,borderWidth:2.5},
          {label:'BP Systolic',data:ancSys,borderColor:_c.sys,backgroundColor:'transparent',fill:false,yAxisID:'yBP',tension:.4,spanGaps:true,borderDash:[6,3],pointRadius:4,pointHoverRadius:6,pointBackgroundColor:_c.sys,borderWidth:2},
          {label:'BP Diastolic',data:ancDia,borderColor:_c.dia,backgroundColor:'transparent',fill:false,yAxisID:'yBP',tension:.4,spanGaps:true,borderDash:[3,3],pointRadius:4,pointHoverRadius:6,pointBackgroundColor:_c.dia,borderWidth:2}
        ]
      },
      options:{
        responsive:true,
        animation:{duration:600,easing:'easeOutQuart'},
        interaction:{mode:'index',intersect:false},
        plugins:{
          legend:{position:'bottom',labels:{usePointStyle:true,pointStyleWidth:10,padding:16,font:{size:12}}},
          tooltip:{backgroundColor:'rgba(30,30,40,.88)',padding:10,cornerRadius:8,titleFont:{weight:'bold'},callbacks:{label:function(c){return ' '+c.dataset.label+': '+(c.parsed.y!==null?c.parsed.y:'—');}}}
        },
        scales:{
          x:{grid:{color:'rgba(0,0,0,.06)'},ticks:{maxRotation:30,font:{size:11}}},
          yW:{type:'linear',position:'left',title:{display:true,text:'kg',font:{size:11}},grid:{color:'rgba(0,0,0,.06)'},ticks:{font:{size:11}}},
          yBP:{type:'linear',position:'right',title:{display:true,text:'mmHg',font:{size:11}},grid:{drawOnChartArea:false},ticks:{font:{size:11}}}
        }
      }
    });
  })();
<?php endif; ?>

  (function(){
    var ctx=document.getElementById('symChart').getContext('2d');
    var symLabels=<?=json_encode($symLabels)?>;
    var symCounts=<?=json_encode($symCounts)?>;
    new Chart(ctx,{
      type:'bar',
      data:{
        labels:symLabels,
        datasets:[{
          label:'<?=$t('Symptom reports')?>',
          data:symCounts,
          backgroundColor:grad(ctx,'rgba(52,152,219,.85)','rgba(52,152,219,.45)'),
          hoverBackgroundColor:_c.barHov,
          borderColor:'#2980b9',
          borderWidth:1.5,
          borderRadius:5,
          borderSkipped:false
        }]
      },
      options:{
        responsive:true,
        animation:{duration:500,easing:'easeOutQuart'},
        plugins:{
          legend:{display:false},
          tooltip:{backgroundColor:'rgba(30,30,40,.88)',padding:10,cornerRadius:8,callbacks:{label:function(c){return ' '+c.parsed.y+' report'+(c.parsed.y!==1?'s':'');}}}
        },
        scales:{
          x:{grid:{display:false},ticks:{font:{size:11}}},
          y:{beginAtZero:true,ticks:{stepSize:1,font:{size:11}},grid:{color:'rgba(0,0,0,.06)'}}
        }
      }
    });
  })();
})();
</script>

</section></div><?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
