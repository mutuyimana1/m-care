<?php
$page_title = $page_title ?? 'Dashboard';
$breadcrumb = $breadcrumb ?? [['Home', 'home'], [$page_title, '']];
?>
<header class="page-header">
    <h2><?= htmlspecialchars($page_title) ?></h2>
    <div class="right-wrapper pull-right">
        <ol class="breadcrumbs">
            <?php foreach ($breadcrumb as $i => $crumb): ?>
                <?php if ($i < count($breadcrumb) - 1): ?>
                    <li><a href="<?= htmlspecialchars($crumb[1]) ?>">
                        <?php if ($i === 0): ?><i class="fa fa-home"></i> <?php endif; ?>
                        <?= htmlspecialchars($crumb[0]) ?>
                    </a></li>
                <?php else: ?>
                    <li class="active"><span><?= htmlspecialchars($crumb[0]) ?></span></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ol>
        <a class="sidebar-right-toggle" data-open="sidebar-right"></a>
    </div>
</header>
