<?php
include("inc/connect.php");
include("inc/auth.php");

if ((int)($_SESSION['log_role'] ?? 0) === 5) {
    header('Location: mother_portal');
    exit;
}

$uid=(int)$_SESSION['u_id']; $role=(int)$_SESSION['log_role']; $fid=(int)($_SESSION['facility_id']??0);
$motherScope = $role===3 ? "m.chw_id=$uid" : (in_array($role,[2,4],true) ? "m.facility_id=$fid" : '1=1');
$alertScope  = $role===3 ? "(a.assigned_to=$uid OR m.chw_id=$uid)" : ($role===2 ? "(a.assigned_to=$uid OR a.facility_id=$fid)" : ($role===4 ? "m.facility_id=$fid" : '1=1'));
$monthStart  = "DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')";

$summary = $db->query("SELECT
    (SELECT COUNT(*) FROM tbl_mothers m WHERE m.is_active=1 AND $motherScope) AS total_mothers,
    (SELECT COUNT(*) FROM tbl_pregnancies p JOIN tbl_mothers m ON m.mother_id=p.mother_id WHERE p.pregnancy_status='active' AND $motherScope) AS active_pregnancies,
    (SELECT COUNT(*) FROM tbl_alerts a JOIN tbl_mothers m ON m.mother_id=a.mother_id WHERE a.status IN ('open','acknowledged') AND $alertScope) AS open_alerts,
    (SELECT COUNT(*) FROM tbl_alerts a JOIN tbl_mothers m ON m.mother_id=a.mother_id WHERE a.alert_level='critical' AND a.status='open' AND $alertScope) AS critical_alerts,
    (SELECT COUNT(*) FROM tbl_referrals r JOIN tbl_mothers m ON m.mother_id=r.mother_id WHERE r.status='pending' AND $motherScope) AS pending_referrals,
    (SELECT COUNT(*) FROM tbl_anc_visits v JOIN tbl_mothers m ON m.mother_id=v.mother_id WHERE v.visit_date >= $monthStart AND v.visit_date < DATE_ADD($monthStart, INTERVAL 1 MONTH) AND $motherScope) AS anc_this_month,
    (SELECT ROUND(AVG(TIMESTAMPDIFF(MINUTE, a.created_at, a.acknowledged_at))) FROM tbl_alerts a JOIN tbl_mothers m ON m.mother_id=a.mother_id WHERE a.acknowledged_at IS NOT NULL AND a.created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY) AND $alertScope) AS avg_ack_minutes,
    (SELECT COUNT(CASE WHEN r.status='completed' THEN 1 END) FROM tbl_referrals r JOIN tbl_mothers m ON m.mother_id=r.mother_id WHERE r.referral_date >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY) AND $motherScope) AS referrals_completed,
    (SELECT COUNT(*) FROM tbl_referrals r JOIN tbl_mothers m ON m.mother_id=r.mother_id WHERE r.referral_date >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY) AND $motherScope) AS referrals_total")->fetch(PDO::FETCH_ASSOC);

$total_mothers          = $summary['total_mothers'];
$active_pregnancies     = $summary['active_pregnancies'];
$open_alerts            = $summary['open_alerts'];
$critical_alerts        = $summary['critical_alerts'];
$pending_referrals      = $summary['pending_referrals'];
$anc_this_month         = $summary['anc_this_month'];
$avg_ack_minutes        = $summary['avg_ack_minutes'];
$referral_completion    = [$summary['referrals_completed'], $summary['referrals_total']];
$referral_completion_rate = $referral_completion[1] ? round($referral_completion[0] * 100 / $referral_completion[1]) : 0;

$recent_alerts = $db->query("SELECT a.*, CONCAT(m.f_name,' ',m.l_name) AS mother_name FROM tbl_alerts a JOIN tbl_mothers m ON a.mother_id=m.mother_id WHERE $alertScope ORDER BY a.created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
$recent_anc    = $db->query("SELECT v.*, CONCAT(m.f_name,' ',m.l_name) AS mother_name FROM tbl_anc_visits v JOIN tbl_mothers m ON v.mother_id=m.mother_id WHERE $motherScope ORDER BY v.created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

// Chart data: alert levels breakdown
$alertLevels = $db->query("SELECT alert_level, COUNT(*) AS cnt FROM tbl_alerts a JOIN tbl_mothers m ON a.mother_id=m.mother_id WHERE $alertScope GROUP BY alert_level")->fetchAll(PDO::FETCH_KEY_PAIR);
$levelLabels = ['critical','high','medium','low'];
$levelCounts = array_map(fn($l) => (int)($alertLevels[$l] ?? 0), $levelLabels);

// Chart data: alerts by status
$alertStatuses = $db->query("SELECT status, COUNT(*) AS cnt FROM tbl_alerts a JOIN tbl_mothers m ON a.mother_id=m.mother_id WHERE $alertScope GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

// Chart data: alerts per month (last 6 months)
$alertsMonthly = $db->query("SELECT DATE_FORMAT(a.created_at,'%Y-%m') AS mo, COUNT(*) AS cnt FROM tbl_alerts a JOIN tbl_mothers m ON a.mother_id=m.mother_id WHERE $alertScope AND a.created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 6 MONTH) GROUP BY mo ORDER BY mo")->fetchAll(PDO::FETCH_KEY_PAIR);

// Chart data: ANC visits per month (last 6 months)
$ancMonthly = $db->query("SELECT DATE_FORMAT(v.visit_date,'%Y-%m') AS mo, COUNT(*) AS cnt FROM tbl_anc_visits v JOIN tbl_mothers m ON v.mother_id=m.mother_id WHERE $motherScope AND v.visit_date >= DATE_SUB(CURRENT_DATE, INTERVAL 6 MONTH) GROUP BY mo ORDER BY mo")->fetchAll(PDO::FETCH_KEY_PAIR);

// Build last 6 month labels
$months6 = [];
for ($i = 5; $i >= 0; $i--) $months6[] = date('Y-m', strtotime("-$i months"));
$alertsMonthlyData = array_map(fn($m) => (int)($alertsMonthly[$m] ?? 0), $months6);
$ancMonthlyData    = array_map(fn($m) => (int)($ancMonthly[$m]    ?? 0), $months6);
$months6Labels     = array_map(fn($m) => date('M Y', strtotime($m.'-01')), $months6);

$page_title = 'Dashboard';
include("inc/links.php");
include("inc/header.php");
?>
<div class="inner-wrapper">
	<?php include("inc/sidebar.php"); ?>

	<section role="main" class="content-body">
	<?php include("inc/inner-header.php"); ?>

		<div class="row">
			<div class="col-md-3 col-sm-6">
				<section class="panel panel-featured-left panel-featured-primary">
					<div class="panel-body">
						<div class="widget-summary">
							<div class="widget-summary-col widget-summary-col-icon">
								<div class="summary-icon bg-primary"><i class="fa fa-female"></i></div>
							</div>
							<div class="widget-summary-col">
								<div class="summary">
									<h4 class="title"><?=$t('Registered Mothers')?></h4>
									<div class="info"><strong class="amount"><?php echo $total_mothers; ?></strong></div>
								</div>
								<div class="footer"><a href="mothers" class="text-muted text-uppercase"><?=$t('View All')?> <i class="fa fa-arrow-right"></i></a></div>
							</div>
						</div>
					</div>
				</section>
			</div>
			<div class="col-md-3 col-sm-6">
				<section class="panel panel-featured-left panel-featured-secondary">
					<div class="panel-body">
						<div class="widget-summary">
							<div class="widget-summary-col widget-summary-col-icon">
								<div class="summary-icon bg-success"><i class="fa fa-heart"></i></div>
							</div>
							<div class="widget-summary-col">
								<div class="summary">
									<h4 class="title"><?=$t('Active Pregnancies')?></h4>
									<div class="info"><strong class="amount"><?php echo $active_pregnancies; ?></strong></div>
								</div>
								<div class="footer"><a href="pregnancies" class="text-muted text-uppercase"><?=$t('View All')?> <i class="fa fa-arrow-right"></i></a></div>
							</div>
						</div>
					</div>
				</section>
			</div>
			<div class="col-md-3 col-sm-6">
				<section class="panel panel-featured-left" style="border-left-color:#e74c3c">
					<div class="panel-body">
						<div class="widget-summary">
							<div class="widget-summary-col widget-summary-col-icon">
								<div class="summary-icon" style="background:#e74c3c"><i class="fa fa-bell"></i></div>
							</div>
							<div class="widget-summary-col">
								<div class="summary">
									<h4 class="title"><?=$t('Open Alerts')?></h4>
									<div class="info">
										<strong class="amount"><?php echo $open_alerts; ?></strong>
										<?php if ($critical_alerts > 0): ?>
										<span class="badge badge-danger"><?php echo $critical_alerts; ?> <?=$t('critical')?></span>
										<?php endif; ?>
									</div>
								</div>
								<div class="footer"><a href="alerts" class="text-muted text-uppercase"><?=$t('View All')?> <i class="fa fa-arrow-right"></i></a></div>
							</div>
						</div>
					</div>
				</section>
			</div>
			<div class="col-md-3 col-sm-6">
				<section class="panel panel-featured-left" style="border-left-color:#e67e22">
					<div class="panel-body">
						<div class="widget-summary">
							<div class="widget-summary-col widget-summary-col-icon">
								<div class="summary-icon" style="background:#e67e22"><i class="fa fa-ambulance"></i></div>
							</div>
							<div class="widget-summary-col">
								<div class="summary">
									<h4 class="title"><?=$t('Pending Referrals')?></h4>
									<div class="info"><strong class="amount"><?php echo $pending_referrals; ?></strong></div>
								</div>
								<div class="footer"><a href="referrals" class="text-muted text-uppercase"><?=$t('View All')?> <i class="fa fa-arrow-right"></i></a></div>
							</div>
						</div>
					</div>
				</section>
			</div>
		</div>

		<div class="row">
			<div class="col-md-6">
				<section class="panel">
					<div class="panel-body">
						<div class="row">
							<div class="col-xs-2">
								<div class="summary-icon bg-primary"><i class="fa fa-clock-o"></i></div>
							</div>
							<div class="col-xs-10">
								<h4 class="title"><?=$t('Average Alert Acknowledgement')?></h4>
								<div class="amount" style="font-size:26px;font-weight:700">
									<?php echo $avg_ack_minutes !== null ? (int)$avg_ack_minutes . ' ' . $t('min') : $t('No data yet'); ?>
								</div>
								<small class="text-muted"><?=$t('Acknowledged alerts in the last 30 days')?></small>
							</div>
						</div>
					</div>
				</section>
			</div>
			<div class="col-md-6">
				<section class="panel">
					<div class="panel-body">
						<div class="row">
							<div class="col-xs-2">
								<div class="summary-icon bg-success"><i class="fa fa-check-circle"></i></div>
							</div>
							<div class="col-xs-10">
								<h4 class="title"><?=$t('Referral Completion')?></h4>
								<div class="amount" style="font-size:26px;font-weight:700"><?php echo $referral_completion_rate; ?>%</div>
								<small class="text-muted"><?=$t('Of referrals created in the last 30 days')?></small>
							</div>
						</div>
					</div>
				</section>
			</div>
		</div>

		<!-- Charts Row -->
		<div class="row" style="margin-top:10px;">

			<!-- Alert Levels Donut -->
			<div class="col-md-4">
				<section class="panel">
					<header class="panel-heading">
						<h2 class="panel-title"><i class="fa fa-pie-chart text-danger"></i> Alert Levels Breakdown</h2>
					</header>
					<div class="panel-body" style="position:relative;height:260px;">
						<canvas id="chartAlertLevels"></canvas>
					</div>
				</section>
			</div>

			<!-- Alert Status Donut -->
			<div class="col-md-4">
				<section class="panel">
					<header class="panel-heading">
						<h2 class="panel-title"><i class="fa fa-pie-chart text-warning"></i> Alert Status Overview</h2>
					</header>
					<div class="panel-body" style="position:relative;height:260px;">
						<canvas id="chartAlertStatus"></canvas>
					</div>
				</section>
			</div>

			<!-- Alerts vs ANC Monthly Bar -->
			<div class="col-md-4">
				<section class="panel">
					<header class="panel-heading">
						<h2 class="panel-title"><i class="fa fa-bar-chart text-primary"></i> Alerts vs ANC (6 Months)</h2>
					</header>
					<div class="panel-body" style="position:relative;height:260px;">
						<canvas id="chartMonthly"></canvas>
					</div>
				</section>
			</div>

		</div>

	</section>
</div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function(){
    var levelLabels = <?= json_encode(array_map('ucfirst', $levelLabels)) ?>;
    var levelData   = <?= json_encode($levelCounts) ?>;
    var levelColors = ['#e74c3c','#e67e22','#f1c40f','#3498db'];

    new Chart(document.getElementById('chartAlertLevels'), {
        type: 'doughnut',
        data: { labels: levelLabels, datasets: [{ data: levelData, backgroundColor: levelColors, borderWidth: 2 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { font: { size: 12 } } } } }
    });

    var statusLabels = <?= json_encode(array_map('ucfirst', array_keys($alertStatuses))) ?>;
    var statusData   = <?= json_encode(array_values($alertStatuses)) ?>;
    var statusColors = ['#e74c3c','#f39c12','#27ae60','#95a5a6','#8e44ad'];

    new Chart(document.getElementById('chartAlertStatus'), {
        type: 'doughnut',
        data: { labels: statusLabels, datasets: [{ data: statusData, backgroundColor: statusColors.slice(0, statusLabels.length), borderWidth: 2 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { font: { size: 12 } } } } }
    });

    var monthLabels   = <?= json_encode($months6Labels) ?>;
    var alertsMonData = <?= json_encode($alertsMonthlyData) ?>;
    var ancMonData    = <?= json_encode($ancMonthlyData) ?>;

    new Chart(document.getElementById('chartMonthly'), {
        type: 'bar',
        data: {
            labels: monthLabels,
            datasets: [
                { label: 'Alerts', data: alertsMonData, backgroundColor: 'rgba(231,76,60,0.75)', borderRadius: 4 },
                { label: 'ANC Visits', data: ancMonData, backgroundColor: 'rgba(20,125,120,0.75)', borderRadius: 4 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { font: { size: 12 } } } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
})();
</script>

<?php include("inc/footer.php"); ?>
<?php include("inc/scripts.php"); ?>
