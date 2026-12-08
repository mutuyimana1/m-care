<?php
include("inc/connect.php");
include("inc/auth.php");

$msg = ''; $err = '';

// Delete pregnancy
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if ((int)$_SESSION['log_role'] !== 1) { http_response_code(403); exit('Not authorized.'); }
    $pid = (int)$_POST['pregnancy_id'];
    try {
        $db->beginTransaction();
        $db->prepare('DELETE FROM tbl_pregnancy_delivery_history WHERE pregnancy_id=?')->execute([$pid]);
        $db->prepare('DELETE FROM tbl_anc_visits WHERE pregnancy_id=?')->execute([$pid]);
        $db->prepare('DELETE FROM tbl_pregnancies WHERE pregnancy_id=?')->execute([$pid]);
        audit_log($db, $_SESSION['u_id'], 'DELETE_PREGNANCY', 'tbl_pregnancies', $pid);
        $db->commit();
        $msg = 'Pregnancy record deleted.';
    } catch (Throwable $ex) {
        $db->rollBack();
        $err = 'Could not delete — record may have linked data.';
        error_log($ex->getMessage());
    }
}

// Update status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    if (!in_array((int)$_SESSION['log_role'], [1,2], true)) { http_response_code(403); exit('Not authorized.'); }
    if (!in_array($_POST['pregnancy_status'] ?? '', ['active','delivered','lost'], true)) { http_response_code(400); exit('Invalid status.'); }
    $scope = (int)$_SESSION['log_role'] === 2 ? ' AND mother_id IN (SELECT mother_id FROM tbl_mothers WHERE facility_id=?)' : '';
    $params = [$_POST['pregnancy_status'], (int)$_POST['pregnancy_id']];
    if ($scope) $params[] = (int)($_SESSION['facility_id'] ?? 0);
    $db->prepare("UPDATE tbl_pregnancies SET pregnancy_status=? WHERE pregnancy_id=?$scope")->execute($params);
    $msg = "Pregnancy status updated.";
}

$mother_filter = isset($_GET['mother_id']) ? (int)$_GET['mother_id'] : null;
$filters = [];
if ($mother_filter) $filters[] = "p.mother_id=$mother_filter";
if ((int)$_SESSION['log_role'] === 3) $filters[] = "m.chw_id=" . (int)$_SESSION['u_id'];
if (in_array((int)$_SESSION['log_role'], [2,4], true)) $filters[] = "m.facility_id=" . (int)($_SESSION['facility_id'] ?? 0);
$where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';

$pregnancies = $db->query("SELECT p.*, CONCAT(m.f_name,' ',m.l_name) AS mother_name, m.phone,
    CONCAT(u.f_name,' ',u.l_name) AS confirmed_by_name,
    DATEDIFF(COALESCE(p.edd, CURRENT_DATE), CURRENT_DATE) AS days_to_edd,
    FLOOR((CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp) WHEN p.ultrasound_edd IS NOT NULL THEN 280-DATEDIFF(p.ultrasound_edd, CURRENT_DATE) ELSE NULL END)/7) AS current_ga_weeks
    FROM tbl_pregnancies p
    JOIN tbl_mothers m ON p.mother_id=m.mother_id
    LEFT JOIN tbl_users u ON p.confirmed_by=u.u_id
    $where ORDER BY p.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Pregnancies';
$breadcrumb = [['Home','home'],['Pregnancies','']];
include("inc/links.php");
include("inc/header.php");
?>
<div class="inner-wrapper">
<?php include("inc/sidebar.php"); ?>
<section role="main" class="content-body">
<?php include("inc/inner-header.php"); ?>

<?php $msg = $msg ?: (isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : ''); ?>
<?php if ($msg): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

<div class="row">
    <div class="col-lg-12">
        <section class="panel">
            <header class="panel-heading">
                <?php if (in_array((int)$_SESSION['log_role'], [1,2], true)): ?>
                <div class="panel-actions">
                    <a href="pregnancy_confirm<?php echo $mother_filter ? '?mother_id='.$mother_filter : ''; ?>" class="btn btn-sm btn-primary"><i class="fa fa-plus"></i> Confirm Pregnancy</a>
                </div>
                <?php endif; ?>
                <h2 class="panel-title"><i class="fa fa-heart"></i> Pregnancies</h2>
            </header>
            <div class="panel-body">
                <table class="table table-bordered table-striped mb-none" id="datatable-default">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Mother</th>
                            <th>LMP</th>
                            <th>EDD</th>
                            <th>GA (wks)</th>
                            <th>Trimester</th>
                            <th>Gravida</th>
                            <th>Parity</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pregnancies as $i => $p): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo htmlspecialchars($p['mother_name']); ?><br><small class="text-muted"><?php echo $p['phone']; ?></small></td>
                            <td><?php echo $p['lmp'] ? date('d M Y', strtotime($p['lmp'])) : '-'; ?></td>
                            <td><?php echo $p['edd'] ? date('d M Y', strtotime($p['edd'])) : '-'; ?></td>
                            <td><?php echo $p['current_ga_weeks'] !== null && $p['current_ga_weeks'] >= 0 ? ($p['current_ga_weeks'] == 0 ? '&lt; 1 wk' : $p['current_ga_weeks'] . ' wks') : '-'; ?></td>
                            <td><?php
                                $gaWeeks = $p['current_ga_weeks'];
                                echo $gaWeeks === null || $gaWeeks < 0 ? '-' : ($gaWeeks < 14 ? 'First' : ($gaWeeks < 28 ? 'Second' : 'Third')) . ' trimester';
                            ?></td>
                            <td><?php echo $p['gravida']; ?></td>
                            <td><?php echo $p['parity']; ?></td>
                            <td>
                                <?php
                                $badges = ['active'=>'success','delivered'=>'primary','lost'=>'danger'];
                                $badge = $badges[$p['pregnancy_status']] ?? 'default';
                                ?>
                                <label class="label label-<?php echo $badge; ?>"><?php echo ucfirst($p['pregnancy_status']); ?></label>
                            </td>
                            <td>
                                <a href="anc_visits?pregnancy_id=<?php echo $p['pregnancy_id']; ?>" class="btn btn-xs btn-info"><i class="fa fa-stethoscope"></i> ANC</a>
                                <?php if (in_array((int)$_SESSION['log_role'], [1,2], true)): ?>
                                <button class="btn btn-xs btn-warning btn-update-status" data-id="<?php echo $p['pregnancy_id']; ?>" data-status="<?php echo $p['pregnancy_status']; ?>"><i class="fa fa-edit"></i></button>
                                <?php endif; ?>
                                <?php if ((int)$_SESSION['log_role'] === 1): ?>
                                <button class="btn btn-xs btn-danger btn-delete-preg" data-id="<?php echo $p['pregnancy_id']; ?>" data-name="<?php echo htmlspecialchars($p['mother_name']); ?>"><i class="fa fa-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

<?php if ((int)$_SESSION['log_role'] === 1): ?>
<div class="modal fade" id="deletePregnancyModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title text-danger"><i class="fa fa-trash"></i> <?=$t('Delete Pregnancy')?></h4></div>
            <form method="POST">
                <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="pregnancy_id" id="delete_preg_id">
                <div class="modal-body">
                    <p><?=$t('Permanently delete the pregnancy record for')?> <strong id="delete_preg_name"></strong>?</p>
                    <p class="text-danger"><small><?=$t('This also removes linked ANC visits and delivery history. This cannot be undone.')?></small></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal"><?=$t('Cancel')?></button>
                    <button type="submit" class="btn btn-danger"><?=$t('Delete')?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if (in_array((int)$_SESSION['log_role'], [1,2], true)): ?>
<div class="modal fade" id="updateStatusModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><?=$t('Update Pregnancy Status')?></h4></div>
            <form method="POST">
                <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="pregnancy_id" id="status_preg_id">
                <div class="modal-body">
                    <div class="form-group"><label><?=$t('Status')?></label>
                        <select name="pregnancy_status" id="status_select" class="form-control">
                            <option value="active"><?=$te('active')?></option>
                            <option value="delivered"><?=$te('delivered')?></option>
                            <option value="lost"><?=$te('lost')?></option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal"><?=$t('Cancel')?></button>
                    <button type="submit" class="btn btn-warning"><?=$t('Update')?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

</section>
</div>
<?php include("inc/footer.php"); ?>
<?php include("inc/scripts.php"); ?>
<script>
$('.btn-update-status').on('click', function() {
    $('#status_preg_id').val($(this).data('id'));
    $('#status_select').val($(this).data('status'));
    $('#updateStatusModal').modal('show');
});
$('.btn-delete-preg').on('click', function() {
    $('#delete_preg_id').val($(this).data('id'));
    $('#delete_preg_name').text($(this).data('name'));
    $('#deletePregnancyModal').modal('show');
});
</script>
