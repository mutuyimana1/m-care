<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/maternal_intelligence.php';

if (!in_array((int)$_SESSION['log_role'], [1, 2, 3, 4], true)) {
    http_response_code(403); exit('Not authorized.');
}

$role     = (int)$_SESSION['log_role'];
$uid      = (int)$_SESSION['u_id'];
$facility = (int)($_SESSION['facility_id'] ?? 0);
$e        = static fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');

if ($role === 3)     { $scope = '(a.assigned_to=? OR m.chw_id=?)'; $params = [$uid, $uid]; }
elseif ($role === 2) { $scope = '(a.assigned_to=? OR a.facility_id=?)'; $params = [$uid, $facility]; }
elseif ($role === 4) { $scope = 'm.facility_id=?'; $params = [$facility]; }
else                 { $scope = '1=1'; $params = []; }

$alerts = [];
$alertCounts = ['total_count' => 0, 'critical_count' => 0, 'high_count' => 0, 'escalated_count' => 0];

$sql = "SELECT a.alert_id,a.report_id,a.alert_level,a.alert_message,a.status,a.created_at,
        m.mother_id,m.f_name,m.l_name,m.phone,m.chw_id,
        r.symptoms_json,r.severity,r.additional_notes,r.reported_temperature,r.reported_systolic,r.reported_diastolic,r.reference_code,
        ra.summary_text,ra.review_status analysis_review_status,
        p.pregnancy_id,p.lmp,p.edd,p.dating_source,p.dating_confidence,p.pregnancy_status
        FROM tbl_alerts a JOIN tbl_mothers m ON m.mother_id=a.mother_id
        LEFT JOIN tbl_symptom_reports r ON r.report_id=a.report_id
        LEFT JOIN tbl_report_analyses ra ON ra.report_id=r.report_id
        LEFT JOIN tbl_pregnancies p ON p.pregnancy_id=a.pregnancy_id
        WHERE a.status IN ('open','acknowledged','escalated') AND $scope
        ORDER BY CASE a.alert_level WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END,a.created_at DESC LIMIT 100";
$q = $db->prepare($sql); $q->execute($params); $alerts = $q->fetchAll(PDO::FETCH_ASSOC);

$cq = $db->prepare("SELECT COUNT(*) total_count,COALESCE(SUM(CASE WHEN a.alert_level='critical' THEN 1 ELSE 0 END),0) critical_count,COALESCE(SUM(CASE WHEN a.alert_level='high' THEN 1 ELSE 0 END),0) high_count,COALESCE(SUM(CASE WHEN a.status='escalated' THEN 1 ELSE 0 END),0) escalated_count FROM tbl_alerts a JOIN tbl_mothers m ON m.mother_id=a.mother_id WHERE a.status IN ('open','acknowledged','escalated') AND $scope");
$cq->execute($params); $alertCounts = $cq->fetch(PDO::FETCH_ASSOC) ?: $alertCounts;

$totalAlerts    = (int)($alertCounts['total_count']    ?? 0);
$criticalCount  = (int)($alertCounts['critical_count'] ?? 0);
$highCount      = (int)($alertCounts['high_count']     ?? 0);
$escalatedCount = (int)($alertCounts['escalated_count']?? 0);

/* Pre-fetch per-alert detail data */
$detailData = [];
foreach ($alerts as $a) {
    $history = null; $latestAnc = null; $symptomNames = []; $alertEvents = [];

    $evQ = $db->prepare('SELECT event_type,to_user_id,event_note,created_at FROM tbl_alert_events WHERE alert_id=? ORDER BY created_at DESC,alert_event_id DESC LIMIT 10');
    $evQ->execute([(int)$a['alert_id']]); $alertEvents = $evQ->fetchAll(PDO::FETCH_ASSOC);

    if ($a['pregnancy_id']) {
        $h = $db->prepare('SELECT * FROM tbl_maternal_history WHERE pregnancy_id=? ORDER BY created_at DESC LIMIT 1');
        $h->execute([(int)$a['pregnancy_id']]); $history = $h->fetch(PDO::FETCH_ASSOC) ?: null;
        $v = $db->prepare('SELECT visit_date,bp_systolic,bp_diastolic,weight,temperature_c FROM tbl_anc_visits WHERE pregnancy_id=? ORDER BY visit_date DESC,anc_id DESC LIMIT 1');
        $v->execute([(int)$a['pregnancy_id']]); $latestAnc = $v->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $pregnancy = $a['pregnancy_id'] ? ['edd' => $a['edd'], 'lmp' => $a['lmp'], 'dating_source' => $a['dating_source'], 'dating_confidence' => $a['dating_confidence']] : [];
    $summary = $a['pregnancy_id']
        ? mcare_maternal_summary($pregnancy, $history, $latestAnc)
        : ['gestational_age_weeks' => null, 'trimester' => null, 'dating_source' => 'unknown', 'dating_confidence' => 'unknown', 'estimated_due_date' => null, 'historical_risk_factors' => [], 'latest_anc' => null, 'information_gaps' => ['No pregnancy episode linked.'], 'clinical_interpretation' => 'Not provided.'];

    $ids = array_values(array_filter(array_map('intval', json_decode((string)$a['symptoms_json'], true) ?: [])));
    if ($ids) {
        $s = $db->prepare('SELECT symptom_name FROM tbl_symptoms WHERE symptom_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $s->execute($ids); $symptomNames = $s->fetchAll(PDO::FETCH_COLUMN);
    }

    $detailData[(int)$a['alert_id']] = compact('summary', 'latestAnc', 'symptomNames', 'alertEvents');
}

$page_title = 'Maternal Intelligence Review';
$breadcrumb = [['Home', 'home'], [$page_title, '']];
include 'inc/links.php'; include 'inc/header.php';
?>
<div class="inner-wrapper">
<?php include 'inc/sidebar.php'; ?>
<section role="main" class="content-body">
<?php include 'inc/inner-header.php'; ?>

<!-- Stat widgets -->
<div class="row">
    <div class="col-sm-3">
        <section class="panel panel-featured-left panel-featured-primary">
            <div class="panel-body"><div class="widget-summary">
                <div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-primary"><i class="fa fa-bell"></i></div></div>
                <div class="widget-summary-col"><div class="summary"><h4 class="title">Active alerts</h4><div class="info"><strong class="amount"><?= $totalAlerts ?></strong></div></div></div>
            </div></div>
        </section>
    </div>
    <div class="col-sm-3">
        <section class="panel panel-featured-left" style="border-left-color:#e74c3c">
            <div class="panel-body"><div class="widget-summary">
                <div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#fff0ef;color:#b44c4c"><i class="fa fa-exclamation-circle"></i></div></div>
                <div class="widget-summary-col"><div class="summary"><h4 class="title">Critical</h4><div class="info"><strong class="amount"><?= $criticalCount ?></strong></div></div></div>
            </div></div>
        </section>
    </div>
    <div class="col-sm-3">
        <section class="panel panel-featured-left" style="border-left-color:#e67e22">
            <div class="panel-body"><div class="widget-summary">
                <div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon" style="background:#fff3df;color:#a16b19"><i class="fa fa-arrow-up"></i></div></div>
                <div class="widget-summary-col"><div class="summary"><h4 class="title">High priority</h4><div class="info"><strong class="amount"><?= $highCount ?></strong></div></div></div>
            </div></div>
        </section>
    </div>
    <div class="col-sm-3">
        <section class="panel panel-featured-left panel-featured-secondary">
            <div class="panel-body"><div class="widget-summary">
                <div class="widget-summary-col widget-summary-col-icon"><div class="summary-icon bg-success"><i class="fa fa-share-alt"></i></div></div>
                <div class="widget-summary-col"><div class="summary"><h4 class="title">Escalated</h4><div class="info"><strong class="amount"><?= $escalatedCount ?></strong></div></div></div>
            </div></div>
        </section>
    </div>
</div>

<!-- Main table panel -->
<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-bell"></i> Active maternal alerts <small class="text-muted">Click a row to expand report, pregnancy, and gap details</small></h2>
            </header>
            <?php if (!$alerts): ?>
            <div class="panel-body text-center" style="padding:48px 24px">
                <i class="fa fa-check-circle fa-3x text-success" style="margin-bottom:14px;display:block"></i>
                <h4>No active alerts</h4>
                <p class="text-muted">There are no open maternal alerts in your assigned scope.</p>
            </div>
            <?php else: ?>
            <div class="panel-body" style="padding-top:0">
                <table class="table table-bordered table-striped mb-none" id="datatable-default">
                    <thead>
                        <tr>
                            <th style="width:30px"></th>
                            <th>Alert</th>
                            <th>Mother</th>
                            <th>Symptoms</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Gestation</th>
                            <th>Due date</th>
                            <th>Reported</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($alerts as $a):
                        $aid     = (int)$a['alert_id'];
                        $detail  = $detailData[$aid];
                        $summary = $detail['summary'];
                        $latestAnc    = $detail['latestAnc'];
                        $symptomNames = $detail['symptomNames'];
                        $alertEvents  = $detail['alertEvents'];

                        $levelBadge = match($a['alert_level']) {
                            'critical' => 'danger', 'high' => 'warning', 'medium' => 'info', default => 'default'
                        };
                        $statusBadge = match($a['status']) {
                            'open' => 'primary', 'acknowledged' => 'warning', 'escalated' => 'danger', default => 'default'
                        };
                    ?>
                    <tr class="intel-main-row" data-alert="<?= $aid ?>">
                        <td class="text-center" style="vertical-align:middle">
                            <button class="btn btn-xs btn-default intel-expand-btn" data-alert="<?= $aid ?>" title="Expand details">
                                <i class="fa fa-plus"></i>
                            </button>
                        </td>
                        <td><span class="label label-default">#<?= $aid ?></span><br><small class="text-muted"><?= $e($a['reference_code'] ?: '—') ?></small></td>
                        <td>
                            <a href="mother_profile?id=<?= (int)$a['mother_id'] ?>"><?= $e($a['f_name'] . ' ' . $a['l_name']) ?></a><br>
                            <small class="text-muted"><?= $e($a['phone'] ?? '') ?></small>
                        </td>
                        <td>
                            <?php if ($symptomNames): ?>
                                <?php foreach ($symptomNames as $sn): ?>
                                    <span class="label label-default" style="margin:1px 2px;display:inline-block;white-space:normal"><?= $e($sn) ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="label label-<?= $e($levelBadge) ?>"><?= $e(ucfirst($a['alert_level'])) ?></span></td>
                        <td><span class="label label-<?= $e($statusBadge) ?>"><?= $e(ucfirst($a['status'])) ?></span></td>
                        <td>
                            <?php if ($summary['gestational_age_weeks'] !== null): ?>
                                <strong><?= (int)$summary['gestational_age_weeks'] ?></strong> wks
                                <small class="text-muted">T<?= (int)$summary['trimester'] ?></small>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $e($summary['estimated_due_date'] ?: '—') ?></td>
                        <td>
                            <?= $e(date('d M Y', strtotime((string)$a['created_at']))) ?><br>
                            <small class="text-muted"><?= $e(date('H:i', strtotime((string)$a['created_at']))) ?></small>
                        </td>
                        <td>
                            <a href="mother_profile?id=<?= (int)$a['mother_id'] ?>" class="btn btn-xs btn-primary"><i class="fa fa-user-o"></i> Profile</a>
                            <a href="alerts?id=<?= $aid ?>" class="btn btn-xs btn-default"><i class="fa fa-external-link"></i> Alert</a>
                        </td>
                    </tr>
                    <!-- Expandable detail row -->
                    <template class="intel-detail-template" id="intel-detail-<?= $aid ?>">
                        <div style="background:#f9f9f9;padding:18px 24px">
                            <div class="row">
                                <!-- Report detail -->
                                <div class="col-md-4">
                                    <h6 class="text-semibold"><i class="fa fa-file-text-o text-primary"></i> Submitted report</h6>
                                    <table class="table table-condensed table-bordered" style="background:#fff">
                                        <tbody>
                                            <?php if ($a['severity']): ?>
                                            <tr><th style="width:40%">Severity</th><td><?= $e(ucfirst($a['severity'])) ?></td></tr>
                                            <?php endif; ?>
                                            <?php if ($a['reported_temperature'] !== null || $a['reported_systolic'] !== null): ?>
                                            <tr>
                                                <th>Readings</th>
                                                <td>
                                                    <?php if ($a['reported_temperature'] !== null): ?>Temp <?= $e($a['reported_temperature']) ?> °C<?php endif; ?>
                                                    <?php if ($a['reported_systolic'] !== null): ?><?= $a['reported_temperature'] !== null ? ' · ' : '' ?>BP <?= $e(($a['reported_systolic'] ?? '—') . '/' . ($a['reported_diastolic'] ?? '—')) ?><?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                            <?php if ($a['alert_message']): ?>
                                            <tr><th>Alert note</th><td><?= nl2br($e($a['alert_message'])) ?></td></tr>
                                            <?php endif; ?>
                                            <?php if ($a['additional_notes']): ?>
                                            <tr><th>Mother's notes</th><td><?= nl2br($e($a['additional_notes'])) ?></td></tr>
                                            <?php endif; ?>
                                            <?php if (!empty($a['summary_text'])): ?>
                                            <tr>
                                                <th>Intake summary</th>
                                                <td>
                                                    <?= nl2br($e($a['summary_text'])) ?>
                                                    <br><small class="text-muted">Review status: <?= $e(ucfirst((string)$a['analysis_review_status'])) ?> · Not a diagnosis.</small>
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <!-- Pregnancy & ANC -->
                                <div class="col-md-4">
                                    <h6 class="text-semibold"><i class="fa fa-heart-o text-danger"></i> Pregnancy &amp; ANC</h6>
                                    <table class="table table-condensed table-bordered" style="background:#fff">
                                        <tbody>
                                            <tr>
                                                <th style="width:40%">Gestational age</th>
                                                <td>
                                                    <?php if ($summary['gestational_age_weeks'] !== null): ?>
                                                        <strong><?= (int)$summary['gestational_age_weeks'] ?> weeks</strong> · Trimester <?= (int)$summary['trimester'] ?>
                                                    <?php else: ?><span class="text-muted">Cannot estimate</span><?php endif; ?>
                                                </td>
                                            </tr>
                                            <tr><th>Due date</th><td><?= $e($summary['estimated_due_date'] ?: 'Not recorded') ?></td></tr>
                                            <tr><th>Dating</th><td><?= $e(ucwords(str_replace('_', ' ', $summary['dating_source']))) ?> · <?= $e(ucfirst($summary['dating_confidence'])) ?> confidence</td></tr>
                                            <?php if ($latestAnc): ?>
                                            <tr>
                                                <th>Latest ANC</th>
                                                <td><?= $e($latestAnc['visit_date']) ?><br>
                                                    <small>BP <?= $e(($latestAnc['bp_systolic'] ?? '—') . '/' . ($latestAnc['bp_diastolic'] ?? '—')) ?> · Temp <?= $e($latestAnc['temperature_c'] ?? '—') ?> °C</small>
                                                </td>
                                            </tr>
                                            <?php else: ?>
                                            <tr><th>Latest ANC</th><td class="text-muted">No ANC visit recorded</td></tr>
                                            <?php endif; ?>
                                            <?php if ($summary['historical_risk_factors']): ?>
                                            <tr>
                                                <th>Risk history</th>
                                                <td><?php foreach ($summary['historical_risk_factors'] as $f): ?><span class="label label-warning" style="margin:1px"><?= $e(ucwords(str_replace('_', ' ', $f))) ?></span><?php endforeach; ?></td>
                                            </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <!-- Gaps & response history -->
                                <div class="col-md-4">
                                    <h6 class="text-semibold"><i class="fa fa-exclamation-circle text-warning"></i> Information gaps</h6>
                                    <ul class="list-unstyled" style="font-size:12px;margin-bottom:10px">
                                        <?php foreach ($summary['information_gaps'] as $gap): ?>
                                            <li style="padding:3px 0;border-bottom:1px solid #eee"><i class="fa fa-angle-right text-muted"></i> <?= $e($gap) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <?php if ($alertEvents): ?>
                                    <h6 class="text-semibold"><i class="fa fa-history text-muted"></i> Response history</h6>
                                    <table class="table table-condensed table-bordered" style="background:#fff;font-size:11px">
                                        <thead><tr><th>Time</th><th>Event</th><th>Note</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($alertEvents as $ev): ?>
                                            <tr>
                                                <td><?= $e(date('d M, H:i', strtotime((string)$ev['created_at']))) ?></td>
                                                <td><?= $e(ucfirst($ev['event_type'])) ?><?= $ev['to_user_id'] ? ' <small>(#' . (int)$ev['to_user_id'] . ')</small>' : '' ?></td>
                                                <td><?= $e($ev['event_note'] ?? '') ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    <?php endif; ?>
                                    <p class="text-muted" style="font-size:11px;margin-top:6px"><i class="fa fa-info-circle"></i> <?= $e($summary['clinical_interpretation']) ?></p>
                                </div>
                            </div>
                        </div>
                    </template>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<script>
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.intel-expand-btn');
    if (!btn) return;
    const table = $('#datatable-default').DataTable();
    const row = table.row(btn.closest('tr'));
    const template = document.getElementById('intel-detail-' + btn.dataset.alert);
    const icon = btn.querySelector('i');
    if (!template) return;
    const open = row.child.isShown();
    if (open) row.child.hide();
    else row.child(template.innerHTML).show();
    icon.className = open ? 'fa fa-plus' : 'fa fa-minus';
});
</script>

</section>
</div>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
