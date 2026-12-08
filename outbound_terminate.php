<?php
declare(strict_types=1);
require_once __DIR__.'/inc/connect.php';
require_once __DIR__.'/inc/auth.php';
require_once __DIR__.'/inc/vonage_voice.php';

if (!in_array((int)$_SESSION['log_role'], [1,2,3], true)) { http_response_code(403); exit('Not authorized.'); }
$role = (int)$_SESSION['log_role'];
$user = (int)$_SESSION['u_id'];
$facility = (int)($_SESSION['facility_id'] ?? 0);

$scope = ''; $args = [];
if ($role === 2) { $scope = ' AND m.facility_id=?'; $args[] = $facility; }
elseif ($role === 3) { $scope = ' AND m.chw_id=?'; $args[] = $user; }

$error = ''; $activeCalls = [];
try {
    $q = $db->prepare("SELECT c.call_id, c.vonage_uuid, c.status, c.language, c.ivr_script_key,
        c.started_at, c.created_at, m.mother_id, m.f_name, m.l_name, m.phone
        FROM mcare_outbound_calls c
        JOIN tbl_mothers m ON m.mother_id = c.mother_id
        WHERE c.status IN ('pending','initiating','ringing','answered','in_progress')
        AND c.purpose = 'vonage_ivr'
        $scope
        ORDER BY c.call_id DESC");
    $q->execute($args);
    $activeCalls = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $ex) {
    $error = 'Could not load active calls. Apply migrations/019_vonage_voice_calls.sql if not done.';
    error_log('outbound_terminate: ' . $ex->getMessage());
}

// Handle terminate POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['call_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    $callId = (int)($_POST['call_id'] ?? 0);
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($_POST['_csrf'] ?? ''))) {
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token.']); exit;
    }

    try {
        $db->beginTransaction();
        $q = $db->prepare("SELECT c.call_id, c.vonage_uuid, c.status, c.mother_id
            FROM mcare_outbound_calls c
            JOIN tbl_mothers m ON m.mother_id = c.mother_id
            WHERE c.call_id = ? AND c.status IN ('pending','initiating','ringing','answered','in_progress')
            $scope FOR UPDATE");
        $args2 = array_merge([$callId], $args);
        $q->execute($args2);
        $call = $q->fetch(PDO::FETCH_ASSOC);

        if (!$call) { $db->rollBack(); echo json_encode(['ok' => false, 'error' => 'Active call not found in your scope.']); exit; }

        $db->prepare("UPDATE mcare_outbound_calls SET status='cancelled', ended_at=CURRENT_TIMESTAMP, failure_reason='Terminated by staff' WHERE call_id=?")->execute([$callId]);
        $db->prepare("INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,'terminated','Call terminated by authorized staff')")->execute([$callId]);
        $db->commit();

        // Ask Vonage to hang up if we have a UUID
        $vonageMsg = '';
        if (!empty($call['vonage_uuid'])) {
            try {
                $config = mcare_vonage_config();
                $resp = mcare_vonage_request($config, 'PUT', 'calls/' . $call['vonage_uuid'], ['action' => 'hangup']);
                $vonageMsg = $resp['http_status'] < 300 ? ' Vonage hangup sent.' : ' Vonage returned HTTP ' . $resp['http_status'] . '.';
            } catch (Throwable $ve) {
                $vonageMsg = ' Vonage hangup failed: ' . $ve->getMessage();
            }
        }

        echo json_encode(['ok' => true, 'message' => 'Call #' . $callId . ' terminated.' . $vonageMsg]);
    } catch (Throwable $ex) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('outbound_terminate POST: ' . $ex->getMessage());
        echo json_encode(['ok' => false, 'error' => 'Terminate failed: ' . $ex->getMessage()]);
    }
    exit;
}

$page_title = 'Terminate Active Calls';
$breadcrumb = [['Home','home'],['Outbound Calling','outbound_calls'],['Terminate Active Calls','']];
include 'inc/links.php'; include 'inc/header.php';
$e = static fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8');
?>
<div class="inner-wrapper"><?php include 'inc/sidebar.php'; ?><section role="main" class="content-body">
<?php include 'inc/inner-header.php'; ?>

<?php if ($error): ?>
<div class="alert alert-warning"><?= $e($error) ?></div>
<?php else: ?>

<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <h2 class="panel-title"><i class="fa fa-phone-square text-danger"></i> Terminate Active Calls
                    <small class="text-muted">— <?= count($activeCalls) ?> call(s) currently active</small>
                </h2>
            </header>
            <div class="panel-body">
                <p id="terminate-result" aria-live="polite" style="min-height:1.4em"></p>
                <?php if (!$activeCalls): ?>
                <div class="alert alert-info"><i class="fa fa-info-circle"></i> No active calls right now.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped mb-none" id="datatable-default">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Woman</th>
                                <th>Phone</th>
                                <th>Script &amp; Language</th>
                                <th>Status</th>
                                <th>Started</th>
                                <th>Vonage UUID</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($activeCalls as $c):
                            $st = strtolower($c['status']);
                            $lc = in_array($st, ['answered','in_progress'], true) ? 'success' : 'warning';
                            $startTime = $c['started_at'] ?: $c['created_at'];
                        ?>
                            <tr id="row-<?= (int)$c['call_id'] ?>">
                                <td><span class="label label-default">#<?= (int)$c['call_id'] ?></span></td>
                                <td><a href="mother_profile?id=<?= (int)$c['mother_id'] ?>"><?= $e($c['f_name'] . ' ' . $c['l_name']) ?></a></td>
                                <td><?= $e($c['phone']) ?></td>
                                <td><?= $e(ucwords(str_replace('_', ' ', $c['ivr_script_key']))) ?>
                                    <span class="label label-info"><?= $e(strtoupper($c['language'])) ?></span></td>
                                <td><span class="label label-<?= $lc ?>"><?= $e(ucwords(str_replace('_', ' ', $c['status']))) ?></span></td>
                                <td><?= $e($startTime ? date('d M Y, H:i', strtotime((string)$startTime)) : '—') ?></td>
                                <td><small class="text-muted"><?= $e($c['vonage_uuid'] ?: 'Not yet assigned') ?></small></td>
                                <td>
                                    <button type="button"
                                        class="btn btn-danger btn-sm terminate-btn"
                                        data-call="<?= (int)$c['call_id'] ?>"
                                        data-name="<?= $e($c['f_name'] . ' ' . $c['l_name']) ?>">
                                        <i class="fa fa-phone-square"></i> Terminate
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<?php endif; ?>

<script>
document.addEventListener('click', async event => {
    const btn = event.target.closest('.terminate-btn');
    if (!btn) return;
    const callId = btn.dataset.call;
    const name   = btn.dataset.name;
    if (!confirm('Terminate the active call with ' + name + '?\n\nThis will hang up the Vonage call immediately.')) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Terminating…';
    const result = document.getElementById('terminate-result');
    try {
        const res  = await fetch('outbound_terminate.php', {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: new URLSearchParams({_csrf: <?= json_encode($_SESSION['csrf_token']) ?>, call_id: callId})
        });
        const body = await res.json();
        if (!body.ok) throw new Error(body.error || 'Terminate failed.');
        result.innerHTML = '<div class="alert alert-success"><i class="fa fa-check"></i> ' + body.message + '</div>';
        const row = document.getElementById('row-' + callId);
        if (row) row.remove();
        const tbody = document.querySelector('#datatable-default tbody');
        if (tbody && !tbody.querySelector('tr')) {
            tbody.closest('.table-responsive').innerHTML = '<div class="alert alert-info"><i class="fa fa-info-circle"></i> No active calls right now.</div>';
        }
    } catch (err) {
        result.innerHTML = '<div class="alert alert-danger"><i class="fa fa-times"></i> ' + err.message + '</div>';
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-phone-square"></i> Terminate';
    }
});
// Auto-refresh every 15 s if there are active calls
<?php if ($activeCalls): ?>
setTimeout(() => location.reload(), 15000);
<?php endif; ?>
</script>

</section></div>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
