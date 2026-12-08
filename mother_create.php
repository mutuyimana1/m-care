<?php
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';
if ((int)($_SESSION['log_role'] ?? 0) === 4) { http_response_code(403); exit('Supervisors have read-only maternal access.'); }

$role = (int)$_SESSION['log_role'];
$facilities = $db->query("SELECT facility_id, facility_name FROM tbl_facilities WHERE is_active=1" . ($role === 2 ? ' AND facility_id=' . (int)($_SESSION['facility_id'] ?? 0) : '') . " ORDER BY facility_name")->fetchAll(PDO::FETCH_ASSOC);
$chws = $db->query("SELECT u_id, CONCAT(f_name,' ',l_name) AS name FROM tbl_users WHERE log_role=3 AND is_active=1 ORDER BY f_name")->fetchAll(PDO::FETCH_ASSOC);
$error = (string)($_SESSION['mother_create_error'] ?? '');
unset($_SESSION['mother_create_error']);
$page_title = 'Register mother';
$breadcrumb = [['Home','home'],['Mothers','mothers'],['Register mother','']];
include 'inc/links.php';
include 'inc/header.php';
$e = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<div class="inner-wrapper">
    <?php include 'inc/sidebar.php'; ?>
    <section role="main" class="content-body">
        <?php include 'inc/inner-header.php'; ?>
        <?php if ($error !== ''): ?><div class="alert alert-warning" role="alert"><?=$e($error)?></div><?php endif; ?>
        <div class="row">
            <div class="col-lg-12">
                <section class="panel">
                    <header class="panel-heading">
                        <div class="panel-actions">
                            <a href="mothers" class="btn btn-default btn-sm"><i class="fa fa-arrow-left"></i> Back to mothers</a>
                        </div>
                        <h2 class="panel-title"><i class="fa fa-user-plus"></i> Register a mother</h2>
                    </header>
                    <div class="panel-body">
                        <form method="post" action="mothers" class="form-horizontal">
                            <input type="hidden" name="_csrf" value="<?=$e($_SESSION['csrf_token'])?>">
                            <input type="hidden" name="action" value="add">

                            <h4 style="margin:0 0 15px;padding-bottom:10px;border-bottom:1px solid #eee;">Personal information</h4>

                            <div class="form-group">
                                <label class="col-md-2 control-label">First name <span class="text-danger">*</span></label>
                                <div class="col-md-3"><input type="text" name="f_name" class="form-control" autocomplete="given-name" required></div>
                                <label class="col-md-2 control-label">Last name <span class="text-danger">*</span></label>
                                <div class="col-md-3"><input type="text" name="l_name" class="form-control" autocomplete="family-name" required></div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-2 control-label">National ID</label>
                                <div class="col-md-3"><input type="text" name="national_id" class="form-control" autocomplete="off"></div>
                                <label class="col-md-2 control-label">Date of birth</label>
                                <div class="col-md-3"><input type="date" name="dob" class="form-control"></div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-2 control-label">Phone number <span class="text-danger">*</span></label>
                                <div class="col-md-3"><input type="tel" name="phone" class="form-control" autocomplete="tel" required></div>
                                <label class="col-md-2 control-label">Education level</label>
                                <div class="col-md-3"><select name="education_level" class="form-control"><option value="">Select level</option><option>None</option><option>Primary</option><option>Secondary</option><option>Tertiary</option></select></div>
                            </div>

                            <h4 style="margin:20px 0 15px;padding-bottom:10px;border-bottom:1px solid #eee;">Location and care team</h4>

                            <div class="form-group">
                                <label class="col-md-2 control-label">District</label>
                                <div class="col-md-2"><select id="mother-district" name="district" class="form-control select2"><option value="">Loading districts...</option></select></div>
                                <label class="col-md-2 control-label">Sector</label>
                                <div class="col-md-2"><select id="mother-sector" name="sector" class="form-control select2"><option value="">Choose district first</option></select></div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-2 control-label">Cell</label>
                                <div class="col-md-2"><select id="mother-cell" name="cell" class="form-control select2"><option value="">Choose sector first</option></select></div>
                                <label class="col-md-2 control-label">Village</label>
                                <div class="col-md-2"><select id="mother-village" name="village" class="form-control select2"><option value="">Choose cell first</option></select></div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-2 control-label">Address</label>
                                <div class="col-md-8"><input type="text" name="address" class="form-control" autocomplete="street-address"></div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-2 control-label">Preferred language</label>
                                <div class="col-md-2"><select name="preferred_language" class="form-control"><option value="rw">Kinyarwanda</option><option value="en">English</option></select></div>
                                <label class="col-md-2 control-label">Assigned CHW</label>
                                <div class="col-md-3"><select name="chw_id" class="form-control select2"><option value="">Select CHW</option><?php foreach ($chws as $chw): ?><option value="<?=(int)$chw['u_id']?>"><?=$e($chw['name'])?></option><?php endforeach; ?></select></div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-2 control-label">Facility</label>
                                <div class="col-md-4"><select name="facility_id" class="form-control select2"><option value="">Select facility</option><?php foreach ($facilities as $facility): ?><option value="<?=(int)$facility['facility_id']?>"><?=$e($facility['facility_name'])?></option><?php endforeach; ?></select></div>
                            </div>
                            <div class="form-group">
                                <div class="col-md-offset-2 col-md-8">
                                    <p id="mother-location-status" class="text-muted" style="font-size:11px;" aria-live="polite">Loading Rwanda location options...</p>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="col-md-offset-2 col-md-8">
                                    <div class="alert alert-info" style="margin:0;">
                                        <label style="font-weight:normal;margin:0;"><input type="checkbox" name="consent_given" value="1" required style="margin-right:8px;"> I have explained how M-CARE uses this information and recorded the mother's consent.</label>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <div class="col-md-offset-2 col-md-4">
                                    <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Register mother</button>
                                    <a href="mothers" class="btn btn-default">Cancel</a>
                                </div>
                            </div>
                        </form>
                    </div>
                </section>
            </div>
        </div>
    </section>
</div>
<script>
(function () {
document.addEventListener('DOMContentLoaded', function () {
    const district = document.getElementById('mother-district');
    const sector = document.getElementById('mother-sector');
    const cell = document.getElementById('mother-cell');
    const village = document.getElementById('mother-village');
    const status = document.getElementById('mother-location-status');
    if (!district || !sector || !cell || !village || !status) return;

    const onChange = (select, handler) => {
        // Select2 emits change through jQuery, so subscribe through the same event system.
        if (window.jQuery) window.jQuery(select).on('change', handler);
        else select.addEventListener('change', handler);
    };

    const setOptions = (select, items, placeholder, getName) => {
        select.replaceChildren(new Option(placeholder, ''));
        items.forEach(item => {
            const name = getName(item);
            select.add(new Option(name, name));
        });
        select.disabled = false;
        if (window.jQuery) window.jQuery(select).trigger('change');
    };

    let districts = [];
    fetch('assets/data/rwanda-admin.json', {cache: 'force-cache'})
        .then(response => {
            if (!response.ok) throw new Error('Location list could not be loaded.');
            return response.json();
        })
        .then(data => {
            districts = data.districts || [];
            setOptions(district, districts, 'Select district', item => item.name);
            status.textContent = 'Choose a district, then select its sector, cell, and village.';
        })
        .catch(() => {
            district.replaceChildren(new Option('Location list unavailable', ''));
            district.disabled = false;
            status.textContent = 'Rwanda location options could not be loaded. Reload this page to try again.';
            status.classList.add('is-error');
        });

    onChange(district, () => {
        const selected = districts.find(item => item.name === district.value);
        setOptions(sector, selected?.sectors || [], 'Select sector', item => item.name);
        setOptions(cell, [], 'Choose a sector first', item => item.name);
        setOptions(village, [], 'Choose a cell first', item => item);
    });
    onChange(sector, () => {
        const selectedDistrict = districts.find(item => item.name === district.value);
        const sectors = selectedDistrict?.sectors || [];
        const selected = sectors.find(item => item.name === sector.value);
        setOptions(cell, selected?.cells || [], 'Select cell', item => item.name);
        setOptions(village, [], 'Choose a cell first', item => item);
    });
    onChange(cell, () => {
        const selectedDistrict = districts.find(item => item.name === district.value);
        const selectedSector = (selectedDistrict?.sectors || []).find(item => item.name === sector.value);
        const selected = (selectedSector?.cells || []).find(item => item.name === cell.value);
        setOptions(village, selected?.villages || [], 'Select village', item => item);
    });
});
})();
</script>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
