<?php
$_ = isset($t) ? $t : fn($s) => $s;
$role = (int)($_SESSION['log_role'] ?? 0);
$currentPage = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '.php');

function sb_link(string $href, string $icon, string $label, string $current, callable $t): void {
    $active = ($current === $href || $current === $href . '.php') ? ' active' : '';
    $currentAttr = $active !== '' ? ' aria-current="page"' : '';
    echo '<li' . ($active !== '' ? ' class="active"' : '') . '>'
       . '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"' . $currentAttr . '>'
       . '<i class="fa ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></i>'
       . '<span>' . htmlspecialchars($t($label), ENT_QUOTES, 'UTF-8') . '</span>'
       . '</a></li>' . "\n";
}

function sb_group(string $icon, string $label, array $children, string $current, callable $t): void {
    static $groupIndex = 0;
    $groupId = 'sidebar-group-' . (++$groupIndex);
    $expanded = '';
    foreach ($children as [$href]) {
        if ($current === $href || $current === $href . '.php') { $expanded = ' nav-expanded'; break; }
    }
    echo '<li class="nav-parent' . $expanded . '">' . "\n";
    echo '<button type="button" class="nav-parent-toggle" aria-expanded="' . ($expanded !== '' ? 'true' : 'false') . '" aria-controls="' . $groupId . '">'
       . '<i class="fa ' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true"></i>'
       . '<span>' . htmlspecialchars($t($label), ENT_QUOTES, 'UTF-8') . '</span>'
       . '</button>' . "\n";
    echo '<ul class="nav nav-children" id="' . $groupId . '">' . "\n";
    foreach ($children as [$href, $childIcon, $childLabel]) {
        $active = ($current === $href || $current === $href . '.php') ? ' class="active"' : '';
        $currentAttr = $active !== '' ? ' aria-current="page"' : '';
        echo '<li' . $active . '><a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"' . $currentAttr . '>'
           . '<i class="fa ' . htmlspecialchars($childIcon, ENT_QUOTES, 'UTF-8') . ' fa-fw" aria-hidden="true"></i> '
           . htmlspecialchars($t($childLabel), ENT_QUOTES, 'UTF-8') . '</a></li>' . "\n";
    }
    echo '</ul></li>' . "\n";
}

function sb_divider(string $label, callable $t): void {
    echo '<li class="nav-divider"><span>' . htmlspecialchars($t($label), ENT_QUOTES, 'UTF-8') . '</span></li>' . "\n";
}

$roleAccents = [1=>'#e74c3c',2=>'#2980b9',3=>'#27ae60',4=>'#8e44ad',5=>'#e91e8c'];
$roleAccent  = $roleAccents[$role] ?? '#c486f8';
$userInitials = strtoupper(substr($_SESSION['firstname'] ?? 'U', 0, 1) . substr($_SESSION['lastname'] ?? '', 0, 1));
$userName = htmlspecialchars(trim(($_SESSION['firstname'] ?? '') . ' ' . ($_SESSION['lastname'] ?? '')));
$roleLabels = [1=>'Administrator',2=>'Healthcare Professional',3=>'Community Health Worker',4=>'Supervisor',5=>'Mother Portal'];
$roleLabel  = $_($roleLabels[$role] ?? 'User');
?>
<aside id="sidebar-left" class="sidebar-left" style="--sidebar-background:#2e1a47;--role-accent:<?= $roleAccent ?>">

    <!-- Sidebar header — exact structure theme JS expects for collapse toggle -->
    <div class="sidebar-header">
        <div class="sidebar-title"><?= htmlspecialchars($_('Navigation'), ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="sidebar-toggle hidden-xs"
                data-toggle-class="sidebar-left-collapsed"
                data-target="html"
                data-fire-event="sidebar-left-toggle"
                aria-label="<?= $_('Toggle sidebar') ?>">
            <i class="fa fa-bars"></i>
        </button>
    </div>

    <!-- User profile strip (hidden when collapsed via CSS) -->
    <div class="sb-profile">
        <span class="sb-avatar" style="background:<?= $roleAccent ?>"><?= $userInitials ?></span>
        <div class="sb-profile-info">
            <strong><?= $userName ?></strong>
            <span><?= htmlspecialchars($_($roleLabel), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    </div>

    <!-- Nav search (hidden when collapsed via CSS) -->
    <div class="sb-search-wrap">
        <label class="sb-search">
            <i class="fa fa-search" aria-hidden="true"></i>
            <input type="text" id="sb-search-input"
                   placeholder="<?= htmlspecialchars($_('Search menu…'), ENT_QUOTES, 'UTF-8') ?>"
                   autocomplete="off"
                   aria-label="<?= htmlspecialchars($_('Search navigation'), ENT_QUOTES, 'UTF-8') ?>">
        </label>
    </div>

    <!-- Nano scroller — exact structure theme expects -->
    <div class="nano">
        <div class="nano-content">
            <nav id="menu" class="nav-main" role="navigation" aria-label="<?= htmlspecialchars($_('Main navigation'), ENT_QUOTES, 'UTF-8') ?>">
                <ul class="nav nav-main" id="sb-nav-list">

                    <?php sb_link('home', 'fa-home', 'Dashboard', $currentPage, $_); ?>

                    <?php if (in_array($role, [1, 2, 3], true)): ?>
                    <?php sb_group('fa-phone', 'Outbound Calling', [
                        ['outbound_calls',     'fa-phone',        'Call'],
                        ['outbound_requests',  'fa-reply',        'Call-back requests'],
                        ['outbound_history',   'fa-list-alt',     'Call history'],
                        ['outbound_terminate', 'fa-phone-square', 'Terminate active calls'],
                        ['auto_call_schedule', 'fa-calendar',     'Auto Call Schedule'],
                    ], $currentPage, $_); ?>
                    <?php endif; ?>

                    <?php if (in_array($role, [1, 2, 3, 4], true)): ?>
                    <?php sb_link('maternal_intelligence', 'fa-stethoscope', 'Maternal Intelligence Review', $currentPage, $_); ?>
                    <?php endif; ?>

                    <?php if ($role === 1): ?>
                    <?php sb_divider('Clinical Care', $_); ?>
                    <?php sb_group('fa-users', 'Maternal Care', [
                        ['mothers',    'fa-female',     'Mothers'],
                        ['pregnancies','fa-heart',      'Pregnancies'],
                        ['anc_visits', 'fa-stethoscope','ANC Visits'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-exclamation-triangle', 'Alerts & Symptoms', [
                        ['alerts',          'fa-bell',     'All Alerts'],
                        ['symptom_reports', 'fa-list-alt', 'Symptom Reports'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-ambulance', 'Referrals & Visits', [
                        ['referrals',  'fa-ambulance',  'Referrals'],
                        ['chw_visits', 'fa-map-marker', 'Community Visits'],
                    ], $currentPage, $_); ?>

                    <?php sb_divider('Care & Support', $_); ?>
                    <?php sb_group('fa-leaf', 'Nutrition', [
                        ['nutrition_content',  'fa-book',          'Nutrition Resources'],
                        ['nutrition_checkins', 'fa-check-square-o','Nutrition Check-ins'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-graduation-cap', 'Education', [
                        ['education_content', 'fa-file-text', 'Education Resources'],
                        ['reminders',         'fa-clock-o',   'Visit Reminders'],
                    ], $currentPage, $_); ?>
                    <?php sb_link('chatbot_datasets', 'fa-database', 'Chatbot Datasets', $currentPage, $_); ?>
                    <?php sb_link('messages', 'fa-envelope', 'Messages', $currentPage, $_); ?>

                    <?php sb_divider('Reports & Analytics', $_); ?>
                    <?php sb_group('fa-bar-chart', 'Reports', [
                        ['report_maternal',  'fa-file',       'Maternal Health Report'],
                        ['report_alerts',    'fa-bell',       'Alert Report'],
                        ['report_referrals', 'fa-share',      'Referral Report'],
                        ['report_anc',       'fa-stethoscope','ANC Visit Report'],
                    ], $currentPage, $_); ?>

                    <?php sb_group('fa-users', 'User Management', [
                        ['users', 'fa-user', 'User Accounts'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-hospital-o', 'Health Facilities', [
                        ['facilities', 'fa-hospital-o', 'Facility Directory'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-cog', 'System Administration', [
                        ['symptoms_settings',  'fa-list',       'Symptom Settings'],
                        ['system_settings',    'fa-wrench',     'System Settings'],
                        ['audit_log',          'fa-history',    'Audit Log'],
                    ], $currentPage, $_); ?>

                    <?php elseif ($role === 2): ?>
                    <?php sb_divider('Clinical Care', $_); ?>
                    <?php sb_group('fa-users', 'Maternal Care', [
                        ['mothers',    'fa-female',     'Mothers'],
                        ['pregnancies','fa-heart',      'Pregnancies'],
                        ['anc_visits', 'fa-stethoscope','ANC Visits'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-exclamation-triangle', 'Alerts', [
                        ['alerts',          'fa-bell',     'Alerts'],
                        ['symptom_reports', 'fa-list-alt', 'Symptom Reports'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-ambulance', 'Referrals & Visits', [
                        ['referrals',  'fa-ambulance',  'Referrals'],
                        ['chw_visits', 'fa-map-marker', 'Community Visits'],
                    ], $currentPage, $_); ?>

                    <?php sb_divider('Care & Support', $_); ?>
                    <?php sb_group('fa-leaf', 'Nutrition', [
                        ['nutrition_content',  'fa-book',          'Nutrition Resources'],
                        ['nutrition_checkins', 'fa-check-square-o','Nutrition Check-ins'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-graduation-cap', 'Education', [
                        ['education_content', 'fa-file-text', 'Education Resources'],
                        ['reminders',         'fa-clock-o',   'Visit Reminders'],
                    ], $currentPage, $_); ?>
                    <?php sb_link('messages', 'fa-envelope', 'Messages', $currentPage, $_); ?>

                    <?php sb_divider('Reports & Analytics', $_); ?>
                    <?php sb_group('fa-bar-chart', 'Reports', [
                        ['report_maternal', 'fa-file',       'Maternal Health Report'],
                        ['report_alerts',   'fa-bell',       'Alert Report'],
                        ['report_anc',      'fa-stethoscope','ANC Visit Report'],
                    ], $currentPage, $_); ?>

                    <?php elseif ($role === 3): ?>
                    <?php sb_divider('My Care Cases', $_); ?>
                    <?php sb_link('chw_manual',        'fa-book',          'CHW User Manual',     $currentPage, $_); ?>
                    <?php sb_link('mothers',           'fa-female',        'My Mothers',         $currentPage, $_); ?>
                    <?php sb_link('pregnancies',       'fa-heart',         'Pregnancies',        $currentPage, $_); ?>
                    <?php sb_link('anc_visits',        'fa-stethoscope',   'ANC Visits',         $currentPage, $_); ?>
                    <?php sb_link('symptom_reports',   'fa-list-alt',      'Symptom Reports',    $currentPage, $_); ?>
                    <?php sb_link('alerts',            'fa-bell',          'Alerts',             $currentPage, $_); ?>
                    <?php sb_divider('Visits & Referrals', $_); ?>
                    <?php sb_link('chw_visits',        'fa-map-marker',    'Home Visits',        $currentPage, $_); ?>
                    <?php sb_link('referrals',         'fa-ambulance',     'Referrals',          $currentPage, $_); ?>
                    <?php sb_link('nutrition_checkins','fa-leaf',          'Nutrition Check-ins',$currentPage, $_); ?>
                    <?php sb_link('messages',          'fa-envelope',      'Messages',           $currentPage, $_); ?>

                    <?php elseif ($role === 4): ?>
                    <?php sb_divider('Clinical Care', $_); ?>
                    <?php sb_group('fa-users', 'Maternal Care', [
                        ['mothers',    'fa-female',     'Mothers'],
                        ['pregnancies','fa-heart',      'Pregnancies'],
                        ['anc_visits', 'fa-stethoscope','ANC Visits'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-exclamation-triangle', 'Alerts & Symptoms', [
                        ['alerts',          'fa-bell',     'Alerts'],
                        ['symptom_reports', 'fa-list-alt', 'Symptom Reports'],
                    ], $currentPage, $_); ?>
                    <?php sb_group('fa-ambulance', 'Referrals & Visits', [
                        ['referrals',  'fa-ambulance',  'Referrals'],
                        ['chw_visits', 'fa-map-marker', 'Community Visits'],
                    ], $currentPage, $_); ?>

                    <?php sb_divider('Care & Support', $_); ?>
                    <?php sb_group('fa-leaf', 'Nutrition', [
                        ['nutrition_content',  'fa-book',          'Nutrition Resources'],
                        ['nutrition_checkins', 'fa-check-square-o','Nutrition Check-ins'],
                    ], $currentPage, $_); ?>
                    <?php sb_link('messages', 'fa-envelope', 'Messages', $currentPage, $_); ?>

                    <?php sb_divider('Reports & Analytics', $_); ?>
                    <?php sb_group('fa-bar-chart', 'Reports', [
                        ['report_maternal',  'fa-file',       'Maternal Health Report'],
                        ['report_alerts',    'fa-bell',       'Alert Report'],
                        ['report_referrals', 'fa-share',      'Referral Report'],
                        ['report_anc',       'fa-stethoscope','ANC Visit Report'],
                    ], $currentPage, $_); ?>

                    <?php elseif ($role === 5): ?>
                    <?php sb_divider('My Care', $_); ?>
                    <?php sb_link('mother_roadmap',   'fa-map-signs',  'Pregnancy Roadmap',        $currentPage, $_); ?>
                    <?php sb_link('mother_report',    'fa-heart',      'Report a Symptom',        $currentPage, $_); ?>
                    <?php sb_link('mother_messages',  'fa-comments-o', 'Messages & Live Chat',    $currentPage, $_); ?>
                    <?php sb_link('mother_chatbot',   'fa-comments',   'Maternal Care Assistant', $currentPage, $_); ?>
                    <?php sb_link('mother_education', 'fa-book',       'Health Education',        $currentPage, $_); ?>
                    <?php sb_link('mother_nutrition', 'fa-leaf',       'Nutrition Check-in',      $currentPage, $_); ?>
                    <?php sb_link('mother_followup',  'fa-list-alt',   'My reports and referrals',$currentPage, $_); ?>
                    <?php sb_link('mother_updates',   'fa-bell',       'Updates',                 $currentPage, $_); ?>
                    <?php endif; ?>

                </ul>
            </nav>
        </div>
    </div>

</aside>

<script>
(function(){
    var input = document.getElementById('sb-search-input');
    if (!input) return;
    input.addEventListener('input', function(){
        var q = this.value.trim().toLowerCase();
        var items = document.querySelectorAll('#sb-nav-list > li:not(.nav-divider)');
        items.forEach(function(li){
            li.style.display = (!q || li.textContent.toLowerCase().indexOf(q) !== -1) ? '' : 'none';
        });
        document.querySelectorAll('#sb-nav-list > li.nav-divider').forEach(function(d){
            d.style.display = q ? 'none' : '';
        });
    });
})();
</script>
