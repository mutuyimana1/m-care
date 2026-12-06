<?php
require 'inc/connect.php'; require 'inc/auth.php';
if (!in_array((int)$_SESSION['log_role'], [1,2], true)) { http_response_code(403); exit('Only an administrator or healthcare professional can record a clinical ANC encounter.'); }

$err = ''; $msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $scope = (int)$_SESSION['log_role'] === 2 ? ' AND m.facility_id=?' : '';
    $check = $db->prepare("SELECT CASE WHEN FLOOR((CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp) WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE) ELSE NULL END)/7) >= 0
                    THEN FLOOR((CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp) WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE) ELSE NULL END)/7)
                    ELSE NULL END AS current_ga_weeks
        FROM tbl_pregnancies p JOIN tbl_mothers m ON m.mother_id=p.mother_id
        WHERE p.pregnancy_id=? AND p.mother_id=? AND p.pregnancy_status='active' AND m.is_active=1$scope");
    $checkParams = [(int)($_POST['pregnancy_id']??0),(int)($_POST['mother_id']??0)];
    if ($scope) $checkParams[] = (int)($_SESSION['facility_id']??0);
    $check->execute($checkParams);
    $selectedPregnancy = $check->fetch(PDO::FETCH_ASSOC);
    if (!$selectedPregnancy) {
        $err = 'The pregnancy and mother must match an active case in your authorized facility.';
    } else {
        try {
            $stmt = $db->prepare("INSERT INTO tbl_anc_visits (pregnancy_id,mother_id,visit_number,visit_date,gestational_age_weeks,weight,bp_systolic,bp_diastolic,fundal_height,fetal_heart_rate,hemoglobin,height_cm,temperature_c,respiratory_rate,iron_folic_given,itn_given,next_visit_date,notes,recorded_by,facility_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $_POST['pregnancy_id'], $_POST['mother_id'], $_POST['visit_number'], $_POST['visit_date'],
                $selectedPregnancy['current_ga_weeks'] !== null ? (int)$selectedPregnancy['current_ga_weeks'] : null, $_POST['weight'] ?: null,
                $_POST['bp_systolic'] ?: null, $_POST['bp_diastolic'] ?: null,
                $_POST['fundal_height'] ?: null, $_POST['fetal_heart_rate'] ?: null,
                $_POST['hemoglobin'] ?: null,
                $_POST['height_cm'] ?: null, $_POST['temperature_c'] ?: null, $_POST['respiratory_rate'] ?: null,
                isset($_POST['iron_folic_given']) ? 1 : 0, isset($_POST['itn_given']) ? 1 : 0,
                $_POST['next_visit_date'] ?: null, $_POST['notes'],
                $_SESSION['u_id'], $_POST['facility_id'] ?: null
            ]);
            $anc_id = $db->lastInsertId();
            audit_log($db, $_SESSION['u_id'], 'ADD_ANC_VISIT', 'tbl_anc_visits', $anc_id, null, $_POST);
            if (!empty($_POST['next_visit_date'])) {
                $db->prepare("INSERT INTO tbl_reminders (mother_id,reminder_type,reminder_message,reminder_date) VALUES (?,?,?,?)")
                   ->execute([$_POST['mother_id'], 'anc_appointment', 'ANC visit #' . ((int)$_POST['visit_number']+1) . ' due', $_POST['next_visit_date']]);
            }
            header('Location: anc_visits?saved=1'); exit;
        } catch (Throwable $ex) {
            $err = 'Could not save ANC visit. Please try again.';
            error_log($ex->getMessage());
        }
    }
}

$pregnancies = $db->query("SELECT p.pregnancy_id, CONCAT(m.f_name,' ',m.l_name,' (EDD: ',COALESCE(p.edd,'N/A'),')') AS label,
    p.mother_id, m.facility_id AS mother_facility_id,
    CASE WHEN FLOOR((CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp)
                          WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE)
                          ELSE NULL END)/7) >= 0
         THEN FLOOR((CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp)
                          WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE)
                          ELSE NULL END)/7)
         ELSE NULL END AS current_ga_weeks
    FROM tbl_pregnancies p JOIN tbl_mothers m ON p.mother_id=m.mother_id
    WHERE p.pregnancy_status='active'" . ((int)$_SESSION['log_role']===3 ? ' AND m.chw_id='.(int)$_SESSION['u_id'] : (in_array((int)$_SESSION['log_role'],[2,4],true) ? ' AND m.facility_id='.(int)($_SESSION['facility_id']??0) : '')) . " ORDER BY m.f_name")->fetchAll(PDO::FETCH_ASSOC);
$userRole = (int)$_SESSION['log_role'];
$userFacilityId = (int)($_SESSION['facility_id'] ?? 0);
if ($userRole === 1) {
    $facilities = $db->query("SELECT facility_id, facility_name FROM tbl_facilities WHERE is_active=1 ORDER BY facility_name")->fetchAll(PDO::FETCH_ASSOC);
    $userFacilityName = '';
} else {
    $fq = $db->prepare("SELECT facility_id, facility_name FROM tbl_facilities WHERE facility_id=? AND is_active=1");
    $fq->execute([$userFacilityId]);
    $frow = $fq->fetch(PDO::FETCH_ASSOC);
    $facilities = $frow ? [$frow] : [];
    $userFacilityName = $frow ? $frow['facility_name'] : 'Not assigned';
}

$page_title = 'Record ANC Visit';
$breadcrumb = [['Home','home'],['ANC Visits','anc_visits'],['Record Visit','']];
include 'inc/links.php'; include 'inc/header.php';
$e = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
$p = fn($k) => htmlspecialchars((string)($_POST[$k]??''), ENT_QUOTES, 'UTF-8');
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php';?><section role="main" class="content-body"><?php include 'inc/inner-header.php';?>
<?php if ($err): ?><div class="alert alert-danger"><?= $e($err) ?></div><?php endif; ?>
<div class="row">
  <div class="col-lg-12">
    <section class="panel">
      <header class="panel-heading">
        <div class="panel-actions">
          <a href="anc_visits" class="btn btn-sm btn-default"><i class="fa fa-arrow-left"></i> Back to list</a>
        </div>
        <h2 class="panel-title"><i class="fa fa-stethoscope"></i> Record ANC Visit</h2>
      </header>
      <div class="panel-body">
        <form method="post" class="form-horizontal">
          <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf_token']) ?>">

          <h4 style="border-bottom:1px solid #e5e5e5;padding-bottom:6px;margin-bottom:16px">Visit Details</h4>

          <div class="form-group">
            <label class="col-md-2 control-label">Pregnancy <span class="text-danger">*</span></label>
            <div class="col-md-5">
              <select name="pregnancy_id" id="preg_select" class="form-control select2" required>
                <option value="">-- Select Pregnancy --</option>
                <?php foreach ($pregnancies as $pg): ?>
                <option value="<?= $e($pg['pregnancy_id']) ?>" data-mother="<?= $e($pg['mother_id']) ?>" data-facility="<?= $e($pg['mother_facility_id']) ?>" data-ga="<?= $e($pg['current_ga_weeks'] ?? '') ?>" <?= (($_POST['pregnancy_id']??'')==$pg['pregnancy_id'])?'selected':'' ?>><?= $e($pg['label']) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="hidden" name="mother_id" id="anc_mother_id" value="<?= $p('mother_id') ?>">
            </div>
          </div>

          <div class="form-group">
            <label class="col-md-2 control-label">Visit Number <span class="text-danger">*</span></label>
            <div class="col-md-2">
              <input type="number" name="visit_number" class="form-control" value="<?= $p('visit_number') ?: '1' ?>" min="1" required>
            </div>
            <label class="col-md-2 control-label">Visit Date <span class="text-danger">*</span></label>
            <div class="col-md-3">
              <input type="date" name="visit_date" class="form-control" value="<?= $p('visit_date') ?: date('Y-m-d') ?>" required>
            </div>
          </div>

          <div class="form-group">
            <label class="col-md-2 control-label">Facility</label>
            <div class="col-md-4">
              <?php if ($userRole === 1): ?>
              <select name="facility_id" id="facility_select" class="form-control select2">
                <option value="">-- Select --</option>
                <?php foreach ($facilities as $f): ?>
                <option value="<?= $e($f['facility_id']) ?>" <?= (($_POST['facility_id']??'')==$f['facility_id'])?'selected':'' ?>><?= $e($f['facility_name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?php else: ?>
              <input type="hidden" name="facility_id" value="<?= $e($userFacilityId) ?>">
              <p class="form-control-static"><?= $e($userFacilityName) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <h4 style="border-bottom:1px solid #e5e5e5;padding-bottom:6px;margin:20px 0 16px">Measurements</h4>

          <div class="form-group">
            <label class="col-md-2 control-label">GA (weeks)</label>
            <div class="col-md-2">
              <input type="number" id="ga_weeks" name="gestational_age_weeks" class="form-control" min="0" max="50" value="" readonly aria-readonly="true" title="Automatically calculated from the selected pregnancy">
              <small class="text-muted">Set from selected pregnancy</small>
            </div>
            <label class="col-md-2 control-label">Weight (kg)</label>
            <div class="col-md-2"><input type="number" name="weight" class="form-control" step="0.1" value="<?= $p('weight') ?>"></div>
            <label class="col-md-2 control-label">Height (cm)</label>
            <div class="col-md-2"><input type="number" name="height_cm" class="form-control" step="0.1" value="<?= $p('height_cm') ?>"></div>
          </div>

          <div class="form-group">
            <label class="col-md-2 control-label">BP Systolic</label>
            <div class="col-md-2"><input type="number" name="bp_systolic" class="form-control" value="<?= $p('bp_systolic') ?>"></div>
            <label class="col-md-2 control-label">BP Diastolic</label>
            <div class="col-md-2"><input type="number" name="bp_diastolic" class="form-control" value="<?= $p('bp_diastolic') ?>"></div>
            <label class="col-md-2 control-label">Temperature (°C)</label>
            <div class="col-md-2"><input type="number" name="temperature_c" class="form-control" step="0.1" value="<?= $p('temperature_c') ?>"></div>
          </div>

          <div class="form-group">
            <label class="col-md-2 control-label">Fundal Height (cm)</label>
            <div class="col-md-2"><input type="number" name="fundal_height" class="form-control" step="0.1" value="<?= $p('fundal_height') ?>"></div>
            <label class="col-md-2 control-label">Fetal Heart Rate</label>
            <div class="col-md-2"><input type="number" name="fetal_heart_rate" class="form-control" value="<?= $p('fetal_heart_rate') ?>"></div>
            <label class="col-md-2 control-label">Respiratory Rate</label>
            <div class="col-md-2"><input type="number" name="respiratory_rate" class="form-control" value="<?= $p('respiratory_rate') ?>"></div>
          </div>

          <div class="form-group">
            <label class="col-md-2 control-label">Hemoglobin (g/dL)</label>
            <div class="col-md-2"><input type="number" name="hemoglobin" class="form-control" step="0.1" value="<?= $p('hemoglobin') ?>"></div>
          </div>

          <h4 style="border-bottom:1px solid #e5e5e5;padding-bottom:6px;margin:20px 0 16px">Preventive Services &amp; Follow-up</h4>

          <div class="form-group">
            <label class="col-md-2 control-label">Supplements Given</label>
            <div class="col-md-4">
              <label class="checkbox-inline"><input type="checkbox" name="iron_folic_given" value="1" <?= !empty($_POST['iron_folic_given'])?'checked':'' ?>> Iron / Folic Acid</label>
              <label class="checkbox-inline" style="margin-left:16px"><input type="checkbox" name="itn_given" value="1" <?= !empty($_POST['itn_given'])?'checked':'' ?>> ITN (Mosquito Net)</label>
            </div>
          </div>

          <div class="form-group">
            <label class="col-md-2 control-label">Next Visit Date</label>
            <div class="col-md-3"><input type="date" name="next_visit_date" class="form-control" value="<?= $p('next_visit_date') ?>"></div>
          </div>

          <div class="form-group">
            <label class="col-md-2 control-label">Notes</label>
            <div class="col-md-8"><textarea name="notes" class="form-control" rows="3"><?= $p('notes') ?></textarea></div>
          </div>

          <div class="form-group">
            <div class="col-md-offset-2 col-md-10">
              <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Save ANC Visit</button>
              <a href="anc_visits" class="btn btn-default">Cancel</a>
            </div>
          </div>

        </form>
      </div>
    </section>
  </div>
</div>
</section></div><?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
<script>
$('#preg_select').on('change', function() {
    var $opt = $(this).find(':selected');
    $('#anc_mother_id').val($opt.data('mother'));
    var ga = $opt.attr('data-ga');
    $('#ga_weeks').val(ga === undefined || ga === '' ? '' : ga);
    <?php if ($userRole === 1): ?>
    var fid = $opt.data('facility');
    if (fid) $('#facility_select').val(fid).trigger('change');
    <?php endif; ?>
}).trigger('change');
</script>
