<?php
require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/rag_bridge.php';
if ((int)($_SESSION['log_role'] ?? 0) !== 1) {
    http_response_code(403);
    exit('Administrators only.');
}

$notice = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['_csrf'] ?? '');
    $expected = (string)($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || !hash_equals($expected, $csrf)) {
        http_response_code(403);
        exit('Invalid request token.');
    }

    $action = (string)($_POST['action'] ?? '');
    $datasetId = trim((string)($_POST['dataset_id'] ?? ''));
    if ($action === 'download') {
        $result = rag_trigger_download($datasetId !== '' ? $datasetId : null);
        if ($result !== null) $notice = 'Dataset download was queued. Refresh this page to see its status.';
        else $error = 'The private dataset service is unavailable or rejected the request.';
    } elseif ($action === 'validate' && $datasetId !== '') {
        $result = rag_validate_dataset($datasetId);
        if ($result !== null) $notice = 'Dataset validation finished.';
        else $error = 'Validation failed or the private dataset service is unavailable.';
    } elseif ($action === 'index') {
        $result = rag_trigger_index(true);
        if ($result !== null) $notice = 'Dataset indexing finished. Review its status below.';
        else $error = 'The private dataset service is unavailable or indexing failed.';
    } else {
        http_response_code(422);
        $error = 'Choose a supported dataset action.';
    }
}

$status = rag_status();
$datasets = is_array($status['datasets'] ?? null) ? $status['datasets'] : [];
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$page_title = 'Chatbot datasets';
include 'inc/links.php';
include 'inc/header.php';
?>
<div class="inner-wrapper">
<?php include 'inc/sidebar.php'; ?>
<section role="main" class="content-body">
<?php include 'inc/inner-header.php'; ?>
<section class="panel">
    <header class="panel-heading"><h2 class="panel-title">Dataset-driven chatbot administration</h2></header>
    <div class="panel-body">
        <p>Downloads are pinned to an upstream revision and retain source attribution and license metadata. General-language and parallel corpora are not used as medical answer sources. Only same-language maternal-health records approved by a qualified professional may be retrieved for clinical answers.</p>
        <?php if ($notice !== ''): ?><div class="alert alert-success"><?= $e($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
        <?php if ($status === null): ?>
            <div class="alert alert-warning">The private Python dataset service is not configured or is unavailable. Configure its URL and service token before managing downloads.</div>
        <?php else: ?>
            <div class="well">
                <strong>Index:</strong> <?= !empty($status['index_built']) ? 'Built' : 'Not built' ?>
                &nbsp; <strong>Embedding model:</strong> <?= $e($status['embed_model'] ?? 'Not configured') ?>
                &nbsp; <strong>LLM provider:</strong> <?= $e($status['llm_provider'] ?? 'Not configured') ?>
                <br><strong>Trained conversational models:</strong> <?= count($status['trained_chat_models'] ?? []) ?>
                <br><?= $e($status['note'] ?? '') ?>
            </div>
            <form method="post" class="form-inline" style="margin-bottom:16px">
                <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf_token'] ?? '') ?>">
                <button class="btn btn-default" name="action" value="download">Download eligible datasets</button>
                <button class="btn btn-primary" name="action" value="index">Rebuild language indexes</button>
            </form>
            <div class="table-responsive">
                <table class="table table-striped table-bordered">
                    <thead><tr>
                        <th>Dataset</th><th>Language / pipeline</th><th>Records</th><th>Source / license</th>
                        <th>Processing / validation</th><th>Last update</th><th>Action</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($datasets as $id => $dataset): ?>
                        <?php
                        $source = (string)($dataset['source'] ?? '');
                        $sourceUrl = str_starts_with($source, 'https://') ? $source : '';
                        $validation = is_array($dataset['validation'] ?? null) ? $dataset['validation'] : null;
                        $statusLabel = (string)($dataset['status'] ?? 'unknown');
                        ?>
                        <tr>
                            <td><strong><?= $e($dataset['name'] ?? $id) ?></strong><br><small><?= $e($id) ?></small>
                                <?php if (!empty($dataset['quality_notes'])): ?><br><small><?= $e($dataset['quality_notes']) ?></small><?php endif; ?>
                            </td>
                            <td><?= $e($dataset['language'] ?? '') ?><br><small><?= $e($dataset['pipeline'] ?? '') ?></small></td>
                            <td><?= (int)($dataset['records'] ?? 0) ?> loaded
                                <?php if (($dataset['usable_records'] ?? 0) > 0): ?><br><small><?= (int)$dataset['usable_records'] ?> valid after cleaning/deduplication</small><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($sourceUrl !== ''): ?><a href="<?= $e($sourceUrl) ?>" target="_blank" rel="noopener noreferrer"><?= $e($source) ?></a><?php else: ?><?= $e($source) ?><?php endif; ?>
                                <br><?= $e($dataset['license'] ?? 'unknown') ?>
                                <?php if (!empty($dataset['license_url'])): ?> · <a href="<?= $e($dataset['license_url']) ?>" target="_blank" rel="noopener noreferrer">License</a><?php endif; ?>
                                <br><small><?= $e($dataset['attribution'] ?? '') ?></small>
                            </td>
                            <td>
                                <?= $e($statusLabel) ?>
                                <?php if ($validation): ?>
                                    <br><small>Validated <?= (int)($validation['total_checked'] ?? 0) ?>; passed <?= (int)($validation['passed'] ?? 0) ?>; failed <?= (int)($validation['failed'] ?? 0) ?>; duplicates <?= (int)($validation['duplicates'] ?? 0) ?></small>
                                <?php endif; ?>
                                <?php if (!empty($dataset['note'])): ?><br><small><?= $e($dataset['note']) ?></small><?php endif; ?>
                                <?php if (empty($dataset['clinical_approved']) && ($dataset['pipeline'] ?? '') !== 'knowledge'): ?><br><small>Language data only; not clinical evidence.</small><?php endif; ?>
                            </td>
                            <td><?= $e($dataset['last_update'] ?? 'Never') ?></td>
                            <td>
                                <?php if (in_array($statusLabel, ['available','failed','access_or_review_required','access_required','not_eligible'], true)): ?>
                                    <form method="post" style="display:inline">
                                        <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf_token'] ?? '') ?>">
                                        <input type="hidden" name="dataset_id" value="<?= $e($id) ?>">
                                        <button class="btn btn-xs btn-default" name="action" value="download">Download / check access</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (($dataset['records'] ?? 0) > 0): ?>
                                    <form method="post" style="display:inline">
                                        <input type="hidden" name="_csrf" value="<?= $e($_SESSION['csrf_token'] ?? '') ?>">
                                        <input type="hidden" name="dataset_id" value="<?= $e($id) ?>">
                                        <button class="btn btn-xs btn-info" name="action" value="validate">Validate</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <div class="alert alert-info">
            <strong>Access:</strong> Restricted datasets are skipped unless the server has an authorized Hugging Face token and the dataset ID is explicitly listed in <code>MCARE_DATASET_AUTHORIZATIONS</code>. Never place tokens in this page or the repository. No model fine-tuning is performed during downloads or chat.
        </div>
    </div>
</section>
</section>
</div>
<?php include 'inc/footer.php'; include 'inc/scripts.php'; ?>
