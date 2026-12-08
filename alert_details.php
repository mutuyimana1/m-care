<?php
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/report_analysis.php';

$role = (int)($_SESSION['log_role'] ?? 0);
if (!in_array($role, [1, 2, 3, 4], true)) {
    http_response_code(403);
    exit('You are not authorized to view clinical alerts.');
}

$alertId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$scope = '';
$params = [$alertId];
if ($role === 3) {
    $scope = ' AND (a.assigned_to=? OR m.chw_id=?)';
    $params[] = (int)$_SESSION['u_id'];
    $params[] = (int)$_SESSION['u_id'];
} elseif (in_array($role, [2, 4], true)) {
    $scope = ' AND (a.assigned_to=? OR a.facility_id=? OR m.facility_id=?)';
    $params[] = (int)$_SESSION['u_id'];
    $params[] = (int)($_SESSION['facility_id'] ?? 0);
    $params[] = (int)($_SESSION['facility_id'] ?? 0);
}

$query = $db->prepare("SELECT a.alert_id,a.alert_level,a.alert_message,a.status,a.created_at,
        a.acknowledged_at,a.escalated_at,
        CONCAT(m.f_name,' ',m.l_name) AS mother_name,m.mother_id,m.phone,m.district,m.sector,
        f.facility_name,
        CONCAT(assigned.f_name,' ',assigned.l_name) AS assigned_name,
        CONCAT(escalated.f_name,' ',escalated.l_name) AS escalated_name,
        p.pregnancy_id,p.lmp,p.edd,p.gravida,p.parity,p.pregnancy_status,
        r.report_id,r.reference_code,r.report_date,r.symptoms_json,r.onset_at,r.severity,
        r.symptom_pattern,r.worsening,r.already_sought_care,r.reported_temperature,
        r.reported_systolic,r.reported_diastolic,r.additional_notes,r.status AS report_status,
        CONCAT(reporter.f_name,' ',reporter.l_name) AS reporter_name,
        ra.summary_text,ra.findings_json,ra.review_status,ra.review_note,ra.analysis_version,ra.generated_at
    FROM tbl_alerts a
    JOIN tbl_mothers m ON m.mother_id=a.mother_id
    LEFT JOIN tbl_facilities f ON f.facility_id=COALESCE(a.facility_id,m.facility_id)
    LEFT JOIN tbl_users assigned ON assigned.u_id=a.assigned_to
    LEFT JOIN tbl_users escalated ON escalated.u_id=a.escalated_to
    LEFT JOIN tbl_pregnancies p ON p.pregnancy_id=a.pregnancy_id
    LEFT JOIN tbl_symptom_reports r ON r.report_id=a.report_id
    LEFT JOIN tbl_users reporter ON reporter.u_id=r.reported_by
    LEFT JOIN tbl_report_analyses ra ON ra.report_id=r.report_id
    WHERE a.alert_id=?$scope");
$query->execute($params);
$alert = $query->fetch(PDO::FETCH_ASSOC);
if (!$alert) {
    http_response_code(404);
    exit('Alert not found.');
}

$symptomIds = json_decode((string)($alert['symptoms_json'] ?? ''), true) ?: [];
$symptoms = [];
$symptomTranslations = [];
if ($symptomIds) {
    $symptomIds = array_values(array_unique(array_filter(array_map('intval', $symptomIds))));
    if ($symptomIds) {
        $symptomNameColumn = $uiLang === 'rw' ? 'COALESCE(symptom_name_rw,symptom_name)' : 'symptom_name';
        $symptomQuery = $db->prepare('SELECT ' . $symptomNameColumn . ',symptom_name FROM tbl_symptoms WHERE symptom_id IN (' . implode(',', array_fill(0, count($symptomIds), '?')) . ') ORDER BY symptom_name');
        $symptomQuery->execute($symptomIds);
        foreach ($symptomQuery->fetchAll(PDO::FETCH_NUM) as $symptomRow) {
            $symptoms[] = $symptomRow[0];
            $symptomTranslations[(string)$symptomRow[1]] = (string)$symptomRow[0];
        }
    }
}
$reportFindings = json_decode((string)($alert['findings_json'] ?? ''), true);
$localizedSummary = is_array($reportFindings)
    ? mcare_format_report_analysis_summary($reportFindings, (string)($alert['reference_code'] ?? ''), $symptomTranslations, $uiLang)
    : '';
if ($localizedSummary === '') $localizedSummary = (string)($alert['summary_text'] ?? '');

$eventsQuery = $db->prepare("SELECT e.event_type,e.event_note,e.created_at,
        CONCAT(actor.f_name,' ',actor.l_name) AS actor_name,
        CONCAT(source_user.f_name,' ',source_user.l_name) AS from_name,
        CONCAT(target_user.f_name,' ',target_user.l_name) AS to_name
    FROM tbl_alert_events e
    LEFT JOIN tbl_users actor ON actor.u_id=e.actor_user_id
    LEFT JOIN tbl_users source_user ON source_user.u_id=e.from_user_id
    LEFT JOIN tbl_users target_user ON target_user.u_id=e.to_user_id
    WHERE e.alert_id=? ORDER BY e.created_at ASC,e.alert_event_id ASC");
$eventsQuery->execute([$alertId]);
$events = $eventsQuery->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Alert Details';
$breadcrumb = [['Home','home'],['Alerts','alerts'],['Alert Details','']];
include 'inc/links.php';
include 'inc/header.php';
$e = fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$display = fn($value) => ($value === null || $value === '') ? '—' : $e($value);
$dateTime = fn($value) => $value ? date('d M Y H:i', strtotime($value)) : '—';
$dateOnly = fn($value) => $value ? date('d M Y', strtotime($value)) : '—';
$priorityClass = ['critical'=>'danger','high'=>'warning','medium'=>'info','low'=>'default'][$alert['alert_level']] ?? 'default';
?>
<div class="inner-wrapper">
<?php include 'inc/sidebar.php'; ?>
<section role="main" class="content-body">
<?php include 'inc/inner-header.php'; ?>

<div class="row">
  <div class="col-lg-12">
    <section class="panel">
      <header class="panel-heading">
        <div class="panel-actions"><a href="alerts" class="btn btn-sm btn-default"><i class="fa fa-arrow-left"></i> Back to Alerts</a></div>
        <h2 class="panel-title"><i class="fa fa-exclamation-triangle"></i> Alert #<?= (int)$alert['alert_id'] ?>
          <span class="label label-<?= $priorityClass ?>"><?= $e(strtoupper($alert['alert_level'])) ?></span>
          <span class="label label-<?= $alert['status']==='closed'?'default':($alert['status']==='open'?'danger':'primary') ?>"><?= $e(ucfirst($alert['status'])) ?></span>
        </h2>
      </header>
      <div class="panel-body">
        <div class="row">
          <div class="col-md-6">
            <h4>Mother and pregnancy</h4>
            <dl class="dl-horizontal">
              <dt>Mother</dt><dd><a href="mother_profile?id=<?= (int)$alert['mother_id'] ?>"><?= $e($alert['mother_name']) ?></a></dd>
              <dt>Phone</dt><dd><?= $display($alert['phone']) ?></dd>
              <dt>Location</dt><dd><?= $display(trim(($alert['district'] ?? '') . ' ' . ($alert['sector'] ?? ''))) ?></dd>
              <dt>Facility</dt><dd><?= $display($alert['facility_name']) ?></dd>
              <dt>Pregnancy</dt><dd><?= $alert['pregnancy_id'] ? 'G'.(int)$alert['gravida'].' P'.(int)$alert['parity'].' · '.ucfirst((string)$alert['pregnancy_status']) : 'Not linked' ?></dd>
              <dt>LMP / EDD</dt><dd><?= $dateOnly($alert['lmp']) ?> / <?= $dateOnly($alert['edd']) ?></dd>
            </dl>
          </div>
          <div class="col-md-6">
            <h4>Alert handling</h4>
            <dl class="dl-horizontal">
              <dt>Created</dt><dd><?= $dateTime($alert['created_at']) ?></dd>
              <dt>Assigned to</dt><dd><?= $display($alert['assigned_name']) ?></dd>
              <dt>Acknowledged</dt><dd><?= $dateTime($alert['acknowledged_at']) ?></dd>
              <dt>Escalated to</dt><dd><?= $display($alert['escalated_name']) ?></dd>
              <dt>Escalated at</dt><dd><?= $dateTime($alert['escalated_at']) ?></dd>
            </dl>
            <p><strong>Alert message</strong><br><?= nl2br($display($alert['alert_message'])) ?></p>
          </div>
        </div>
      </div>
    </section>
  </div>
</div>

<div class="row">
  <div class="col-lg-12">
    <section class="panel">
      <header class="panel-heading"><h2 class="panel-title"><i class="fa fa-file-text-o"></i> Symptom Report</h2></header>
      <div class="panel-body">
        <?php if ($alert['report_id']): ?>
        <div class="row">
          <div class="col-md-6">
            <dl class="dl-horizontal">
              <dt>Reference</dt><dd><?= $display($alert['reference_code']) ?></dd>
              <dt>Reported</dt><dd><?= $dateTime($alert['report_date']) ?></dd>
              <dt>Reported by</dt><dd><?= $display($alert['reporter_name']) ?></dd>
              <dt>Report status</dt><dd><?= $display($alert['report_status']) ?></dd>
              <dt>Severity</dt><dd><?= $display($alert['severity']) ?></dd>
              <dt>Pattern</dt><dd><?= $display($alert['symptom_pattern']) ?></dd>
              <dt>Onset</dt><dd><?= $dateTime($alert['onset_at']) ?></dd>
            </dl>
          </div>
          <div class="col-md-6">
            <dl class="dl-horizontal">
              <dt>Symptoms</dt><dd><?= $e(implode(', ', $symptoms) ?: 'No symptom details recorded') ?></dd>
              <dt>Getting worse</dt><dd><?= $alert['worsening'] ? 'Yes' : 'No' ?></dd>
              <dt>Sought care</dt><dd><?= $alert['already_sought_care'] ? 'Yes' : 'No' ?></dd>
              <dt>Temperature</dt><dd><?= $alert['reported_temperature'] !== null ? $e($alert['reported_temperature']).' °C' : '—' ?></dd>
              <dt>Blood pressure</dt><dd><?= $alert['reported_systolic'] || $alert['reported_diastolic'] ? $display($alert['reported_systolic']).' / '.$display($alert['reported_diastolic']).' mmHg' : '—' ?></dd>
            </dl>
          </div>
        </div>
        <div class="row">
          <div class="col-md-12"><strong>Additional notes</strong><p><?= nl2br($display($alert['additional_notes'])) ?></p></div>
        </div>
        <?php else: ?>
        <p class="text-muted">This alert has no linked symptom report.</p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<div class="row">
  <div class="col-lg-12">
    <section class="panel">
      <header class="panel-heading"><h2 class="panel-title"><i class="fa fa-stethoscope"></i> Review Summary</h2></header>
      <div class="panel-body">
        <?php if ($localizedSummary !== ''): ?>
          <p><?= nl2br($e($localizedSummary)) ?></p>
          <p class="text-muted">Review status: <?= $display($alert['review_status']) ?> · Generated <?= $dateTime($alert['generated_at']) ?> · <?= $display($alert['analysis_version']) ?></p>
          <?php if ($alert['review_note']): ?><p><strong>Reviewer note</strong><br><?= nl2br($e($alert['review_note'])) ?></p><?php endif; ?>
          <small class="text-muted">Structured intake summary for professional review; not a diagnosis.</small>
        <?php else: ?>
          <p class="text-muted">No structured review summary is available for this report.</p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<div class="row">
  <div class="col-lg-12">
    <section class="panel">
      <header class="panel-heading"><h2 class="panel-title"><i class="fa fa-history"></i> Alert History</h2></header>
      <div class="panel-body">
        <?php if ($events): ?>
        <div class="table-responsive"><table class="table table-bordered table-striped">
          <thead><tr><th>When</th><th>Event</th><th>By</th><th>From</th><th>To</th><th>Note</th></tr></thead>
          <tbody><?php foreach ($events as $event): ?><tr>
            <td><?= $dateTime($event['created_at']) ?></td><td><?= $e(ucfirst(str_replace('_',' ',$event['event_type']))) ?></td>
            <td><?= $display($event['actor_name']) ?></td><td><?= $display($event['from_name']) ?></td>
            <td><?= $display($event['to_name']) ?></td><td><?= $display($event['event_note']) ?></td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
        <?php else: ?><p class="text-muted">No alert history recorded.</p><?php endif; ?>
      </div>
    </section>
  </div>
</div>

</section>
</div>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
