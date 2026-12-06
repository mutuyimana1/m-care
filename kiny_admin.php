<?php
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';
if ((int)$_SESSION['log_role'] !== 1) { http_response_code(403); exit('Administrators only.'); }
$page_title = 'Kinyarwanda Language Admin';
include 'inc/links.php';
include 'inc/header.php';
?>
<style>
.kla-tabs{display:flex;gap:4px;margin-bottom:18px;flex-wrap:wrap}
.kla-tab{padding:7px 18px;border:1px solid #dadada;border-radius:4px;background:#f6f6f6;cursor:pointer;font-size:13px;color:#555}
.kla-tab.active{background:#053b20;color:#fff;border-color:#053b20}
.kla-panel{display:none}.kla-panel.active{display:block}
.kla-toolbar{display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap;align-items:center}
.kla-btn{padding:5px 14px;border-radius:4px;border:1px solid #ccc;background:#fff;cursor:pointer;font-size:13px}
.kla-btn-primary{background:#053b20;color:#fff;border-color:#053b20}
.kla-btn-danger{background:#d2322d;color:#fff;border-color:#d2322d}
.kla-table{width:100%;border-collapse:collapse;font-size:13px}
.kla-table th{background:#f0f0f0;padding:7px 10px;text-align:left;border-bottom:2px solid #dadada}
.kla-table td{padding:6px 10px;border-bottom:1px solid #efefef;vertical-align:top}
.kla-table tr:hover td{background:#fafafa}
.kla-badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px}
.kla-badge-pending{background:#fff3cd;color:#856404}
.kla-badge-approved{background:#d4edda;color:#155724}
.kla-badge-rejected{background:#f8d7da;color:#721c24}
.kla-modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;overflow-y:auto}
.kla-modal.open{display:flex;align-items:flex-start;justify-content:center;padding:30px 10px}
.kla-modal-box{background:#fff;border-radius:6px;width:100%;max-width:700px;padding:24px;position:relative}
.kla-modal-close{position:absolute;top:12px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:#999}
.kla-form-row{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:10px}
.kla-form-row.full{grid-template-columns:1fr}
.kla-form-row label{display:block;font-size:12px;color:#777;margin-bottom:3px}
.kla-form-row input,.kla-form-row select,.kla-form-row textarea{width:100%;border:1px solid #dadada;border-radius:4px;padding:6px 8px;font-size:13px;box-sizing:border-box}
.kla-form-row textarea{min-height:60px;resize:vertical}
.kla-msg{padding:8px 12px;border-radius:4px;margin-bottom:10px;font-size:13px;display:none}
.kla-msg.ok{background:#d4edda;color:#155724;border:1px solid #c3e6cb}
.kla-msg.err{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb}
</style>
<div class="inner-wrapper"><?php include 'inc/sidebar.php'; ?><section role="main" class="content-body"><?php include 'inc/inner-header.php'; ?>
<div style="padding:0 4px">
<h1 style="font-size:20px;font-weight:400;color:#33353f;margin:0 0 4px">Kinyarwanda Language Admin</h1>
<p style="color:#999;font-size:13px;margin:0 0 18px">Manage vocabulary entries and grammar rules. Only approved entries appear in the language platform.</p>

<div class="kla-tabs">
  <button class="kla-tab active" data-tab="vocab">Vocabulary</button>
  <button class="kla-tab" data-tab="grammar">Grammar Rules</button>
  <button class="kla-tab" data-tab="verbs">Verb Forms Review</button>
  <button class="kla-tab" data-tab="sentences">Sentence Review</button>
</div>

<div id="tab-vocab" class="kla-panel active">
  <div class="kla-toolbar">
    <button class="kla-btn kla-btn-primary" id="btn-add-vocab">+ Add Word</button>
    <select id="filter-vocab-status" class="kla-btn" style="padding:5px 10px">
      <option value="">All statuses</option>
      <option value="pending">Pending</option>
      <option value="approved">Approved</option>
      <option value="rejected">Rejected</option>
    </select>
    <span id="vocab-count" style="font-size:12px;color:#999"></span>
  </div>
  <div id="vocab-msg" class="kla-msg"></div>
  <div style="overflow-x:auto">
    <table class="kla-table" id="vocab-table">
      <thead><tr><th>Kinyarwanda</th><th>English</th><th>POS</th><th>Category</th><th>Level</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody id="vocab-tbody"><tr><td colspan="7" style="color:#999;text-align:center">Loading…</td></tr></tbody>
    </table>
  </div>
  <div id="vocab-pagination" style="margin-top:10px;font-size:13px"></div>
</div>

<div id="tab-grammar" class="kla-panel">
  <div class="kla-toolbar">
    <button class="kla-btn kla-btn-primary" id="btn-add-grammar">+ Add Rule</button>
    <span id="grammar-count" style="font-size:12px;color:#999"></span>
  </div>
  <div id="grammar-msg" class="kla-msg"></div>
  <div style="overflow-x:auto">
    <table class="kla-table" id="grammar-table">
      <thead><tr><th>Category</th><th>Title</th><th>Level</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody id="grammar-tbody"><tr><td colspan="5" style="color:#999;text-align:center">Loading…</td></tr></tbody>
    </table>
  </div>
</div>

<div id="tab-verbs" class="kla-panel">
  <p>Correct imported or contributed forms before approving them. Only approved forms appear in the learner chart and analyzer.</p>
  <div id="verb-review-msg" class="kla-msg"></div>
  <div style="overflow-x:auto">
    <table class="kla-table"><thead><tr><th>Lemma</th><th>Root</th><th>Tense</th><th>Person</th><th>Form</th><th>English</th><th>Example (RW / EN)</th><th>Source / license</th><th>Review</th></tr></thead>
      <tbody id="verb-review-tbody"><tr><td colspan="9">Loading…</td></tr></tbody>
    </table>
  </div>
</div>

<div id="tab-sentences" class="kla-panel">
  <p>Review and correct imported sentence or phrase pairs. Only approved examples appear to learners.</p>
  <div id="sentence-review-msg" class="kla-msg"></div>
  <div style="overflow-x:auto">
    <table class="kla-table"><thead><tr><th>Kinyarwanda</th><th>English</th><th>Type</th><th>Notes</th><th>Source / license</th><th>Review</th></tr></thead>
      <tbody id="sentence-review-tbody"><tr><td colspan="6">Loading…</td></tr></tbody>
    </table>
  </div>
</div>
</div>

<!-- Vocab Modal -->
<div class="kla-modal" id="vocab-modal">
  <div class="kla-modal-box">
    <button class="kla-modal-close" data-close="vocab-modal">&times;</button>
    <h3 id="vocab-modal-title" style="margin:0 0 16px;font-size:16px">Add Vocabulary Entry</h3>
    <form id="vocab-form">
      <input type="hidden" name="word_id" id="vf-word_id" value="0">
      <div class="kla-form-row">
        <div><label>Kinyarwanda Word *</label><input name="kiny_word" id="vf-kiny_word" required></div>
        <div><label>English Meaning *</label><input name="english_meaning" id="vf-english_meaning" required></div>
      </div>
      <div class="kla-form-row">
        <div><label>Part of Speech</label>
          <select name="part_of_speech" id="vf-part_of_speech">
            <option value="">—</option>
            <option>noun</option><option>verb</option><option>adjective</option>
            <option>adverb</option><option>pronoun</option><option>preposition</option>
            <option>conjunction</option><option>phrase</option><option>expression</option>
          </select>
        </div>
        <div><label>Noun Class</label><input name="noun_class" id="vf-noun_class" placeholder="e.g. umu-/aba-"></div>
      </div>
      <div class="kla-form-row">
        <div><label>Plural Form</label><input name="plural_form" id="vf-plural_form"></div>
        <div><label>Pronunciation Guide</label><input name="pronunciation_guide" id="vf-pronunciation_guide"></div>
      </div>
      <div class="kla-form-row full"><label>Example (Kinyarwanda)</label><textarea name="example_kiny" id="vf-example_kiny"></textarea></div>
      <div class="kla-form-row full"><label>Example (English translation)</label><textarea name="example_en" id="vf-example_en"></textarea></div>
      <div class="kla-form-row full"><label>Word Breakdown (morphology)</label><textarea name="word_breakdown" id="vf-word_breakdown" placeholder="e.g. N-da-ku-kund-a = I(N) + present(da) + you(ku) + love(kund) + verb-end(a)"></textarea></div>
      <div class="kla-form-row full"><label>Explanation in English</label><textarea name="explanation_en" id="vf-explanation_en"></textarea></div>
      <div class="kla-form-row full"><label>Explanation in Kinyarwanda</label><textarea name="explanation_kiny" id="vf-explanation_kiny"></textarea></div>
      <div class="kla-form-row">
        <div><label>Related Words</label><input name="related_words" id="vf-related_words"></div>
        <div><label>Synonyms</label><input name="synonyms" id="vf-synonyms"></div>
      </div>
      <div class="kla-form-row">
        <div><label>Antonyms</label><input name="antonyms" id="vf-antonyms"></div>
        <div><label>Category</label><input name="category" id="vf-category" placeholder="e.g. greetings, family, verbs"></div>
      </div>
      <div class="kla-form-row full"><label>Common Mistakes</label><textarea name="common_mistakes" id="vf-common_mistakes"></textarea></div>
      <div class="kla-form-row full"><label>Usage Notes</label><textarea name="usage_notes" id="vf-usage_notes"></textarea></div>
      <div class="kla-form-row">
        <div><label>Difficulty Level</label>
          <select name="difficulty_level" id="vf-difficulty_level">
            <option value="beginner">Beginner</option>
            <option value="intermediate">Intermediate</option>
            <option value="advanced">Advanced</option>
          </select>
        </div>
        <div><label>Review Status</label>
          <select name="review_status" id="vf-review_status">
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
          </select>
        </div>
      </div>
      <div class="kla-form-row full"><label>Source Reference</label><input name="source_reference" id="vf-source_reference" placeholder="e.g. Kinyarwanda Grammar by X, page 12"></div>
      <div style="margin-top:14px;display:flex;gap:8px">
        <button type="submit" class="kla-btn kla-btn-primary">Save</button>
        <button type="button" class="kla-btn" data-close="vocab-modal">Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Grammar Modal -->
<div class="kla-modal" id="grammar-modal">
  <div class="kla-modal-box">
    <button class="kla-modal-close" data-close="grammar-modal">&times;</button>
    <h3 id="grammar-modal-title" style="margin:0 0 16px;font-size:16px">Add Grammar Rule</h3>
    <form id="grammar-form">
      <input type="hidden" name="rule_id" id="gf-rule_id" value="0">
      <div class="kla-form-row">
        <div><label>Category *</label><input name="category" id="gf-category" required placeholder="e.g. Nouns, Verbs, Pronouns"></div>
        <div><label>Subcategory</label><input name="subcategory" id="gf-subcategory"></div>
      </div>
      <div class="kla-form-row">
        <div><label>Title (English) *</label><input name="title_en" id="gf-title_en" required></div>
        <div><label>Title (Kinyarwanda)</label><input name="title_kiny" id="gf-title_kiny"></div>
      </div>
      <div class="kla-form-row full"><label>Structure Pattern</label><input name="structure_pattern" id="gf-structure_pattern" placeholder="e.g. Subject-Tense-Object-Verb-Ending"></div>
      <div class="kla-form-row full"><label>Explanation (English) *</label><textarea name="explanation_en" id="gf-explanation_en" required style="min-height:80px"></textarea></div>
      <div class="kla-form-row full"><label>Explanation (Kinyarwanda)</label><textarea name="explanation_kiny" id="gf-explanation_kiny" style="min-height:80px"></textarea></div>
      <div class="kla-form-row full"><label>Example (Kinyarwanda)</label><textarea name="example_kiny" id="gf-example_kiny"></textarea></div>
      <div class="kla-form-row full"><label>Example (English)</label><textarea name="example_en" id="gf-example_en"></textarea></div>
      <div class="kla-form-row full"><label>Word Breakdown</label><textarea name="word_breakdown" id="gf-word_breakdown"></textarea></div>
      <div class="kla-form-row full"><label>Common Mistakes</label><textarea name="common_mistakes" id="gf-common_mistakes"></textarea></div>
      <div class="kla-form-row">
        <div><label>Difficulty Level</label>
          <select name="difficulty_level" id="gf-difficulty_level">
            <option value="beginner">Beginner</option>
            <option value="intermediate">Intermediate</option>
            <option value="advanced">Advanced</option>
          </select>
        </div>
        <div><label>Sort Order</label><input type="number" name="sort_order" id="gf-sort_order" value="0" min="0"></div>
      </div>
      <div class="kla-form-row">
        <div><label>Review Status</label>
          <select name="review_status" id="gf-review_status">
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
          </select>
        </div>
        <div><label>Related Rules</label><input name="related_rules" id="gf-related_rules"></div>
      </div>
      <div style="margin-top:14px;display:flex;gap:8px">
        <button type="submit" class="kla-btn kla-btn-primary">Save</button>
        <button type="button" class="kla-btn" data-close="grammar-modal">Cancel</button>
      </div>
    </form>
  </div>
</div>

</section></div>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
<script>
(function(){
const csrf = <?= json_encode($_SESSION['csrf_token']) ?>;
const api  = 'kiny_api';

// Tabs
document.querySelectorAll('.kla-tab').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.kla-tab').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.kla-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
    if (btn.dataset.tab === 'verbs' || btn.dataset.tab === 'sentences') loadReviewData();
  });
});

// Modal helpers
document.querySelectorAll('[data-close]').forEach(el => {
  el.addEventListener('click', () => document.getElementById(el.dataset.close).classList.remove('open'));
});
document.querySelectorAll('.kla-modal').forEach(m => {
  m.addEventListener('click', e => { if (e.target === m) m.classList.remove('open'); });
});

function showMsg(id, text, ok) {
  const el = document.getElementById(id);
  el.textContent = text; el.className = 'kla-msg ' + (ok ? 'ok' : 'err'); el.style.display = 'block';
  setTimeout(() => { el.style.display = 'none'; }, 4000);
}

function badge(status) {
  return `<span class="kla-badge kla-badge-${status}">${status}</span>`;
}

// ── Vocabulary ────────────────────────────────────────────────────────────────
let vocabPage = 1;
function loadVocab(page) {
  vocabPage = page;
  const status = document.getElementById('filter-vocab-status').value;
  fetch(`${api}?action=admin_list_vocab&page=${page}&status=${encodeURIComponent(status)}`)
    .then(r => r.json()).then(d => {
      document.getElementById('vocab-count').textContent = `${d.total} entries`;
      const tbody = document.getElementById('vocab-tbody');
      if (!d.rows.length) { tbody.innerHTML = '<tr><td colspan="7" style="color:#999;text-align:center">No entries found.</td></tr>'; return; }
      tbody.innerHTML = d.rows.map(r => `<tr>
        <td><strong>${esc(r.kiny_word)}</strong></td>
        <td>${esc(r.english_meaning)}</td>
        <td>${esc(r.part_of_speech||'')}</td>
        <td>${esc(r.category||'')}</td>
        <td>${esc(r.difficulty_level)}</td>
        <td>${badge(r.review_status)}</td>
        <td>
          <button class="kla-btn" style="padding:3px 10px;font-size:12px" onclick="editVocab(${r.word_id})">Edit</button>
          <button class="kla-btn kla-btn-danger" style="padding:3px 10px;font-size:12px" onclick="deleteVocab(${r.word_id})">Delete</button>
        </td></tr>`).join('');
      const pages = Math.ceil(d.total / 50);
      document.getElementById('vocab-pagination').innerHTML = pages > 1
        ? Array.from({length:pages},(_,i)=>`<button class="kla-btn${i+1===page?' kla-btn-primary':''}" style="padding:3px 10px;margin:2px" onclick="loadVocab(${i+1})">${i+1}</button>`).join('')
        : '';
    });
}
loadVocab(1);
document.getElementById('filter-vocab-status').addEventListener('change', () => loadVocab(1));

window.editVocab = function(id) {
  fetch(`${api}?action=word&id=${id}`).then(r => r.json()).then(d => {
    const w = d.word;
    const fields = ['word_id','kiny_word','english_meaning','part_of_speech','noun_class','plural_form',
      'pronunciation_guide','example_kiny','example_en','word_breakdown','explanation_en','explanation_kiny',
      'related_words','synonyms','antonyms','category','common_mistakes','usage_notes',
      'difficulty_level','review_status','source_reference'];
    fields.forEach(f => { const el = document.getElementById('vf-'+f); if (el) el.value = w[f]||''; });
    document.getElementById('vocab-modal-title').textContent = 'Edit Vocabulary Entry';
    document.getElementById('vocab-modal').classList.add('open');
  });
};

window.deleteVocab = function(id) {
  if (!confirm('Delete this vocabulary entry?')) return;
  const fd = new FormData(); fd.append('_csrf', csrf); fd.append('word_id', id);
  fetch(`${api}?action=admin_delete_vocab`, {method:'POST', body:fd})
    .then(r => r.json()).then(() => { showMsg('vocab-msg','Deleted.',true); loadVocab(vocabPage); });
};

document.getElementById('btn-add-vocab').addEventListener('click', () => {
  document.getElementById('vocab-form').reset();
  document.getElementById('vf-word_id').value = '0';
  document.getElementById('vocab-modal-title').textContent = 'Add Vocabulary Entry';
  document.getElementById('vocab-modal').classList.add('open');
});

document.getElementById('vocab-form').addEventListener('submit', async e => {
  e.preventDefault();
  const fd = new FormData(e.target); fd.append('_csrf', csrf);
  const r = await fetch(`${api}?action=admin_save_vocab`, {method:'POST', body:fd});
  const d = await r.json();
  if (d.error) { showMsg('vocab-msg', d.error, false); return; }
  document.getElementById('vocab-modal').classList.remove('open');
  showMsg('vocab-msg', 'Saved successfully.', true);
  loadVocab(vocabPage);
});

// ── Grammar ───────────────────────────────────────────────────────────────────
function loadGrammar() {
  fetch(`${api}?action=admin_list_grammar`).then(r => r.json()).then(d => {
    document.getElementById('grammar-count').textContent = `${d.rows.length} rules`;
    const tbody = document.getElementById('grammar-tbody');
    if (!d.rows.length) { tbody.innerHTML = '<tr><td colspan="5" style="color:#999;text-align:center">No rules found.</td></tr>'; return; }
    tbody.innerHTML = d.rows.map(r => `<tr>
      <td>${esc(r.category)}</td>
      <td>${esc(r.title_en)}</td>
      <td>${esc(r.difficulty_level)}</td>
      <td>${badge(r.review_status)}</td>
      <td>
        <button class="kla-btn" style="padding:3px 10px;font-size:12px" onclick="editGrammar(${r.rule_id})">Edit</button>
        <button class="kla-btn kla-btn-danger" style="padding:3px 10px;font-size:12px" onclick="deleteGrammar(${r.rule_id})">Delete</button>
      </td></tr>`).join('');
  });
}
loadGrammar();

async function loadReviewData() {
  try {
    const response = await fetch(`${api}?action=admin_list_review_data`);
    const data = await response.json();
    if (!response.ok || data.error) throw new Error(data.error || 'Could not load review records.');
    const verbBody = document.getElementById('verb-review-tbody');
    verbBody.innerHTML = data.verb_forms.length ? data.verb_forms.map(row => `<tr data-review-row>
      ${['lemma','verb_root','tense','person','form','english_meaning'].map(field => `<td><input data-review-field="${field}" value="${esc(row[field]||'')}" style="min-width:100px"></td>`).join('')}
      <td><textarea data-review-field="example_kiny">${esc(row.example_kiny||'')}</textarea><textarea data-review-field="example_en">${esc(row.example_en||'')}</textarea></td>
      <td>${esc(row.source_name||'—')}<br>${esc(row.license_name||'')}</td>
      <td>${badge(row.review_status)}<br>${reviewButtons('verb_form',row.verb_form_id)}</td>
    </tr>`).join('') : '<tr><td colspan="9">No verb forms imported.</td></tr>';
    const sentenceBody = document.getElementById('sentence-review-tbody');
    sentenceBody.innerHTML = data.sentences.length ? data.sentences.map(row => `<tr data-review-row>
      <td><textarea data-review-field="kiny_text">${esc(row.kiny_text)}</textarea></td>
      <td><textarea data-review-field="english_text">${esc(row.english_text)}</textarea></td>
      <td><select data-review-field="example_type"><option value="sentence"${row.example_type==='sentence'?' selected':''}>Sentence</option><option value="phrase"${row.example_type==='phrase'?' selected':''}>Phrase</option></select></td>
      <td><textarea data-review-field="notes">${esc(row.notes||'')}</textarea></td>
      <td>${esc(row.source_name||'—')}<br>${esc(row.license_name||'')}</td>
      <td>${badge(row.review_status)}<br>${reviewButtons('sentence',row.example_id)}</td>
    </tr>`).join('') : '<tr><td colspan="6">No sentence or phrase records imported.</td></tr>';
  } catch (error) {
    showMsg('verb-review-msg', error.message, false);
    showMsg('sentence-review-msg', error.message, false);
  }
}

function reviewButtons(kind, id) {
  return `<div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:6px">
    <button class="kla-btn" type="button" onclick="saveReviewData('${kind}',${Number(id)},'pending',this)">Save</button>
    <button class="kla-btn kla-btn-primary" type="button" onclick="saveReviewData('${kind}',${Number(id)},'approved',this)">Approve</button>
    <button class="kla-btn kla-btn-danger" type="button" onclick="saveReviewData('${kind}',${Number(id)},'rejected',this)">Reject</button>
  </div>`;
}

window.saveReviewData = async function(kind, id, status, button) {
  const row = button.closest('[data-review-row]');
  const body = new FormData();
  body.append('_csrf', csrf);
  body.append('kind', kind);
  body.append('id', id);
  body.append('review_status', status);
  row.querySelectorAll('[data-review-field]').forEach(field => body.append(field.dataset.reviewField, field.value));
  button.disabled = true;
  try {
    const response = await fetch(`${api}?action=admin_save_review_data`, {method:'POST', body});
    const data = await response.json();
    if (!response.ok || data.error) throw new Error(data.error || 'Could not save review.');
    showMsg(kind === 'verb_form' ? 'verb-review-msg' : 'sentence-review-msg', 'Record saved.', true);
    await loadReviewData();
  } catch (error) {
    showMsg(kind === 'verb_form' ? 'verb-review-msg' : 'sentence-review-msg', error.message, false);
    button.disabled = false;
  }
};

window.editGrammar = function(id) {
  fetch(`${api}?action=admin_list_grammar`).then(r => r.json()).then(d => {
    const rule = d.rows.find(r => r.rule_id == id);
    if (!rule) return;
    const fields = ['rule_id','category','subcategory','title_en','title_kiny','structure_pattern',
      'explanation_en','explanation_kiny','example_kiny','example_en','word_breakdown',
      'common_mistakes','difficulty_level','sort_order','review_status','related_rules'];
    fields.forEach(f => { const el = document.getElementById('gf-'+f); if (el) el.value = rule[f]||''; });
    document.getElementById('grammar-modal-title').textContent = 'Edit Grammar Rule';
    document.getElementById('grammar-modal').classList.add('open');
  });
};

window.deleteGrammar = function(id) {
  if (!confirm('Delete this grammar rule?')) return;
  const fd = new FormData(); fd.append('_csrf', csrf); fd.append('rule_id', id);
  fetch(`${api}?action=admin_delete_grammar`, {method:'POST', body:fd})
    .then(r => r.json()).then(() => { showMsg('grammar-msg','Deleted.',true); loadGrammar(); });
};

document.getElementById('btn-add-grammar').addEventListener('click', () => {
  document.getElementById('grammar-form').reset();
  document.getElementById('gf-rule_id').value = '0';
  document.getElementById('grammar-modal-title').textContent = 'Add Grammar Rule';
  document.getElementById('grammar-modal').classList.add('open');
});

document.getElementById('grammar-form').addEventListener('submit', async e => {
  e.preventDefault();
  const fd = new FormData(e.target); fd.append('_csrf', csrf);
  const r = await fetch(`${api}?action=admin_save_grammar`, {method:'POST', body:fd});
  const d = await r.json();
  if (d.error) { showMsg('grammar-msg', d.error, false); return; }
  document.getElementById('grammar-modal').classList.remove('open');
  showMsg('grammar-msg', 'Saved successfully.', true);
  loadGrammar();
});

function esc(s) {
  return String(s||'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
})();
</script>
