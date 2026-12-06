<?php
require 'inc/connect.php'; require 'inc/auth.php';

$preg_filter = isset($_GET['pregnancy_id']) ? (int)$_GET['pregnancy_id'] : null;
$filters = [];
if ($preg_filter) $filters[] = "v.pregnancy_id=$preg_filter";
if ((int)$_SESSION['log_role'] === 3) $filters[] = "m.chw_id=" . (int)$_SESSION['u_id'];
if (in_array((int)$_SESSION['log_role'], [2,4], true)) $filters[] = "m.facility_id=" . (int)($_SESSION['facility_id'] ?? 0);
$where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';

$visits = $db->query("SELECT v.*, CONCAT(m.f_name,' ',m.l_name) AS mother_name,
    CONCAT(u.f_name,' ',u.l_name) AS recorded_by_name
    FROM tbl_anc_visits v
    JOIN tbl_mothers m ON v.mother_id=m.mother_id
    LEFT JOIN tbl_users u ON v.recorded_by=u.u_id
    $where ORDER BY v.visit_date DESC")->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'ANC Visits';
$breadcrumb = [['Home','home'],['ANC Visits','']];
include 'inc/links.php'; include 'inc/header.php';
$e = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php';?><section role="main" class="content-body"><?php include 'inc/inner-header.php';?>
<div class="row">
  <div class="col-lg-12">
    <section class="panel">
      <header class="panel-heading">
        <?php if (in_array((int)$_SESSION['log_role'], [1,2], true)): ?>
        <div class="panel-actions">
          <a href="anc_visit_create" class="btn btn-sm btn-primary"><i class="fa fa-plus"></i> <?=$t('Record ANC')?></a>
        </div>
        <?php endif; ?>
        <h2 class="panel-title"><i class="fa fa-stethoscope"></i> <?=$t('ANC Visits')?></h2>
      </header>
      <div class="panel-body">
        <div class="table-responsive">
          <table class="table table-bordered table-striped mb-none" id="datatable-default">
            <thead>
              <tr>
                <th>#</th>
                <th><?=$t('Mother')?></th>
                <th><?=$t('Visit #')?></th>
                <th><?=$t('Date')?></th>
                <th><?=$t('GA (wks)')?></th>
                <th><?=$t('Blood Pressure')?></th>
                <th><?=$t('Weight')?></th>
                <th>FHR</th>
                <th><?=$t('Next Appointment')?></th>
                <th><?=$t('Recorded By')?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($visits as $i => $v): ?>
              <tr>
                <td><?= $i+1 ?></td>
                <td><?= $e($v['mother_name']) ?></td>
                <td><span class="label label-primary"><?= $e($v['visit_number']) ?></span></td>
                <td><?= $e(date('d M Y', strtotime($v['visit_date']))) ?></td>
                <td><?= $v['gestational_age_weeks'] ? $e($v['gestational_age_weeks']).' wks' : '&mdash;' ?></td>
                <td><?= ($v['bp_systolic'] && $v['bp_diastolic']) ? $e($v['bp_systolic'].'/'.$v['bp_diastolic']) : '&mdash;' ?></td>
                <td><?= $v['weight'] ? $e($v['weight']).' kg' : '&mdash;' ?></td>
                <td><?= $v['fetal_heart_rate'] ? $e($v['fetal_heart_rate']).' bpm' : '&mdash;' ?></td>
                <td><?= $v['next_visit_date'] ? $e(date('d M Y', strtotime($v['next_visit_date']))) : '&mdash;' ?></td>
                <td><?= $e($v['recorded_by_name'] ?? '&mdash;') ?></td>
              </tr>
              <?php endforeach; ?>

            </tbody>
          </table>
        </div>
      </div>
    </section>
  </div>
</div>
</section></div><?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
