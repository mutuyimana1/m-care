<?php
$headerUserId = (int)($_SESSION['u_id'] ?? 0);
$headerRoleId = (int)($_SESSION['log_role'] ?? 0);
$headerStatsQuery = $db->prepare("SELECT
    (SELECT role_name FROM tbl_roles WHERE role_id = ?) AS role_name,
    (SELECT COUNT(*) FROM tbl_notifications WHERE user_id=? AND is_read=0) AS unread_notifications,
    (SELECT COUNT(*) FROM tbl_messages WHERE receiver_id=? AND is_read=0) AS unread_messages");
$headerStatsQuery->execute([$headerRoleId, $headerUserId, $headerUserId]);
$headerStats = $headerStatsQuery->fetch(PDO::FETCH_ASSOC) ?: [];
$role = $headerStats['role_name'] ?? 'User';
$isMotherAccount = (int)($_SESSION['log_role'] ?? 0) === 5;
$headerLanguage = $uiLanguage ?? 'en';
if ($isMotherAccount) {
    require_once __DIR__ . '/mother_i18n.php';
    $role = mcare_mother_t($role, $headerLanguage);
}
$headerT = fn($text) => $isMotherAccount ? mcare_mother_t($text, $headerLanguage) : $text;
$headerCurrentPage = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '.php');

$notif_count = (int)($headerStats['unread_notifications'] ?? 0);
$latestGuidanceId = 0;
if ($isMotherAccount) {
    $guidance_q = $db->prepare("SELECT notif_id FROM tbl_notifications WHERE user_id=? AND is_read=0 AND reference_type='symptom_guidance' ORDER BY created_at DESC,notif_id DESC LIMIT 1");
    $guidance_q->execute([$_SESSION['u_id']]);
    $latestGuidanceId = (int)($guidance_q->fetchColumn() ?: 0);
}
$msg_count = (int)($headerStats['unread_messages'] ?? 0);

$userInitials = strtoupper(substr($_SESSION['firstname'] ?? 'U', 0, 1) . substr($_SESSION['lastname'] ?? '', 0, 1));
$userName = htmlspecialchars(trim(($_SESSION['firstname'] ?? '') . ' ' . ($_SESSION['lastname'] ?? '')));
?>
<!-- start: header -->
<header class="header">

    <!-- App logo and responsive navigation toggle -->
    <div class="logo-container">
        <a href="home" class="logo mcare-header-logo" title="<?= htmlspecialchars($headerT('Dashboard'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($headerT('M-CARE Dashboard'), ENT_QUOTES, 'UTF-8') ?>">
            <span class="mcare-logo-lockup" aria-hidden="true">
                <svg class="mcare-logo-mark" viewBox="0 0 40 40" focusable="false">
                    <rect x="1" y="1" width="38" height="38" rx="10" fill="#053b20"/>
                    <path d="M7 22h6l3-7 5 13 4-9 2 3H33" fill="none" stroke="#4ade80" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="mcare-logo-name">M-CARE</span>
            </span>
        </a>
    </div>

    <!-- Right side -->
    <div class="header-right">

        <!-- Notification / action icons -->
        <div class="mch-icons">
            <?php if ($isMotherAccount): ?>
            <a href="mother_messages" class="mch-icon-btn" title="<?= htmlspecialchars($headerT('Live chat'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($headerT('Live chat') . ($msg_count > 0 ? ', ' . $msg_count . ' unread' : ''), ENT_QUOTES, 'UTF-8') ?>"<?= $headerCurrentPage === 'mother_messages' ? ' aria-current="page"' : '' ?>>
                <i class="fa fa-comments-o" aria-hidden="true"></i>
                <?php if ($msg_count > 0): ?><span class="mch-badge" aria-hidden="true"><?= $msg_count ?></span><?php endif; ?>
            </a>
            <a href="mother_report" class="mch-icon-btn" title="<?= htmlspecialchars($headerT('Report symptoms'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($headerT('Report symptoms'), ENT_QUOTES, 'UTF-8') ?>"<?= $headerCurrentPage === 'mother_report' ? ' aria-current="page"' : '' ?>>
                <i class="fa fa-heartbeat" aria-hidden="true"></i>
            </a>
            <a href="mother_updates<?= $latestGuidanceId ? '?popup='.$latestGuidanceId : '' ?>" class="mch-icon-btn" title="<?= htmlspecialchars($headerT('Updates'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($headerT('Updates') . ($notif_count > 0 ? ', ' . $notif_count . ' unread' : ''), ENT_QUOTES, 'UTF-8') ?>"<?= $headerCurrentPage === 'mother_updates' ? ' aria-current="page"' : '' ?>>
                <i class="fa fa-bell-o" aria-hidden="true"></i>
                <?php if ($notif_count > 0): ?><span class="mch-badge" aria-hidden="true"><?= $notif_count ?></span><?php endif; ?>
            </a>
            <?php else: ?>
            <a href="messages" class="mch-icon-btn" title="<?= htmlspecialchars($headerT('Messages'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($headerT('Messages') . ($msg_count > 0 ? ', ' . $msg_count . ' unread' : ''), ENT_QUOTES, 'UTF-8') ?>"<?= $headerCurrentPage === 'messages' ? ' aria-current="page"' : '' ?>>
                <i class="fa fa-envelope-o" aria-hidden="true"></i>
                <?php if ($msg_count > 0): ?><span class="mch-badge" aria-hidden="true"><?= $msg_count ?></span><?php endif; ?>
            </a>
            <a href="notifications" class="mch-icon-btn" title="<?= htmlspecialchars($headerT('Notifications'), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($headerT('Notifications') . ($notif_count > 0 ? ', ' . $notif_count . ' unread' : ''), ENT_QUOTES, 'UTF-8') ?>"<?= $headerCurrentPage === 'notifications' ? ' aria-current="page"' : '' ?>>
                <i class="fa fa-bell-o" aria-hidden="true"></i>
                <?php if ($notif_count > 0): ?><span class="mch-badge" aria-hidden="true"><?= $notif_count ?></span><?php endif; ?>
            </a>
            <?php endif; ?>
        </div>

        <!-- Language switcher -->
        <form method="post" action="set_language" class="mch-lang-form">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="return_to" value="<?= htmlspecialchars(basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: 'home'), ENT_QUOTES, 'UTF-8') ?>">
            <select name="preferred_language" class="mch-lang-select" onchange="this.form.submit()" aria-label="<?= $headerT('Language') ?>">
                <option value="en" <?= $headerLanguage === 'en' ? 'selected' : '' ?>>🇬🇧 EN</option>
                <option value="rw" <?= $headerLanguage === 'rw' ? 'selected' : '' ?>>🇷🇼 RW</option>
            </select>
        </form>

        <span class="separator"></span>

        <!-- User dropdown — uses exact .userbox structure the theme JS expects -->
        <div id="userbox" class="userbox">
            <a href="#" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="<?= htmlspecialchars($headerT('Account menu'), ENT_QUOTES, 'UTF-8') ?>">
                <figure class="profile-picture">
                    <span class="mch-avatar" aria-hidden="true"><?= $userInitials ?></span>
                </figure>
                <div class="profile-info" data-lock-name="<?= $userName ?>">
                    <span class="name"><?= $userName ?></span>
                    <span class="role"><?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <i class="fa custom-caret"></i>
            </a>
            <div class="dropdown-menu">
                <ul class="list-unstyled">
                    <li class="divider"></li>
                    <li><a role="menuitem" tabindex="-1" href="profile"><i class="fa fa-user"></i> <?= $headerT('My Profile') ?></a></li>
                    <li><a role="menuitem" tabindex="-1" href="update_password"><i class="fa fa-lock"></i> <?= $headerT('Change Password') ?></a></li>
                    <li><a role="menuitem" tabindex="-1" href="logout" class="mch-logout"><i class="fa fa-power-off"></i> <?= $headerT('Sign out') ?></a></li>
                </ul>
            </div>
        </div>

    </div>
</header>
<div class="mcare-toolbar">
    <div class="mcare-toolbar-side">
        <button type="button" class="mcare-menu-toggle" aria-label="<?= htmlspecialchars($headerT('Toggle sidebar'), ENT_QUOTES, 'UTF-8') ?>" aria-expanded="false">
            <i class="fa fa-bars" aria-hidden="true"></i>
        </button>
    </div>
    <div class="mcare-toolbar-main">
        <strong class="mcare-page-title"><?= htmlspecialchars($page_title ?? $headerT('Dashboard'), ENT_QUOTES, 'UTF-8') ?></strong>
        <nav class="mcare-toolbar-crumb" aria-label="<?= htmlspecialchars($headerT('Breadcrumb'), ENT_QUOTES, 'UTF-8') ?>">
            <i class="fa fa-home" aria-hidden="true"></i><span>/</span>
            <span><?= htmlspecialchars($page_title ?? $headerT('Dashboard'), ENT_QUOTES, 'UTF-8') ?></span>
        </nav>
    </div>
</div>
<!-- end: header -->
<script>
(function () {
    var toggle = document.querySelector('.mcare-menu-toggle');
    if (!toggle) return;
    toggle.addEventListener('click', function () {
        var root = document.documentElement;
        var mobile = window.matchMedia('(max-width: 767px)').matches;
        var className = mobile ? 'sidebar-left-opened' : 'sidebar-left-collapsed';
        var isOpen = root.classList.toggle(className);
        toggle.setAttribute('aria-expanded', String(mobile ? isOpen : !isOpen));
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && window.matchMedia('(max-width: 767px)').matches) {
            document.documentElement.classList.remove('sidebar-left-opened');
            toggle.setAttribute('aria-expanded', 'false');
        }
    });
    document.addEventListener('click', function (event) {
        var wrapper = document.querySelector('.inner-wrapper');
        if (wrapper && event.target === wrapper && window.matchMedia('(max-width: 767px)').matches) {
            document.documentElement.classList.remove('sidebar-left-opened');
            toggle.setAttribute('aria-expanded', 'false');
        }
    });
})();
</script>
