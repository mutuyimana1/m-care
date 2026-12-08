<?php
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if ((int)($_SESSION['log_role'] ?? 0) !== 5) { http_response_code(403); echo json_encode(['error' => 'Unauthorized']); exit; }
$q = $db->prepare('SELECT u.mother_id FROM tbl_users u JOIN tbl_mothers m ON m.mother_id=u.mother_id WHERE u.u_id=? AND u.is_active=1 AND m.is_active=1');
$q->execute([(int)$_SESSION['u_id']]);
$row = $q->fetch(PDO::FETCH_ASSOC);
if (!$row) { http_response_code(403); echo json_encode(['error' => 'No profile']); exit; }
$mid = (int)$row['mother_id'];

// ANC vitals
$ancQ = $db->prepare('SELECT visit_date,weight,bp_systolic,bp_diastolic FROM tbl_anc_visits WHERE mother_id=? ORDER BY visit_date ASC LIMIT 8');
$ancQ->execute([$mid]);
$anc = $ancQ->fetchAll(PDO::FETCH_ASSOC);

// Symptom reports last 6 months
$symQ = $db->prepare("SELECT DATE_FORMAT(report_date,'%Y-%m') AS mo, COUNT(*) AS cnt FROM tbl_symptom_reports WHERE mother_id=? AND report_date>=DATE_SUB(NOW(),INTERVAL 6 MONTH) GROUP BY mo ORDER BY mo ASC");
$symQ->execute([$mid]);
$symMap = [];
foreach ($symQ->fetchAll(PDO::FETCH_ASSOC) as $r) $symMap[$r['mo']] = (int)$r['cnt'];
$symLabels = []; $symCounts = [];
for ($i = 5; $i >= 0; $i--) { $mo = date('Y-m', strtotime("-$i months")); $symLabels[] = date('M Y', strtotime($mo.'-01')); $symCounts[] = $symMap[$mo] ?? 0; }

// Nutrition check-ins
$nutQ = $db->prepare('SELECT checkin_date,meals_per_day,has_eaten,fruit_vegetable FROM tbl_nutrition_checkins WHERE mother_id=? ORDER BY checkin_date DESC LIMIT 8');
$nutQ->execute([$mid]);
$nut = array_reverse($nutQ->fetchAll(PDO::FETCH_ASSOC));

echo json_encode([
    'anc'  => $anc,
    'sym'  => ['labels' => $symLabels, 'counts' => $symCounts],
    'nut'  => $nut,
], JSON_UNESCAPED_UNICODE);
