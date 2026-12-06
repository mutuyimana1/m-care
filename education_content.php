<?php
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';

$language = in_array($uiLang ?? 'en', ['en', 'rw'], true) ? $uiLang : 'en';
$e = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$page_title = $t('Education Content');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = (string)($_POST['action'] ?? 'save');
        $id = (int)($_POST['content_id'] ?? 0);
        $postedLanguage = (string)($_POST['language'] ?? '');
        if ($postedLanguage !== $language) {
            throw new RuntimeException('The page language changed. Reload and try again.');
        }

        if ($action === 'toggle') {
            $find = $db->prepare('SELECT content_id,title,category,trimester,is_active FROM tbl_education_content WHERE content_id=? AND language=?');
            $find->execute([$id, $language]);
            $before = $find->fetch(PDO::FETCH_ASSOC);
            if (!$before) throw new RuntimeException('Content not found in the selected language.');
            $db->prepare('UPDATE tbl_education_content SET is_active=1-is_active WHERE content_id=? AND language=?')->execute([$id, $language]);
            audit_log($db, (int)$_SESSION['u_id'], 'TOGGLE_EDUCATION_CONTENT', 'tbl_education_content', $id, $before, ['is_active' => !(int)$before['is_active']]);
            header('Location: education_content?updated=1');
            exit;
        }

        if ($action !== 'save') throw new RuntimeException('Invalid action.');
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['content_body'] ?? ''));
        $category = trim((string)($_POST['category'] ?? ''));
        $trimester = (string)($_POST['trimester'] ?? 'all');
        if ($title === '' || $body === '') throw new RuntimeException('Enter both a title and education content.');
        if (!in_array($trimester, ['all', '1', '2', '3'], true)) throw new RuntimeException('Choose a valid trimester.');
        $active = isset($_POST['is_active']) ? 1 : 0;

        if ($id > 0) {
            $find = $db->prepare('SELECT content_id,title,content_body,category,trimester,is_active FROM tbl_education_content WHERE content_id=? AND language=?');
            $find->execute([$id, $language]);
            $before = $find->fetch(PDO::FETCH_ASSOC);
            if (!$before) throw new RuntimeException('Content not found in the selected language.');
            $db->prepare('UPDATE tbl_education_content SET title=?,content_body=?,category=?,trimester=?,is_active=? WHERE content_id=? AND language=?')
                ->execute([$title, $body, $category !== '' ? $category : null, $trimester, $active, $id, $language]);
            audit_log($db, (int)$_SESSION['u_id'], 'UPDATE_EDUCATION_CONTENT', 'tbl_education_content', $id, $before, compact('title', 'body', 'category', 'trimester', 'active'));
        } else {
            $insert = $db->prepare('INSERT INTO tbl_education_content(title,content_body,category,trimester,language,is_active) VALUES(?,?,?,?,?,?)');
            $insert->execute([$title, $body, $category !== '' ? $category : null, $trimester, $language, $active]);
            $id = (int)$db->lastInsertId();
            audit_log($db, (int)$_SESSION['u_id'], 'CREATE_EDUCATION_CONTENT', 'tbl_education_content', $id, null, compact('title', 'body', 'category', 'trimester', 'language', 'active'));
        }
        header('Location: education_content?edit=' . $id . '&saved=1');
        exit;
    } catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : $t('Could not save education content. Please try again.');
        error_log('Education content update failed: ' . $exception->getMessage());
    }
}

$editing = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $find = $db->prepare('SELECT content_id,title,content_body,category,trimester,language,is_active FROM tbl_education_content WHERE content_id=? AND language=?');
    $find->execute([$editId, $language]);
    $editing = $find->fetch(PDO::FETCH_ASSOC) ?: null;
}
$list = $db->prepare('SELECT content_id,title,content_body,category,trimester,is_active,created_at FROM tbl_education_content WHERE language=? ORDER BY category, CASE WHEN trimester="all" THEN 0 ELSE CAST(trimester AS UNSIGNED) END, title');
$list->execute([$language]);
$items = $list->fetchAll(PDO::FETCH_ASSOC);
$languageLabel = $language === 'rw' ? 'Kinyarwanda' : 'English';
$categoryNames = [
    'pregnancy' => $t('Pregnancy'),
    'danger_signs' => $t('Danger signs'),
    'anc' => $t('Antenatal care'),
    'postnatal' => $t('Postnatal care'),
    'newborn' => $t('Newborn care'),
];

include __DIR__ . '/inc/links.php';
include __DIR__ . '/inc/header.php';
?>
<div class="inner-wrapper">
    <?php include __DIR__ . '/inc/sidebar.php'; ?>
    <section role="main" class="content-body education-content-page">
        <?php include __DIR__ . '/inc/inner-header.php'; ?>
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= $e($t($error)) ?></div><?php endif; ?>
        <?php if (isset($_GET['saved'])): ?><div class="alert alert-success"><?= $e($t('Education content saved.')) ?></div><?php endif; ?>
        <?php if (isset($_GET['updated'])): ?><div class="alert alert-success"><?= $e($t('Content status updated.')) ?></div><?php endif; ?>

        <section class="panel education-editor-panel">
            <header class="panel-heading education-editor-heading">
                <div>
                    <h2 class="panel-title"><?= $editing ? $e($t('Edit education content')) : $e($t('Add education content')) ?></h2>
                    <p><?= $e($t('You are editing the language selected in the header. English and Kinyarwanda versions are managed separately.')) ?></p>
                </div>
                <span class="education-language-badge"><?= $e($languageLabel) ?></span>
            </header>
            <div class="panel-body">
                <form method="post" class="row education-content-form">
                    <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf_token'] ?? '') ?>">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="language" value="<?= $e($language) ?>">
                    <input type="hidden" name="content_id" value="<?= (int)($editing['content_id'] ?? 0) ?>">
                    <div class="col-md-8 form-group">
                        <label for="education-title"><?= $e($t('Title')) ?> (<?= $e($languageLabel) ?>)</label>
                        <input id="education-title" class="form-control" name="title" required maxlength="200" value="<?= $e($editing['title'] ?? '') ?>">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="education-category"><?= $e($t('Category')) ?></label>
                        <input id="education-category" class="form-control" name="category" list="education-category-options" value="<?= $e($editing['category'] ?? '') ?>" placeholder="pregnancy, anc…">
                        <datalist id="education-category-options">
                            <option value="pregnancy"><option value="danger_signs"><option value="anc"><option value="postnatal"><option value="newborn">
                        </datalist>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="education-trimester"><?= $e($t('Trimester')) ?></label>
                        <select id="education-trimester" class="form-control" name="trimester">
                            <?php foreach (['all' => $t('All trimesters'), '1' => $t('First trimester'), '2' => $t('Second trimester'), '3' => $t('Third trimester')] as $value => $label): ?>
                                <option value="<?= $e($value) ?>" <?= (string)($editing['trimester'] ?? 'all') === $value ? 'selected' : '' ?>><?= $e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8 form-group education-active-field">
                        <label><input type="checkbox" name="is_active" value="1" <?= !isset($editing['is_active']) || (int)$editing['is_active'] === 1 ? 'checked' : '' ?>> <?= $e($t('Published and available to mothers')) ?></label>
                    </div>
                    <div class="col-md-12 form-group">
                        <label for="education-body"><?= $e($t('Education content')) ?> (<?= $e($languageLabel) ?>)</label>
                        <textarea id="education-body" class="form-control" name="content_body" rows="7" required><?= $e($editing['content_body'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-12 education-form-actions">
                        <button class="btn btn-primary" type="submit"><i class="fa fa-save" aria-hidden="true"></i> <?= $e($editing ? $t('Save changes') : $t('Add content')) ?></button>
                        <?php if ($editing): ?><a class="btn btn-default" href="education_content"><?= $e($t('Cancel editing')) ?></a><?php endif; ?>
                    </div>
                </form>
            </div>
        </section>

        <section class="panel education-list-panel">
            <header class="panel-heading education-list-heading">
                <div><h2 class="panel-title"><?= $e($t('Education library')) ?></h2><p><?= $e($t('Showing content written in')) ?> <?= $e($languageLabel) ?></p></div>
                <span class="education-count"><?= count($items) ?> <?= $e($t('items')) ?></span>
            </header>
            <div class="panel-body">
                <?php if (!$items): ?>
                    <div class="education-empty-state"><i class="fa fa-book" aria-hidden="true"></i><p><?= $e($t('No education content exists in this language yet. Add a translation above.')) ?></p></div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped education-content-table">
                            <thead><tr><th><?= $e($t('Title')) ?></th><th><?= $e($t('Category')) ?></th><th><?= $e($t('Trimester')) ?></th><th><?= $e($t('Status')) ?></th><th><?= $e($t('Actions')) ?></th></tr></thead>
                            <tbody>
                                <?php foreach ($items as $item):
                                    $category = (string)($item['category'] ?? '');
                                    $trimester = (string)($item['trimester'] ?? 'all');
                                    $preview = trim(preg_replace('/\s+/', ' ', strip_tags((string)$item['content_body'])));
                                    if (function_exists('mb_strlen') && mb_strlen($preview, 'UTF-8') > 180) $preview = mb_substr($preview, 0, 177, 'UTF-8') . '…';
                                    elseif (strlen($preview) > 180) $preview = substr($preview, 0, 177) . '…';
                                ?>
                                <tr>
                                    <td><strong><?= $e($item['title']) ?></strong><small><?= $e($preview) ?></small></td>
                                    <td><?= $e($categoryNames[$category] ?? ($category !== '' ? ucwords(str_replace('_', ' ', $category)) : '—')) ?></td>
                                    <td><?= $e($trimester === 'all' ? $t('All trimesters') : $t(['1' => 'First trimester', '2' => 'Second trimester', '3' => 'Third trimester'][$trimester] ?? $trimester)) ?></td>
                                    <td><span class="education-status <?= (int)$item['is_active'] ? 'is-active' : 'is-inactive' ?>"><?= $e($t((int)$item['is_active'] ? 'Published' : 'Draft')) ?></span></td>
                                    <td class="education-row-actions">
                                        <a class="btn btn-xs btn-default" href="education_content?edit=<?= (int)$item['content_id'] ?>"><i class="fa fa-pencil" aria-hidden="true"></i> <?= $e($t('Edit')) ?></a>
                                        <form method="post">
                                            <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf_token'] ?? '') ?>">
                                            <input type="hidden" name="language" value="<?= $e($language) ?>">
                                            <input type="hidden" name="content_id" value="<?= (int)$item['content_id'] ?>">
                                            <input type="hidden" name="action" value="toggle">
                                            <button class="btn btn-xs <?= (int)$item['is_active'] ? 'btn-warning' : 'btn-success' ?>" type="submit"><?= $e($t((int)$item['is_active'] ? 'Unpublish' : 'Publish')) ?></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </section>
</div>
<?php include __DIR__ . '/inc/footer.php'; include __DIR__ . '/inc/scripts.php'; ?>
