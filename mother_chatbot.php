<?php
require_once __DIR__ . '/inc/mother_session.php';
require_once __DIR__ . '/inc/mcare_chat_intelligence.php';
$chatConversation = mcare_chat_open_conversation($db, $motherId, (int)$_SESSION['u_id'], $language);
$chatTurnsQuery = $db->prepare('SELECT speaker,original_text FROM tbl_mcare_chat_turns WHERE conversation_id=? ORDER BY turn_id DESC LIMIT 100');
$chatTurnsQuery->execute([$chatConversation['id']]);
$chatHistory = array_reverse($chatTurnsQuery->fetchAll(PDO::FETCH_ASSOC));

$page_title = $t('M-CARE maternal chatbot');
include 'inc/links.php';
include 'inc/header.php';
?>
<div class="inner-wrapper">
<?php include 'inc/sidebar.php'; ?>
<section role="main" class="content-body">
<?php include 'inc/inner-header.php'; ?>
<section class="panel">
    <header class="panel-heading"><h2 class="panel-title"><i class="fa fa-comments"></i> <?= $t('M-CARE maternal chatbot') ?></h2></header>
    <div class="panel-body">
        <p class="text-muted"><?= $t('Ask in English or Kinyarwanda. Health answers use approved guidance; urgent symptoms still need a health professional.') ?></p>
        <div id="mcare-bot-log" role="log" aria-live="polite" aria-relevant="additions text" style="height:360px;overflow-y:auto;border:1px solid #dce6e9;border-radius:8px;padding:14px;margin:12px 0;background:#f7fafb"></div>
        <div id="mcare-bot-status" class="text-muted" role="status" aria-live="polite" style="min-height:20px"></div>
        <form id="mcare-bot-form">
            <div class="form-group">
                <label for="mcare-bot-input"><?= $t('Your message') ?></label>
                <textarea id="mcare-bot-input" class="form-control" rows="3" maxlength="2000" required placeholder="<?= $e($language === 'rw' ? 'Andika ikibazo cyawe hano…' : 'Type your question here…') ?>"></textarea>
            </div>
            <button id="mcare-bot-send" type="submit" class="btn btn-primary"><i class="fa fa-paper-plane"></i> <?= $t('Send message') ?></button>
            <button id="mcare-bot-clear" type="button" class="btn btn-default"><?= $t('Clear conversation') ?></button>
            <a class="btn btn-info" href="mother_messages"><?= $t('Chat with your care team') ?></a>
        </form>
    </div>
</section>



</section>
</section>
</div>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
<script>
(function(){
    const log=document.getElementById('mcare-bot-log');
    const form=document.getElementById('mcare-bot-form');
    const input=document.getElementById('mcare-bot-input');
    const send=document.getElementById('mcare-bot-send');
    const status=document.getElementById('mcare-bot-status');
    const clear=document.getElementById('mcare-bot-clear');
    const csrf=<?=json_encode($_SESSION['csrf_token']??'')?>;
    const language=<?=json_encode($language)?>;
    const history=<?=json_encode(array_map(static fn($turn)=>['speaker'=>$turn['speaker'],'text'=>$turn['original_text']],$chatHistory),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?>;
    const labels={
        you:language==='rw'?'Wowe':'You',
        bot:'M-CARE',
        now:language==='rw'?'Ubu':'Now',
        waiting:language==='rw'?'M-CARE irimo gutegura igisubizo…':'M-CARE is preparing a response…',
        failure:language==='rw'?'Ubutumwa ntibwoherejwe. Ongera ugerageze cyangwa wandikire itsinda ry’ubuzima.':'Your message could not be sent. Try again or contact your care team.',
        sources:language==='rw'?'Inkomoko:':'Sources:',
        handoff:language==='rw'?'Vugana n’itsinda ry’ubuzima':'Chat with your care team',
        empty:language==='rw'?'Andika ikibazo utangire ikiganiro.':'Enter a question to start a conversation.'
    };
    function bubble(name,message,side,sources,handoff){
        const row=document.createElement('div');
        row.style.marginBottom='12px';
        row.style.textAlign=side==='right'?'right':'left';
        const item=document.createElement('div');
        item.style.display='inline-block';
        item.style.textAlign='left';
        item.style.maxWidth='88%';
        item.style.padding='10px 13px';
        item.style.border='1px solid #dce6e9';
        item.style.borderRadius='12px';
        item.style.background=side==='right'?'#e6f3f5':'#fff';
        item.style.whiteSpace='pre-wrap';
        item.style.overflowWrap='anywhere';
        const heading=document.createElement('strong');
        heading.textContent=name;
        const body=document.createElement('div');
        body.textContent=message;
        const stamp=document.createElement('small');
        stamp.className='text-muted';
        stamp.textContent=labels.now;
        item.append(heading,body,stamp);
        if(sources&&sources.length){
            const sourceLine=document.createElement('small');
            sourceLine.className='text-muted';
            sourceLine.textContent='\n'+labels.sources+' '+sources.join(', ');
            item.append(sourceLine);
        }
        if(handoff){
            const link=document.createElement('a');
            link.href='mother_messages';
            link.className='btn btn-info btn-sm';
            link.style.marginTop='9px';
            link.textContent=labels.handoff;
            item.append(document.createElement('br'),link);
        }
        row.append(item);
        log.append(row);
        log.scrollTop=log.scrollHeight;
    }
    if(history.length){
        history.forEach(turn=>bubble(turn.speaker==='mother'?labels.you:labels.bot,turn.text,turn.speaker==='mother'?'right':'left'));
    }else{
        const empty=document.createElement('p');
        empty.className='text-muted';
        empty.textContent=labels.empty;
        log.append(empty);
    }
    clear.addEventListener('click',async()=>{
        const payload=new URLSearchParams({_csrf:csrf,reset_conversation:'1'});
        clear.disabled=true;
        status.textContent='';
        try{
            const response=await fetch('mother_assistant',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:payload.toString()});
            const data=await response.json();
            if(!response.ok||data.reset!==true)throw new Error(data.error||labels.failure);
            log.replaceChildren();
            const empty=document.createElement('p');
            empty.className='text-muted';
            empty.textContent=labels.empty;
            log.append(empty);
            input.focus();
        }catch(error){
            status.textContent=error.message||labels.failure;
        }finally{
            clear.disabled=false;
        }
    });
    form.addEventListener('submit',async event=>{
        event.preventDefault();
        const question=input.value.trim();
        if(!question||send.disabled)return;
        bubble(labels.you,question,'right');
        input.value='';
        send.disabled=true;
        status.textContent=labels.waiting;
        let handoff=false;
        try{
            const payload=new URLSearchParams({_csrf:csrf,question:question});
            const response=await fetch('mother_assistant',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body:payload.toString()});
            const data=await response.json();
            handoff=data.handoff===true;
            if(!response.ok)throw new Error(data.error||labels.failure);
            bubble(labels.bot,data.reply||labels.failure,'left',data.sources||[],handoff);
            status.textContent='';
        }catch(error){
            bubble(labels.bot,error.message||labels.failure,'left',[],handoff);
            status.textContent='';
        }finally{
            send.disabled=false;
            input.focus();
        }
    });
    input.addEventListener('keydown',event=>{
        if(event.key==='Enter'&&!event.shiftKey){
            event.preventDefault();
            form.requestSubmit();
        }
    });
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function(){
  var lang=<?=json_encode($language)?>;
  var lbl={
    weight:   lang==='rw'?'Ibiro (kg)':'Weight (kg)',
    sys:      lang==='rw'?'Umuvuduko w\'amaraso (hejuru)':'BP Systolic',
    dia:      lang==='rw'?'Umuvuduko w\'amaraso (hasi)':'BP Diastolic',
    reports:  lang==='rw'?'Raporo z\'ibimenyetso':'Symptom reports',
    meals:    lang==='rw'?'Imirire ku munsi':'Meals/day',
    ate:      lang==='rw'?'Yariye':'Ate',
    fruitveg: lang==='rw'?'Imbuto/imboga':'Fruit & veg',
    ancTitle: lang==='rw'?'📊 Imiterere y\'isuzuma inda (ANC)':'📊 ANC vitals trend',
    symTitle: lang==='rw'?'📈 Raporo z\'ibimenyetso — amezi 6':'📈 Symptom reports — last 6 months',
    nutTitle: lang==='rw'?'🥗 Imirire yawe':'🥗 Your nutrition check-ins',
    noAnc:    lang==='rw'?'Nta makuru y\'isuzuma inda yabonetse.':'No ANC visits recorded yet.',
    oneAnc:   lang==='rw'?'Isuzuma rimwe gusa; bisaba byinshi kugaragaza imiterere.':'Only one ANC visit recorded; need more for a trend.',
    noNut:    lang==='rw'?'Nta makuru y\'imirire yabonetse.':'No nutrition check-ins recorded yet.',
    kg:'kg', mmhg:'mmHg'
  };
  var C={w:'#27ae60',s:'#e74c3c',d:'#f39c12',bar:'#3498db',nut:'#8e44ad'};
  function grad(ctx,top,bot){var g=ctx.createLinearGradient(0,0,0,180);g.addColorStop(0,top);g.addColorStop(1,bot);return g;}

  function chartBubble(title, buildFn) {
    var log=document.getElementById('mcare-bot-log');
    var row=document.createElement('div');
    row.style.cssText='margin-bottom:14px;text-align:left';
    var card=document.createElement('div');
    card.style.cssText='display:inline-block;width:96%;max-width:560px;background:#fff;border:1px solid #dce6e9;border-radius:12px;padding:12px 14px;box-shadow:0 1px 4px rgba(0,0,0,.07)';
    var heading=document.createElement('div');
    heading.style.cssText='font-weight:600;margin-bottom:8px;font-size:13px;color:#444';
    heading.textContent=title;
    card.appendChild(heading);
    buildFn(card);
    row.appendChild(card);
    log.appendChild(row);
    log.scrollTop=log.scrollHeight;
  }

  fetch('mother_chart_data',{headers:{'Accept':'application/json'}})
    .then(function(r){return r.json();})
    .then(function(d){

      // ANC vitals chart bubble
      chartBubble(lbl.ancTitle, function(card){
        if(!d.anc||d.anc.length<2){
          var p=document.createElement('p');p.className='text-muted';p.style.margin='0';
          p.textContent=d.anc&&d.anc.length===1?lbl.oneAnc:lbl.noAnc;
          card.appendChild(p);return;
        }
        var cv=document.createElement('canvas');cv.height=110;card.appendChild(cv);
        var ctx=cv.getContext('2d');
        new Chart(ctx,{
          type:'line',
          data:{
            labels:d.anc.map(function(r){return r.visit_date;}),
            datasets:[
              {label:lbl.weight,data:d.anc.map(function(r){return r.weight!==null?parseFloat(r.weight):null;}),borderColor:C.w,backgroundColor:grad(ctx,'rgba(39,174,96,.15)','rgba(39,174,96,.01)'),fill:true,yAxisID:'yW',tension:.4,spanGaps:true,pointRadius:4,pointHoverRadius:6,pointBackgroundColor:C.w,borderWidth:2},
              {label:lbl.sys,data:d.anc.map(function(r){return r.bp_systolic!==null?parseInt(r.bp_systolic):null;}),borderColor:C.s,backgroundColor:'transparent',fill:false,yAxisID:'yBP',tension:.4,spanGaps:true,borderDash:[5,3],pointRadius:3,pointHoverRadius:5,pointBackgroundColor:C.s,borderWidth:1.5},
              {label:lbl.dia,data:d.anc.map(function(r){return r.bp_diastolic!==null?parseInt(r.bp_diastolic):null;}),borderColor:C.d,backgroundColor:'transparent',fill:false,yAxisID:'yBP',tension:.4,spanGaps:true,borderDash:[3,3],pointRadius:3,pointHoverRadius:5,pointBackgroundColor:C.d,borderWidth:1.5}
            ]
          },
          options:{responsive:true,animation:{duration:500},interaction:{mode:'index',intersect:false},
            plugins:{legend:{position:'bottom',labels:{usePointStyle:true,padding:10,font:{size:11}}},tooltip:{backgroundColor:'rgba(30,30,40,.88)',padding:8,cornerRadius:7,callbacks:{label:function(c){return ' '+c.dataset.label+': '+(c.parsed.y!==null?c.parsed.y:'—');}}}},
            scales:{x:{grid:{color:'rgba(0,0,0,.05)'},ticks:{maxRotation:25,font:{size:10}}},yW:{type:'linear',position:'left',title:{display:true,text:lbl.kg,font:{size:10}},grid:{color:'rgba(0,0,0,.05)'},ticks:{font:{size:10}}},yBP:{type:'linear',position:'right',title:{display:true,text:lbl.mmhg,font:{size:10}},grid:{drawOnChartArea:false},ticks:{font:{size:10}}}}}
        });
      });

      // Symptom reports chart bubble
      chartBubble(lbl.symTitle, function(card){
        var cv=document.createElement('canvas');cv.height=100;card.appendChild(cv);
        var ctx=cv.getContext('2d');
        new Chart(ctx,{
          type:'bar',
          data:{labels:d.sym.labels,datasets:[{label:lbl.reports,data:d.sym.counts,backgroundColor:grad(ctx,'rgba(52,152,219,.8)','rgba(52,152,219,.35)'),hoverBackgroundColor:C.bar,borderColor:'#2980b9',borderWidth:1,borderRadius:4,borderSkipped:false}]},
          options:{responsive:true,animation:{duration:400},plugins:{legend:{display:false},tooltip:{backgroundColor:'rgba(30,30,40,.88)',padding:8,cornerRadius:7,callbacks:{label:function(c){return ' '+c.parsed.y+' '+lbl.reports.toLowerCase();}}}},
            scales:{x:{grid:{display:false},ticks:{font:{size:10}}},y:{beginAtZero:true,ticks:{stepSize:1,font:{size:10}},grid:{color:'rgba(0,0,0,.05)'}}}}
        });
      });

      // Nutrition chart bubble
      chartBubble(lbl.nutTitle, function(card){
        if(!d.nut||d.nut.length<2){
          var p=document.createElement('p');p.className='text-muted';p.style.margin='0';
          p.textContent=lbl.noNut;card.appendChild(p);return;
        }
        var cv=document.createElement('canvas');cv.height=90;card.appendChild(cv);
        var ctx=cv.getContext('2d');
        new Chart(ctx,{
          type:'line',
          data:{
            labels:d.nut.map(function(r){return r.checkin_date;}),
            datasets:[
              {label:lbl.meals,data:d.nut.map(function(r){return r.meals_per_day!==null?parseInt(r.meals_per_day):null;}),borderColor:C.nut,backgroundColor:grad(ctx,'rgba(142,68,173,.15)','rgba(142,68,173,.01)'),fill:true,tension:.4,spanGaps:true,pointRadius:3,pointHoverRadius:5,pointBackgroundColor:C.nut,borderWidth:2},
              {label:lbl.ate,data:d.nut.map(function(r){return parseInt(r.has_eaten);}),borderColor:'#16a085',backgroundColor:'transparent',fill:false,tension:.4,pointRadius:3,pointHoverRadius:5,pointBackgroundColor:'#16a085',borderWidth:1.5,borderDash:[4,3]},
              {label:lbl.fruitveg,data:d.nut.map(function(r){return parseInt(r.fruit_vegetable);}),borderColor:'#e67e22',backgroundColor:'transparent',fill:false,tension:.4,pointRadius:3,pointHoverRadius:5,pointBackgroundColor:'#e67e22',borderWidth:1.5,borderDash:[2,4]}
            ]
          },
          options:{responsive:true,animation:{duration:400},interaction:{mode:'index',intersect:false},
            plugins:{legend:{position:'bottom',labels:{usePointStyle:true,padding:10,font:{size:11}}},tooltip:{backgroundColor:'rgba(30,30,40,.88)',padding:8,cornerRadius:7}},
            scales:{x:{grid:{color:'rgba(0,0,0,.05)'},ticks:{maxRotation:25,font:{size:10}}},y:{beginAtZero:true,ticks:{stepSize:1,font:{size:10}},grid:{color:'rgba(0,0,0,.05)'}}}}
        });
      });

    })
    .catch(function(){});
})();
</script>
