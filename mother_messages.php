<?php
require_once __DIR__ . '/inc/mother_session.php';

$recipientIds = [];
if ($mother['chw_id']) $recipientIds[] = (int)$mother['chw_id'];
if ($mother['facility_id']) {
    $q = $db->prepare('SELECT u_id FROM tbl_users WHERE facility_id=? AND log_role IN (2,4) AND is_active=1 ORDER BY log_role,u_id');
    $q->execute([(int)$mother['facility_id']]);
    $recipientIds = array_merge($recipientIds, array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)));
}
$history = $db->prepare("SELECT DISTINCT CASE WHEN x.sender_id=? THEN x.receiver_id ELSE x.sender_id END partner_id FROM tbl_messages x JOIN tbl_users p ON p.u_id=CASE WHEN x.sender_id=? THEN x.receiver_id ELSE x.sender_id END WHERE x.mother_id=? AND (x.sender_id=? OR x.receiver_id=?) AND p.is_active=1 AND (p.log_role=1 OR (p.log_role=3 AND p.u_id=?) OR (p.log_role IN (2,4) AND p.facility_id=?))");
$history->execute([(int)$_SESSION['u_id'], (int)$_SESSION['u_id'], $motherId, (int)$_SESSION['u_id'], (int)$_SESSION['u_id'], (int)($mother['chw_id'] ?? 0), (int)($mother['facility_id'] ?? 0)]);
$recipientIds = array_values(array_unique(array_merge($recipientIds, array_map('intval', $history->fetchAll(PDO::FETCH_COLUMN)))));
$recipients = [];
if ($recipientIds) {
    $marks = implode(',', array_fill(0, count($recipientIds), '?'));
    $q = $db->prepare("SELECT u_id,f_name,l_name,log_role FROM tbl_users WHERE u_id IN ($marks) AND is_active=1 ORDER BY f_name");
    $q->execute($recipientIds);
    $recipients = $q->fetchAll(PDO::FETCH_ASSOC);
}
$symptoms = $db->query('SELECT symptom_id,symptom_name,symptom_name_rw FROM tbl_symptoms WHERE is_active=1 ORDER BY symptom_name')->fetchAll(PDO::FETCH_ASSOC);
$roleLabels = [1 => 'Admin', 2 => 'Health Professional', 3 => 'CHW', 4 => 'Supervisor'];

$page_title = $t('Live chat'); include 'inc/links.php'; include 'inc/header.php';
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php'; ?><section role="main" class="content-body"><?php include 'inc/inner-header.php'; ?>

<style>
/* Typography matched to NMI: "Open Sans",Arial,sans-serif | 13px/22px | #777 */
.msg-wrap{display:flex;gap:20px;align-items:flex-start;font-family:"Open Sans",Arial,sans-serif;font-size:13px;line-height:22px;color:#777}

.msg-contacts{flex:0 0 240px;min-width:0}
.msg-contacts .panel{margin-bottom:0}
.msg-contacts .panel-heading{padding:18px;background:#f6f6f6;border-bottom:1px solid #dadada;border-radius:5px 5px 0 0}
.msg-contacts .panel-heading h2{font-size:20px;font-weight:400;color:#33353f;line-height:20px;margin:0;letter-spacing:-1px}
.msg-contact-list{padding:8px;background:#fdfdfd;border-radius:0 0 5px 5px}
.msg-contact{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:3px;cursor:pointer;border:1px solid transparent;margin-bottom:2px;transition:background .14s}
.msg-contact:hover{background:#f5f5f5}
.msg-contact.is-active{background:#eaf5f2;border-color:#c5ddd9}
.msg-avatar{display:grid;place-items:center;width:35px;height:35px;flex-shrink:0;border-radius:4px;background:#e8f3eb;border:1px solid #cde2d3;color:#053b20;font-size:11px;font-weight:800}
.msg-contact-info strong{display:block;font-size:13px;font-weight:600;color:#33353f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;line-height:1.3}
.msg-contact-info span{display:block;font-size:11px;color:#999;margin-top:1px}
.msg-no-contacts{padding:20px 14px;text-align:center;color:#999;font-size:13px;line-height:22px}
.msg-no-contacts i{display:block;font-size:26px;color:#ccc;margin-bottom:8px}

.msg-main{flex:1 1 0;min-width:0}
.msg-main .panel{margin-bottom:0;display:flex;flex-direction:column}

.msg-conv-head{display:flex;align-items:center;gap:12px;padding:14px 18px;background:#f6f6f6;border-bottom:1px solid #dadada;min-height:56px}
.msg-conv-head-avatar{display:grid;place-items:center;width:35px;height:35px;flex-shrink:0;border-radius:4px;background:#e8f3eb;border:1px solid #cde2d3;color:#053b20;font-size:12px;font-weight:800}
.msg-conv-head-info strong{display:block;font-size:14px;font-weight:600;color:#33353f;line-height:1.2}
.msg-conv-head-info span{font-size:11px;color:#999}

.msg-status{display:flex;align-items:center;gap:7px;padding:6px 18px;background:#f6f6f6;border-bottom:1px solid #e9e9e6;font-size:12px;color:#777;min-height:30px}
.msg-status-dot{width:7px;height:7px;border-radius:50%;background:#47a447;flex-shrink:0}
.msg-status-dot.is-busy{background:#ed9c28}
.msg-status-dot.is-error{background:#d2322d}

.msg-log{flex:1;overflow-y:auto;padding:18px;display:flex;flex-direction:column;gap:10px;background:#fdfdfd;min-height:320px;max-height:420px}
.msg-empty{margin:auto;text-align:center;color:#999;font-size:13px;padding:28px 16px;line-height:22px}
.msg-empty i{display:block;font-size:30px;color:#ccc;margin-bottom:8px}
.msg-row{display:flex}
.msg-row.is-mine{justify-content:flex-end}
.msg-row.is-team{justify-content:flex-start}
.msg-bubble{max-width:70%;padding:8px 13px;border-radius:5px;font-size:13px;line-height:22px}
.msg-row.is-mine .msg-bubble{background:#053b20;color:#fff}
.msg-row.is-team .msg-bubble{background:#f6f6f6;border:1px solid #dadada;color:#555}
.msg-bubble-name{display:block;font-size:11px;font-weight:600;margin-bottom:2px;opacity:.75}
.msg-bubble-time{display:block;font-size:11px;margin-top:4px;opacity:.6;text-align:right}

.msg-compose{padding:15px 18px;border-top:1px solid #dadada;background:#f6f6f6}
.msg-compose-label{display:block;font-size:11px;font-weight:600;color:#999;text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px}
.msg-pill-row{display:flex;flex-wrap:wrap;gap:5px;margin-bottom:12px}
.msg-pill{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border:1px solid #ddd;border-radius:3px;font-size:12px;color:#555;cursor:pointer;transition:background .13s,border-color .13s;user-select:none;line-height:20px;background:#fff}
.msg-pill input{display:none}
.msg-pill.is-on{background:#053b20;border-color:#053b20;color:#fff;font-weight:600}
.msg-input-row{display:flex;gap:8px;align-items:flex-end}
.msg-textarea{flex:1;min-height:60px;max-height:110px;resize:none;border:1px solid #e5e7e9;border-radius:4px;padding:8px 12px;font-size:13px;line-height:22px;color:#555;font-family:"Open Sans",Arial,sans-serif;background:#fff}
.msg-textarea:focus{border-color:#ccc;box-shadow:none;outline:none}
.msg-send{display:grid;place-items:center;width:42px;height:42px;flex-shrink:0;background:#053b20;border:0;border-radius:4px;color:#fff;font-size:16px;cursor:pointer;transition:background .14s}
.msg-send:hover{background:#0b4729}
.msg-send:disabled{background:#aaa;cursor:not-allowed}

.msg-placeholder{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:48px 20px;text-align:center;color:#999;background:#fdfdfd}
.msg-placeholder i{font-size:38px;color:#ccc;margin-bottom:14px}
.msg-placeholder p{font-size:13px;margin:0;max-width:340px;line-height:22px}

@media(max-width:900px){
  .msg-wrap{flex-direction:column;gap:14px}
  .msg-contacts{flex:none;width:100%}
  .msg-contact-list{display:flex;flex-wrap:nowrap;overflow-x:auto;gap:6px;padding:8px}
  .msg-contact{flex-direction:column;align-items:center;text-align:center;min-width:80px;padding:8px 6px}
  .msg-contact-info strong{font-size:12px}
  .msg-contact-info span{display:none}
  .msg-log{min-height:240px;max-height:320px}
}
</style>

<div class="msg-wrap">

  <!-- ── Contact list ── -->
  <aside class="msg-contacts">
    <section class="panel">
      <header class="panel-heading">
        <h2 class="panel-title"><i class="fa fa-users" style="color:#147d78;margin-right:7px"></i><?=$t('Choose a care-team member')?></h2>
      </header>
      <div class="msg-contact-list">
        <?php if ($recipients): foreach ($recipients as $i => $r):
          $initials = strtoupper(mb_substr($r['f_name'],0,1).mb_substr($r['l_name'],0,1));
          $role = $roleLabels[$r['log_role']] ?? 'Care team';
        ?>
        <div class="msg-contact<?=$i===0?' is-active':''?>"
             data-uid="<?=(int)$r['u_id']?>"
             data-name="<?=$e($r['f_name'].' '.$r['l_name'])?>"
             data-role="<?=$e($role)?>"
             data-initials="<?=$e($initials)?>"
             role="button" tabindex="0">
          <div class="msg-avatar"><?=$e($initials)?></div>
          <div class="msg-contact-info">
            <strong><?=$e($r['f_name'].' '.$r['l_name'])?></strong>
            <span><?=$e($role)?></span>
          </div>
        </div>
        <?php endforeach; else: ?>
        <div class="msg-no-contacts">
          <i class="fa fa-user-times"></i>
          <p><?=$t('No care-team member is assigned yet. Contact your health facility or CHW to update your care-team assignment.')?></p>
        </div>
        <?php endif; ?>
      </div>
    </section>
  </aside>

  <!-- ── Conversation ── -->
  <div class="msg-main">
    <section class="panel">
      <?php if ($recipients): ?>

      <!-- header -->
      <div class="msg-conv-head" id="msg-head">
        <div class="msg-conv-head-avatar" id="msg-head-avatar"><?=$e(strtoupper(mb_substr($recipients[0]['f_name'],0,1).mb_substr($recipients[0]['l_name'],0,1)))?></div>
        <div class="msg-conv-head-info">
          <strong id="msg-head-name"><?=$e($recipients[0]['f_name'].' '.$recipients[0]['l_name'])?></strong>
          <span id="msg-head-role"><?=$e($roleLabels[$recipients[0]['log_role']] ?? 'Care team')?></span>
        </div>
      </div>

      <!-- status bar -->
      <div class="msg-status" id="msg-status" role="status" aria-live="polite">
        <span class="msg-status-dot" id="msg-dot"></span>
        <span id="msg-status-text"><?=$t('Select a care-team member to open a conversation.')?></span>
      </div>

      <!-- log -->
      <div class="msg-log" id="msg-log" role="log" aria-live="polite" aria-relevant="additions text">
        <div class="msg-empty"><i class="fa fa-comments-o"></i><?=$t('Loading conversation…')?></div>
      </div>

      <!-- compose -->
      <div class="msg-compose">
        <form id="msg-form">
          <!-- topics -->
          <span class="msg-compose-label"><?=$t('What would you like help with?')?></span>
          <div class="msg-pill-row" id="msg-topics">
            <?php foreach (['Symptoms or how I feel','Pregnancy questions','After-birth or postpartum care','Nutrition','Appointment or referral','Other'] as $topic): ?>
            <label class="msg-pill">
              <input type="checkbox" name="topics[]" value="<?=$e($topic)?>">
              <?=$e($t($topic))?>
            </label>
            <?php endforeach; ?>
          </div>
          <!-- symptoms -->
          <?php if ($symptoms): ?>
          <span class="msg-compose-label"><?=$t('Related symptoms (optional)')?></span>
          <div class="msg-pill-row" id="msg-symptoms" style="max-height:64px;overflow-y:auto;margin-bottom:12px">
            <?php foreach ($symptoms as $s): ?>
            <label class="msg-pill">
              <input type="checkbox" name="symptoms[]" value="<?=(int)$s['symptom_id']?>">
              <?=$e(($language==='rw'&&$s['symptom_name_rw'])?$s['symptom_name_rw']:$s['symptom_name'])?>
            </label>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <!-- message + send -->
          <div class="msg-input-row">
            <textarea class="msg-textarea" id="msg-input" placeholder="<?=$e($t('Your message'))?>" maxlength="4000" required></textarea>
            <button class="msg-send" id="msg-send" type="submit" title="<?=$e($t('Send message'))?>">
              <i class="fa fa-paper-plane"></i>
            </button>
          </div>
        </form>
      </div>

      <?php else: ?>
      <div class="msg-placeholder">
        <i class="fa fa-comments-o"></i>
        <p><?=$t('No care-team member is assigned yet. Contact your health facility or CHW to update your care-team assignment.')?></p>
      </div>
      <?php endif; ?>
    </section>
  </div>

</div><!-- /.msg-wrap -->

</section></div><?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>

<?php if ($recipients): ?>
<script>
(function () {
  // pill toggle
  document.querySelectorAll('.msg-pill').forEach(function (lbl) {
    lbl.querySelector('input').addEventListener('change', function () {
      lbl.classList.toggle('is-on', this.checked);
    });
  });

  var contacts  = document.querySelectorAll('.msg-contact');
  var log       = document.getElementById('msg-log');
  var dot       = document.getElementById('msg-dot');
  var statusTxt = document.getElementById('msg-status-text');
  var form      = document.getElementById('msg-form');
  var input     = document.getElementById('msg-input');
  var sendBtn   = document.getElementById('msg-send');
  var headAvatar= document.getElementById('msg-head-avatar');
  var headName  = document.getElementById('msg-head-name');
  var headRole  = document.getElementById('msg-head-role');

  var ME   = <?=json_encode((int)$_SESSION['u_id'])?>;
  var CSRF = <?=json_encode($_SESSION['csrf_token'])?>;
  var YOU  = <?=json_encode($t('You'))?>;
  var TEAM = <?=json_encode($t('Care team'))?>;
  var T_EMPTY   = <?=json_encode($t('No messages yet. Send a message to start this conversation.'))?>;
  var T_LOADING = <?=json_encode($t('Loading conversation…'))?>;
  var T_REFRESH = <?=json_encode($t('New messages refresh automatically.'))?>;
  var T_TOPIC   = <?=json_encode($t('Choose a topic'))?>;
  var T_SENDING = <?=json_encode($t('Sending…'))?>;

  var activeUid = null, timer = null, seen = '', busy = false;

  function setStatus(msg, state) {
    // state: 'ok' | 'busy' | 'error'
    dot.className = 'msg-status-dot' + (state === 'busy' ? ' is-busy' : state === 'error' ? ' is-error' : '');
    statusTxt.textContent = msg;
  }

  function esc(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\n/g,'<br>');
  }

  function render(data, uid) {
    if (!data || !Array.isArray(data.messages) || String(activeUid) !== String(uid)) return;
    var key = uid + ':' + data.messages.map(function(m){return m.message_id;}).join(',');
    if (key === seen) return;
    seen = key;
    var atBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 60 || log.scrollHeight <= log.clientHeight;
    log.replaceChildren();
    if (!data.messages.length) {
      log.innerHTML = '<div class="msg-empty"><i class="fa fa-comments-o"></i>' + T_EMPTY + '</div>';
      return;
    }
    data.messages.forEach(function (m) {
      var mine = Number(m.sender_id) === ME;
      var row = document.createElement('div');
      row.className = 'msg-row ' + (mine ? 'is-mine' : 'is-team');
      var bubble = document.createElement('div');
      bubble.className = 'msg-bubble ' + (mine ? 'is-mine' : 'is-team');
      bubble.innerHTML =
        '<span class="msg-bubble-name">' + (mine ? YOU : TEAM) + '</span>' +
        '<div>' + esc(m.message_body) + '</div>' +
        '<span class="msg-bubble-time">' + esc(m.sent_at) + '</span>';
      row.appendChild(bubble);
      log.appendChild(row);
    });
    if (atBottom) log.scrollTop = log.scrollHeight;
    setStatus(T_REFRESH, 'ok');
  }

  async function refresh() {
    if (!activeUid || busy) return;
    var uid = activeUid;
    try {
      var r = await fetch('mother_chat?partner_id=' + encodeURIComponent(uid), {headers:{Accept:'application/json'},cache:'no-store'});
      var d = await r.json();
      if (!r.ok) throw new Error(d.error || 'Could not load chat.');
      render(d, uid);
    } catch (err) {
      if (String(activeUid) === String(uid)) setStatus(err.message, 'error');
    }
  }

  function openContact(el) {
    contacts.forEach(function(c){c.classList.remove('is-active');});
    el.classList.add('is-active');
    activeUid = el.dataset.uid;
    headAvatar.textContent = el.dataset.initials;
    headName.textContent   = el.dataset.name;
    headRole.textContent   = el.dataset.role;
    seen = '';
    log.innerHTML = '<div class="msg-empty"><i class="fa fa-comments-o"></i>' + T_LOADING + '</div>';
    setStatus(T_LOADING, 'busy');
    if (timer) clearInterval(timer);
    refresh();
    timer = setInterval(function(){if(!document.hidden)refresh();}, 5000);
  }

  contacts.forEach(function (el) {
    el.addEventListener('click', function(){openContact(el);});
    el.addEventListener('keydown', function(e){if(e.key==='Enter'||e.key===' ')openContact(el);});
  });

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!activeUid || busy) return;
    var message = input.value.trim();
    var topics  = Array.from(document.querySelectorAll('input[name="topics[]"]:checked'));
    if (!message) return;
    if (!topics.length) { setStatus(T_TOPIC, 'error'); return; }
    busy = true; sendBtn.disabled = true;
    setStatus(T_SENDING, 'busy');
    var uid = activeUid;
    try {
      var p = new URLSearchParams();
      p.set('_csrf', CSRF); p.set('partner_id', uid); p.set('message_body', message);
      topics.forEach(function(o){p.append('topics[]',o.value);});
      Array.from(document.querySelectorAll('input[name="symptoms[]"]:checked')).forEach(function(o){p.append('symptoms[]',o.value);});
      var r = await fetch('mother_chat?partner_id=' + encodeURIComponent(uid), {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},
        body:p.toString()
      });
      var d = await r.json();
      if (!r.ok) throw new Error(d.error || 'Message was not sent.');
      input.value = '';
      document.querySelectorAll('input[name="topics[]"],input[name="symptoms[]"]').forEach(function(o){
        o.checked = false;
        o.closest('.msg-pill').classList.remove('is-on');
      });
      seen = ''; render(d, uid);
    } catch (err) {
      setStatus(err.message, 'error');
    } finally {
      busy = false; sendBtn.disabled = false;
    }
  });

  if (contacts.length) openContact(contacts[0]);
})();
</script>
<?php endif; ?>
