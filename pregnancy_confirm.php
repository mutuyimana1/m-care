<?php
require 'inc/connect.php'; require 'inc/auth.php';
if (!in_array((int)$_SESSION['log_role'], [1,2], true)) {
    http_response_code(403); exit($t('Only an administrator or healthcare professional can confirm a pregnancy.'));
}

// AJAX: return existing active pregnancies for a mother
if (isset($_GET['ajax_pregnancies'])) {
    header('Content-Type: application/json');
    $mid = (int)($_GET['mother_id'] ?? 0);
    if (!$mid) { echo json_encode([]); exit; }
    $q = $db->prepare("SELECT p.pregnancy_id, p.lmp, p.edd, p.gravida, p.parity, p.pregnancy_status,
        FLOOR((CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp)
               WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE)
               ELSE NULL END)/7) AS ga_weeks,
        a.visit_date AS anc_visit_date, a.gestational_age_weeks AS anc_ga_weeks,
        a.bp_systolic AS anc_bp_systolic, a.bp_diastolic AS anc_bp_diastolic,
        a.weight AS anc_weight, a.fetal_heart_rate AS anc_fetal_heart_rate,
        a.urine_protein AS anc_urine_protein, a.urine_glucose AS anc_urine_glucose,
        a.hiv_status AS anc_hiv_status, a.syphilis_status AS anc_syphilis_status,
        a.tetanus_dose AS anc_tetanus_dose
        FROM tbl_pregnancies p
        LEFT JOIN tbl_anc_visits a ON a.anc_id=(SELECT a2.anc_id FROM tbl_anc_visits a2
            WHERE a2.pregnancy_id=p.pregnancy_id ORDER BY a2.visit_date DESC,a2.anc_id DESC LIMIT 1)
        WHERE p.mother_id=? AND p.pregnancy_status='active' ORDER BY p.created_at DESC");
    $q->execute([$mid]);
    echo json_encode($q->fetchAll(PDO::FETCH_ASSOC)); exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['_csrf'] ?? '') !== ($_SESSION['csrf_token'] ?? '')) {
        http_response_code(403); exit($t('Invalid CSRF token.'));
    }
    $motherCheck = $db->prepare('SELECT COUNT(*) FROM tbl_mothers WHERE mother_id=? AND is_active=1 AND (?<>2 OR facility_id=?)');
    $motherCheck->execute([(int)($_POST['mother_id'] ?? 0), (int)$_SESSION['log_role'], (int)($_SESSION['facility_id'] ?? 0)]);
    if (!$motherCheck->fetchColumn()) { http_response_code(403); exit($t('Mother is outside your facility.')); }

    $gravida    = (int)($_POST['gravida'] ?? 1);
    $parity     = (int)($_POST['parity']  ?? 0);
    $prev_misc  = max(0, (int)($_POST['prev_miscarriages']   ?? 0));
    $prev_abort = max(0, (int)($_POST['prev_abortions']      ?? 0));
    $prev_ectop = max(0, (int)($_POST['prev_ectopic']        ?? 0));
    $prev_still = max(0, (int)($_POST['prev_stillbirths']    ?? 0));
    $prev_neo   = max(0, (int)($_POST['prev_neonatal_death'] ?? 0));
    $prev_csec  = max(0, (int)($_POST['prev_caesarean']      ?? 0));

    if ($gravida < 1)           $errors[] = $t('Gravida must be at least 1.');
    if ($parity < 0)            $errors[] = $t('Parity must be a non-negative integer.');
    if ($parity > $gravida - 1) $errors[] = str_replace('{max}', (string)($gravida - 1), $t('Parity cannot exceed Gravida minus 1 (max Parity = {max}).'));

    $flags = [];
    if ($gravida === 1 && $parity > 0) $flags[] = 'G1 with Parity > 0 — flagged for professional review.';
    if ($prev_csec > $parity)          $flags[] = 'Previous C-sections exceed Parity — flagged for review.';
    if ($prev_still > $parity)         $flags[] = 'Previous stillbirths exceed Parity — flagged for review.';

    if (empty($errors)) {
        $source = $_POST['dating_source'] ?? 'lmp';
        $edd = ($source === 'lmp' && !empty($_POST['lmp']))
            ? date('Y-m-d', strtotime($_POST['lmp'] . ' +280 days')) : null;

        // Compare the full estimated pregnancy periods, rather than comparing
        // just LMP or EDD. An LMP-based pregnancy spans LMP through EDD;
        // ultrasound-dated records use EDD minus 280 days through EDD.
        $periodStart = !empty($_POST['lmp'])
            ? date('Y-m-d', strtotime($_POST['lmp']))
            : ($edd ? date('Y-m-d', strtotime($edd . ' -280 days')) : null);
        $periodEnd = $edd ?: (!empty($_POST['lmp'])
            ? date('Y-m-d', strtotime($_POST['lmp'] . ' +280 days'))
            : null);
        if ($periodStart && $periodEnd) {
            $overlap = $db->prepare("SELECT COUNT(*) FROM tbl_pregnancies p
                WHERE p.mother_id=? AND p.pregnancy_status='active'
                  AND COALESCE(p.lmp, DATE_SUB(p.edd, INTERVAL 280 DAY), DATE_SUB(p.ultrasound_edd, INTERVAL 280 DAY)) <= CAST(? AS DATE)
                  AND COALESCE(p.edd, DATE_ADD(p.lmp, INTERVAL 280 DAY), p.ultrasound_edd) >= CAST(? AS DATE)");
            $overlap->execute([(int)$_POST['mother_id'], $periodEnd, $periodStart]);
            if ((int)$overlap->fetchColumn() > 0) {
            $errors[] = $t('This mother already has an active pregnancy whose estimated dates overlap this period. Update the existing record or change its status before recording another pregnancy.');
            }
        }
    }

    if (empty($errors)) {

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("INSERT INTO tbl_pregnancies
                (mother_id,lmp,edd,dating_source,dating_confidence,gravida,parity,
                 prev_miscarriages,prev_abortions,prev_ectopic,prev_stillbirths,
                 prev_neonatal_death,prev_caesarean,obstetric_flags,confirmed_by,confirmed_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP)");
            $stmt->execute([
                (int)$_POST['mother_id'], $_POST['lmp'] ?: null, $edd, $source,
                $_POST['dating_confidence'] ?? 'unknown',
                $gravida, $parity, $prev_misc, $prev_abort, $prev_ectop,
                $prev_still, $prev_neo, $prev_csec,
                $flags ? implode(' | ', $flags) : null,
                (int)$_SESSION['u_id'],
            ]);
            $pregnancy_id = (int)$db->lastInsertId();

            if ($parity >= 1) {
                $methods   = $_POST['delivery_method']    ?? [];
                $outcomes  = $_POST['pregnancy_outcome']  ?? [];
                $ga_cats   = $_POST['gestational_age_cat']?? [];
                $babies    = $_POST['num_babies']         ?? [];
                $compls    = $_POST['complications']      ?? [];
                $notes_arr = $_POST['delivery_notes']     ?? [];
                $ins = $db->prepare("INSERT INTO tbl_pregnancy_delivery_history
                    (mother_id,pregnancy_id,delivery_sequence,delivery_method,pregnancy_outcome,
                     gestational_age_cat,num_babies,complications,notes,recorded_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?)");
                for ($i = 0; $i < $parity; $i++) {
                    $ins->execute([
                        (int)$_POST['mother_id'], $pregnancy_id, $i + 1,
                        $methods[$i]  ?? 'unknown',
                        $outcomes[$i] ?? 'unknown',
                        $ga_cats[$i]  ?? 'unknown',
                        max(1, (int)($babies[$i] ?? 1)),
                        trim($compls[$i]    ?? '') ?: null,
                        trim($notes_arr[$i] ?? '') ?: null,
                        (int)$_SESSION['u_id'],
                    ]);
                }
            }

            $labFields = ['urine_protein','urine_glucose','hiv_status','syphilis_status','tetanus_dose'];
            $labValues = array_filter(array_map(fn($k) => trim($_POST[$k] ?? ''), $labFields));
            if ($labValues) {
                $db->prepare("INSERT INTO tbl_anc_visits
                    (pregnancy_id,mother_id,visit_number,visit_date,urine_protein,urine_glucose,
                     hiv_status,syphilis_status,tetanus_dose,recorded_by)
                    VALUES (?,?,1,CURRENT_DATE,?,?,?,?,?,?)")
                   ->execute([
                       $pregnancy_id, (int)$_POST['mother_id'],
                       $_POST['urine_protein'] ?: null, $_POST['urine_glucose'] ?: null,
                       $_POST['hiv_status'] ?: null, $_POST['syphilis_status'] ?: null,
                       $_POST['tetanus_dose'] ?: null, (int)$_SESSION['u_id'],
                   ]);
            }

            // Close any other active pregnancies for this mother before committing
            $db->prepare("UPDATE tbl_pregnancies SET pregnancy_status='delivered'
                WHERE mother_id=? AND pregnancy_id<>? AND pregnancy_status='active'")
               ->execute([(int)$_POST['mother_id'], $pregnancy_id]);

            audit_log($db, $_SESSION['u_id'], 'ADD_PREGNANCY', 'tbl_pregnancies', $pregnancy_id, null,
                ['mother_id' => $_POST['mother_id'], 'gravida' => $gravida, 'parity' => $parity]);
            $db->commit();

            $successMsg = $t('Pregnancy confirmed.') . ' G' . $gravida . 'P' . $parity;
            if ($edd) {
                $eddTime = strtotime($edd);
                $successMsg .= '. ' . $t('EDD') . ': ' . date('d', $eddTime) . ' ' . $t(date('M', $eddTime)) . ' ' . date('Y', $eddTime);
            }
            if ($flags) $successMsg .= '. ' . $t('Note') . ': ' . implode(' ', array_map($t, $flags));
            header('Location: pregnancies?msg=' . urlencode($successMsg)); exit;

        } catch (Throwable $ex) {
            $db->rollBack();
            $errors[] = $t('Database error — please try again.');
            error_log('pregnancy_confirm save: ' . $ex->getMessage());
        }
    }
}

$mother_filter = isset($_GET['mother_id']) ? (int)$_GET['mother_id'] : null;
$mothers = $db->query("SELECT mother_id, CONCAT(f_name,' ',l_name) AS name FROM tbl_mothers WHERE is_active=1"
    . ((int)$_SESSION['log_role'] === 2 ? ' AND facility_id=' . (int)($_SESSION['facility_id'] ?? 0) : '')
    . " ORDER BY f_name")->fetchAll(PDO::FETCH_ASSOC);

$post         = $_POST ?: [];
$post_gravida = max(1, (int)($post['gravida'] ?? 1));
$post_parity  = max(0, (int)($post['parity']  ?? 0));

$page_title = $t('Confirm Pregnancy');
$breadcrumb = [[$t('Home'),'home'],[$t('Pregnancies'),'pregnancies'],[$t('Confirm Pregnancy'),'']];
include 'inc/links.php'; include 'inc/header.php';
$e  = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
$pv = fn($k)  => htmlspecialchars((string)($post[$k] ?? ''), ENT_QUOTES, 'UTF-8');
$pregnancyUi = [
    'deliveryMethods' => [
        ['normal_vaginal', $t('Normal vaginal delivery')], ['caesarean', $t('Caesarean section')],
        ['vacuum', $t('Vacuum-assisted delivery')], ['forceps', $t('Forceps-assisted delivery')],
        ['other', $t('Other')], ['unknown', $t('Unknown')],
    ],
    'outcomes' => [['live_birth', $t('Live birth')], ['stillbirth', $t('Stillbirth')], ['unknown', $t('Unknown')]],
    'gestationalAges' => [
        ['lt28', $t('Less than 28 weeks')], ['28_36', $t('28-36 weeks')],
        ['37_41', $t('37-41 weeks')], ['gte42', $t('42 weeks or more')], ['unknown', $t('Unknown')],
    ],
    'complications' => [
        ['pph', $t('Postpartum haemorrhage')], ['preeclampsia', $t('Pre-eclampsia / eclampsia')],
        ['obstructed_labour', $t('Obstructed labour')], ['premature', $t('Premature delivery')],
        ['retained_placenta', $t('Retained placenta')], ['infection', $t('Infection')],
        ['other', $t('Other')], ['none', $t('None known')],
    ],
    'previousDelivery' => $t('Previous delivery'),
    'delivery' => $t('Delivery'),
    'mostRecentFirst' => $t('most recent first'),
    'deliveryMethod' => $t('Delivery method'),
    'pregnancyOutcome' => $t('Pregnancy outcome'),
    'gestationalAge' => $t('Gestational age'),
    'numberOfBabies' => $t('No. of babies'),
    'complicationsLabel' => $t('Complications'),
    'notes' => $t('Notes'),
    'optional' => $t('optional'),
    'notesExample' => $t('e.g. year, hospital'),
    'parityInvalid' => $t('Parity ({p}) cannot exceed Gravida − 1. Maximum allowed Parity for G{g} is {max}.'),
    'invalid' => $t('invalid'),
    'g1Flag' => $t('First pregnancy (G1). Parity should normally be 0 — flagged for professional review if otherwise.'),
    'first' => $t('First'), 'second' => $t('Second'), 'third' => $t('Third'),
    'weeks' => $t('wks'),
    'months' => array_map($t, ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec']),
    'statuses' => ['active' => $te('active'), 'delivered' => $te('delivered'), 'lost' => $te('lost')],
    'latestAncVisit' => $t('Latest ANC visit linked to this pregnancy'),
    'pregnancy' => $t('Pregnancy'),
    'noAncVisit' => $t('No ANC visit is recorded for this active pregnancy.'),
    'visitDate' => $t('Visit date'),
    'bloodPressure' => $t('Blood Pressure'),
    'weight' => $t('Weight'),
    'fetalHeartRate' => $t('Fetal Heart Rate'),
    'urineProtein' => $t('Urine Protein'),
    'urineGlucose' => $t('Urine Glucose'),
    'hivStatus' => $t('HIV Status'),
    'syphilisStatus' => $t('Syphilis Status'),
    'tetanusDose' => $t('Tetanus Dose'),
    'notRecorded' => $t('Not recorded'),
    'ancValueLabels' => [
        'Negative' => $t('Negative'), 'Trace' => $t('Trace'), 'Positive' => $t('Positive'), 'Unknown' => $t('Unknown'),
    ],
];
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php';?><section role="main" class="content-body"><?php include 'inc/inner-header.php';?>

<?php if ($errors): ?>
<div class="alert alert-danger"><ul style="margin:0;padding-left:18px;">
  <?php foreach ($errors as $err): ?><li><?= $e($err) ?></li><?php endforeach; ?>
</ul></div>
<?php endif; ?>

<div class="row"><div class="col-lg-12"><section class="panel">
  <header class="panel-heading">
    <div class="panel-actions">
      <a href="pregnancies" class="btn btn-default btn-sm"><i class="fa fa-arrow-left"></i> Back</a>
    </div>
    <h2 class="panel-title"><i class="fa fa-heart"></i> Confirm Pregnancy</h2>
  </header>
  <div class="panel-body">
    <form method="POST" class="form-horizontal" id="pregnancyForm">
      <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf_token']) ?>">

      <div class="form-group">
        <label class="col-xs-3 control-label">Mother <span class="text-danger">*</span></label>
        <div class="col-xs-9">
          <select name="mother_id" id="mother_select" class="form-control select2" required>
            <option value="">-- Select Mother --</option>
            <?php foreach ($mothers as $m): ?>
            <option value="<?= $e($m['mother_id']) ?>"
              <?= ($mother_filter == $m['mother_id'] || ($post['mother_id'] ?? '') == $m['mother_id']) ? 'selected' : '' ?>>
              <?= $e($m['name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="row">
        <div id="existing_pregnancy_panel" class="col-xs-12" style="display:none;">
          <div class="alert alert-info" style="margin-bottom:16px;padding:10px 14px;">
            <strong><i class="fa fa-info-circle"></i> Existing active pregnancy found for this mother:</strong>
            <div class="table-responsive">
              <table class="table table-condensed" style="margin:8px 0 0;background:transparent;">
                <thead><tr><th>LMP</th><th>EDD</th><th>GA</th><th>Trimester</th><th>G</th><th>P</th><th>Status</th></tr></thead>
                <tbody id="existing_pregnancy_body"></tbody>
              </table>
            </div>
            <small class="text-muted">Resolve the existing pregnancy record before recording another pregnancy for this mother.</small>
            <div id="existing_anc_records" style="margin-top:12px;display:none;">
              <strong><?= $e($t('Latest ANC visit linked to this pregnancy')) ?></strong>
              <div id="existing_anc_body" class="table-responsive" style="margin-top:6px;"></div>
            </div>
          </div>
        </div>
      </div>

      <div class="row" style="margin-top:10px;">

        <div class="col-xs-12 col-md-6">
          <h4 style="margin:0 0 14px;padding-bottom:8px;border-bottom:1px solid #e5e5e5;"><i class="fa fa-calendar"></i> Pregnancy Dating</h4>

          <div class="form-group">
            <label class="col-xs-4 control-label">Dating source</label>
            <div class="col-xs-8">
              <select name="dating_source" class="form-control">
                <?php foreach (['lmp'=>'LMP','ultrasound'=>'Ultrasound','clinical'=>'Clinical assessment','unknown'=>'Unknown'] as $v=>$l): ?>
                <option value="<?= $v ?>" <?= ($post['dating_source'] ?? 'lmp') === $v ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-group">
            <label class="col-xs-4 control-label">LMP (if known)</label>
            <div class="col-xs-8"><input type="date" name="lmp" class="form-control" value="<?= $pv('lmp') ?>"></div>
          </div>
          <div class="form-group">
            <label class="col-xs-4 control-label">Dating confidence</label>
            <div class="col-xs-8">
              <select name="dating_confidence" class="form-control">
                <?php foreach (['unknown'=>'Needs review','high'=>'High','medium'=>'Medium','low'=>'Low'] as $v=>$l): ?>
                <option value="<?= $v ?>" <?= ($post['dating_confidence'] ?? 'unknown') === $v ? 'selected' : '' ?>><?= $l ?></option>
                <?php endforeach; ?>
              </select>
              <p class="help-block" style="font-size:11px;">EDD uses 280-day estimate. Confirm with a health professional.</p>
            </div>
          </div>

          <h4 style="margin:20px 0 14px;padding-bottom:8px;border-bottom:1px solid #e5e5e5;"><i class="fa fa-history"></i> Obstetric History</h4>

          <div class="form-group">
            <label class="col-xs-4 control-label">Gravida <span class="text-danger">*</span></label>
            <div class="col-xs-4">
              <input type="number" name="gravida" id="gravida" class="form-control" value="<?= $post_gravida ?>" min="1" required>
              <p class="help-block" style="font-size:11px;">Total pregnancies incl. this one.</p>
            </div>
            <div class="col-xs-4" id="gravida_badge_col" style="padding-top:7px;"></div>
          </div>
          <div class="form-group">
            <label class="col-xs-4 control-label">Parity <span class="text-danger">*</span></label>
            <div class="col-xs-4">
              <input type="number" name="parity" id="parity" class="form-control" value="<?= $post_parity ?>" min="0" required>
              <p class="help-block" style="font-size:11px;">Previous deliveries at viable GA.</p>
            </div>
            <div class="col-xs-4" id="parity_badge_col" style="padding-top:7px;"></div>
          </div>

          <div id="parityValidationMsg" style="display:none;margin:0 15px 10px;">
            <div class="alert alert-warning" style="padding:8px 12px;font-size:12px;margin:0;">
              <i class="fa fa-exclamation-triangle"></i> <span id="parityValidationText"></span>
            </div>
          </div>
          <div id="g1FlagMsg" style="display:none;margin:0 15px 10px;">
            <div class="alert alert-info" style="padding:8px 12px;font-size:12px;margin:0;">
              <i class="fa fa-info-circle"></i> First pregnancy (G1). Parity should normally be 0 — flagged for professional review if otherwise.
            </div>
          </div>

          <h4 style="margin:20px 0 14px;padding-bottom:8px;border-bottom:1px solid #e5e5e5;"><i class="fa fa-plus-circle"></i> Additional Counts <small class="text-muted">(do not affect Parity)</small></h4>

          <?php foreach ([
            'prev_miscarriages'   => 'Miscarriages',
            'prev_abortions'      => 'Abortions',
            'prev_ectopic'        => 'Ectopic pregnancies',
            'prev_stillbirths'    => 'Stillbirths',
            'prev_neonatal_death' => 'Neonatal deaths',
            'prev_caesarean'      => 'Previous C-sections',
          ] as $fname => $flabel): ?>
          <div class="form-group" style="margin-bottom:6px;">
            <label class="col-xs-4 control-label" style="font-size:12px;"><?= $flabel ?></label>
            <div class="col-xs-4">
              <input type="number" name="<?= $fname ?>" class="form-control input-sm" value="<?= (int)($post[$fname] ?? 0) ?>" min="0">
            </div>
          </div>
          <?php endforeach; ?>

        </div><!-- /.col-md-6 left -->

        <div class="col-xs-12 col-md-6">
          <h4 style="margin:0 0 14px;padding-bottom:8px;border-bottom:1px solid #e5e5e5;"><i class="fa fa-flask"></i> Lab &amp; Screening</h4>
          <p class="text-muted" style="font-size:12px;margin-bottom:14px;">Optional — saved as the first ANC visit record if any value is entered.</p>

          <?php foreach ([
            'urine_protein'   => ['Urine Protein',   ['Negative','Trace','1+','2+','3+']],
            'urine_glucose'   => ['Urine Glucose',   ['Negative','Trace','1+','2+']],
            'hiv_status'      => ['HIV Status',      ['Negative','Positive','Unknown']],
            'syphilis_status' => ['Syphilis Status', ['Negative','Positive','Unknown']],
            'tetanus_dose'    => ['Tetanus Dose',    ['TT1','TT2','TT3','TT4','TT5']],
          ] as $fname => [$flabel, $opts]): ?>
          <div class="form-group">
            <label class="col-xs-5 control-label"><?= $flabel ?></label>
            <div class="col-xs-7">
              <select name="<?= $fname ?>" class="form-control">
                <option value="">&mdash;</option>
                <?php foreach ($opts as $opt): ?>
                <option <?= ($post[$fname] ?? '') === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <?php endforeach; ?>
        </div><!-- /.col-md-6 right -->

      </div><!-- /.row -->

      <div id="deliveryHistorySection" style="display:none;margin-top:16px;">
        <h4 style="padding-bottom:8px;border-bottom:1px solid #e5e5e5;"><i class="fa fa-list"></i> Previous Delivery History</h4>
        <p class="text-muted" style="font-size:12px;margin-bottom:14px;">One record per previous delivery. Delivery 1 = most recent.</p>
        <div id="deliveryRows"></div>
      </div>

      <div id="noDeliveriesMsg" style="display:none;margin-top:12px;">
        <p class="text-muted"><i class="fa fa-info-circle"></i> No previous deliveries (Parity = 0).</p>
      </div>

      <div class="form-group" style="margin-top:24px;">
        <div class="col-md-offset-2 col-md-10">
          <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Confirm Pregnancy</button>
          <a href="pregnancies" class="btn btn-default">Cancel</a>
        </div>
      </div>

    </form>
  </div>
</section></div></div>

</section></div><?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
<script>
(function () {
    var ui = <?= json_encode($pregnancyUi, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var gravidaInput    = document.getElementById('gravida');
    var parityInput     = document.getElementById('parity');
    var historySection  = document.getElementById('deliveryHistorySection');
    var noDeliveriesMsg = document.getElementById('noDeliveriesMsg');
    var deliveryRows    = document.getElementById('deliveryRows');
    var validationMsg   = document.getElementById('parityValidationMsg');
    var validationText  = document.getElementById('parityValidationText');
    var g1FlagMsg       = document.getElementById('g1FlagMsg');
    var gravidaBadge    = document.getElementById('gravida_badge_col');
    var parityBadge     = document.getElementById('parity_badge_col');

    var deliveryMethods = ui.deliveryMethods;
    var pregnancyOutcomes = ui.outcomes;
    var gestationalAgeCats = ui.gestationalAges;
    var complicationOptions = ui.complications;

    var savedMethods  = <?php echo json_encode(array_values($post['delivery_method']     ?? [])); ?>;
    var savedOutcomes = <?php echo json_encode(array_values($post['pregnancy_outcome']   ?? [])); ?>;
    var savedGACats   = <?php echo json_encode(array_values($post['gestational_age_cat'] ?? [])); ?>;
    var savedBabies   = <?php echo json_encode(array_values($post['num_babies']          ?? [])); ?>;
    var savedCompls   = <?php echo json_encode(array_values($post['complications']       ?? [])); ?>;
    var savedNotes    = <?php echo json_encode(array_values($post['delivery_notes']      ?? [])); ?>;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];
        });
    }
    function buildSelect(name, options, savedVal) {
        var s = '<select name="' + name + '[]" class="form-control">';
        options.forEach(function(o) {
            s += '<option value="' + esc(o[0]) + '"' + (savedVal === o[0] ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
        });
        return s + '</select>';
    }
    function renderRows(parity) {
        deliveryRows.innerHTML = '';
        for (var i = 0; i < parity; i++) {
            var label = parity === 1 ? esc(ui.previousDelivery)
                : esc(ui.delivery) + ' ' + (i + 1) + ' <small class="text-muted">(' + esc(ui.mostRecentFirst) + ')</small>';
            var row = '<div class="well well-sm" style="margin-bottom:12px;">'
                + '<h5 style="margin:0 0 12px;font-weight:700;">' + label + '</h5>'
                + '<div class="row">'
                + '<div class="col-xs-12 col-md-4"><div class="form-group" style="margin-bottom:8px;"><label style="font-size:12px;">' + esc(ui.deliveryMethod) + '</label>'
                + buildSelect('delivery_method', deliveryMethods, savedMethods[i] || 'unknown') + '</div></div>'
                + '<div class="col-xs-12 col-md-4"><div class="form-group" style="margin-bottom:8px;"><label style="font-size:12px;">' + esc(ui.pregnancyOutcome) + '</label>'
                + buildSelect('pregnancy_outcome', pregnancyOutcomes, savedOutcomes[i] || 'unknown') + '</div></div>'
                + '<div class="col-xs-12 col-md-4"><div class="form-group" style="margin-bottom:8px;"><label style="font-size:12px;">' + esc(ui.gestationalAge) + '</label>'
                + buildSelect('gestational_age_cat', gestationalAgeCats, savedGACats[i] || 'unknown') + '</div></div>'
                + '</div><div class="row">'
                + '<div class="col-xs-12 col-md-2"><div class="form-group" style="margin-bottom:0;"><label style="font-size:12px;">' + esc(ui.numberOfBabies) + '</label>'
                + '<input type="number" name="num_babies[]" class="form-control" min="1" value="' + esc(savedBabies[i] || '1') + '"></div></div>'
                + '<div class="col-xs-12 col-md-5"><div class="form-group" style="margin-bottom:0;"><label style="font-size:12px;">' + esc(ui.complicationsLabel) + '</label>'
                + buildSelect('complications', complicationOptions, savedCompls[i] || 'none') + '</div></div>'
                + '<div class="col-xs-12 col-md-5"><div class="form-group" style="margin-bottom:0;"><label style="font-size:12px;">' + esc(ui.notes) + ' <small>(' + esc(ui.optional) + ')</small></label>'
                + '<input type="text" name="delivery_notes[]" class="form-control" placeholder="' + esc(ui.notesExample) + '" value="' + esc(savedNotes[i] || '') + '"></div></div>'
                + '</div></div>';
            deliveryRows.innerHTML += row;
        }
        if (window.jQuery && $.fn.select2) {
            $(deliveryRows).find('select').select2({ minimumResultsForSearch: Infinity });
        }
    }
    function validate() {
        var g = parseInt(gravidaInput.value, 10) || 1;
        var p = parseInt(parityInput.value,  10);
        if (isNaN(p) || p < 0) p = 0;

        var invalid = (p > g - 1);

        // G badge — always show
        gravidaBadge.innerHTML = '<span class="label label-primary" style="font-size:13px;">G' + g + '</span>';

        // P badge — red with error icon when invalid
        if (invalid) {
            parityBadge.innerHTML = '<span class="label label-danger" style="font-size:13px;"><i class="fa fa-times"></i> P' + p + ' ' + esc(ui.invalid) + '</span>';
        } else {
            parityBadge.innerHTML = '<span class="label label-' + (p === 0 ? 'default' : 'success') + '" style="font-size:13px;">P' + p + '</span>';
        }

        // G1 info note
        g1FlagMsg.style.display = (g === 1) ? '' : 'none';

        // Parity error
        if (invalid) {
            validationText.textContent = ui.parityInvalid.replace('{p}', p).replace('{g}', g).replace('{max}', g - 1);
            validationMsg.style.display = '';
            parityInput.style.borderColor = '#d9534f';
            // Block delivery rows when invalid
            historySection.style.display = 'none';
            noDeliveriesMsg.style.display = 'none';
            deliveryRows.innerHTML = '';
        } else {
            validationMsg.style.display = 'none';
            parityInput.style.borderColor = '';
            if (p >= 1) {
                historySection.style.display = '';
                noDeliveriesMsg.style.display = 'none';
                renderRows(p);
            } else {
                historySection.style.display = 'none';
                noDeliveriesMsg.style.display = '';
                deliveryRows.innerHTML = '';
            }
        }
    }
    gravidaInput.addEventListener('input', validate);
    parityInput.addEventListener('input', validate);

    document.getElementById('pregnancyForm').addEventListener('submit', function(e) {
        var g = parseInt(gravidaInput.value, 10) || 1;
        var p = parseInt(parityInput.value,  10) || 0;
        if (p > g - 1) { e.preventDefault(); parityInput.focus(); }
    });

    validate();

    // Existing pregnancy lookup
    var motherSelect = document.getElementById('mother_select');
    var existingPanel = document.getElementById('existing_pregnancy_panel');
    var existingBody  = document.getElementById('existing_pregnancy_body');
    var existingAncPanel = document.getElementById('existing_anc_records');
    var existingAncBody = document.getElementById('existing_anc_body');

    function trimesterLabel(w) {
        if (w === null || w === undefined || w < 0) return '&mdash;';
        if (w < 14) return ui.first;
        if (w < 28) return ui.second;
        return ui.third;
    }
    function fmtDate(d) {
        if (!d) return '&mdash;';
        var parts = d.split('-');
        return parseInt(parts[2],10) + ' ' + ui.months[parseInt(parts[1],10)-1] + ' ' + parts[0];
    }
    function renderAncRecords(rows) {
        var withVisits = rows.filter(function(r) { return !!r.anc_visit_date; });
        if (!withVisits.length) {
            existingAncBody.innerHTML = '<p class="text-muted" style="margin:0;">' + esc(ui.noAncVisit) + '</p>';
            existingAncPanel.style.display = '';
            return;
        }
        existingAncBody.innerHTML = withVisits.map(function(r) {
            function value(v) {
                if (v === null || v === undefined || v === '') return ui.notRecorded;
                return ui.ancValueLabels[String(v)] || String(v);
            }
            var rowsHtml = '';
            function add(label, v) {
                rowsHtml += '<tr><th style="width:38%;">' + esc(label) + '</th><td>' + esc(value(v)) + '</td></tr>';
            }
            add(ui.visitDate, fmtDate(r.anc_visit_date));
            add(ui.gestationalAge, r.anc_ga_weeks === null ? null : r.anc_ga_weeks + ' ' + ui.weeks);
            add(ui.bloodPressure, r.anc_bp_systolic || r.anc_bp_diastolic ? (r.anc_bp_systolic || '—') + '/' + (r.anc_bp_diastolic || '—') : null);
            add(ui.weight, r.anc_weight === null ? null : r.anc_weight + ' kg');
            add(ui.fetalHeartRate, r.anc_fetal_heart_rate === null ? null : r.anc_fetal_heart_rate + ' bpm');
            add(ui.urineProtein, r.anc_urine_protein);
            add(ui.urineGlucose, r.anc_urine_glucose);
            add(ui.hivStatus, r.anc_hiv_status);
            add(ui.syphilisStatus, r.anc_syphilis_status);
            add(ui.tetanusDose, r.anc_tetanus_dose);
            return '<details class="well well-sm" style="margin-bottom:8px;"><summary>'
                + esc(ui.pregnancy) + ' #' + esc(r.pregnancy_id) + ' · ' + esc(fmtDate(r.anc_visit_date))
                + '</summary><table class="table table-condensed" style="margin:8px 0 0;background:transparent;"><tbody>'
                + rowsHtml + '</tbody></table></details>';
        }).join('');
        existingAncPanel.style.display = '';
    }

    function loadExisting(mid) {
        if (!mid) { existingPanel.style.display = 'none'; return; }
        fetch('pregnancy_confirm?ajax_pregnancies=1&mother_id=' + mid, {credentials:'same-origin'})
            .then(function(r){ return r.json(); })
            .then(function(rows) {
                if (!rows.length) { existingPanel.style.display = 'none'; existingAncPanel.style.display = 'none'; return; }
                existingBody.innerHTML = rows.map(function(r) {
                    var ga = (r.ga_weeks !== null && r.ga_weeks >= 0) ? r.ga_weeks + ' ' + esc(ui.weeks) : '&mdash;';
                    return '<tr>'
                        + '<td>' + fmtDate(r.lmp) + '</td>'
                        + '<td>' + fmtDate(r.edd) + '</td>'
                        + '<td>' + ga + '</td>'
                        + '<td>' + trimesterLabel(parseInt(r.ga_weeks,10)) + '</td>'
                        + '<td>G' + r.gravida + '</td>'
                        + '<td>P' + r.parity + '</td>'
                        + '<td><span class="label label-success">' + esc(ui.statuses[r.pregnancy_status] || r.pregnancy_status) + '</span></td>'
                        + '</tr>';
                }).join('');
                renderAncRecords(rows);
                existingPanel.style.display = '';
            })
            .catch(function(){ existingPanel.style.display = 'none'; existingAncPanel.style.display = 'none'; });
    }

    motherSelect.addEventListener('change', function() { loadExisting(this.value); });
    // Run on load if mother pre-selected (POST restore or ?mother_id=)
    if (motherSelect.value) loadExisting(motherSelect.value);
})();
</script>
