<?php
declare(strict_types=1);
require_once __DIR__.'/inc/connect.php';
require_once __DIR__.'/inc/auth.php';
if ((int)($_SESSION['log_role'] ?? 0) !== 1) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Admin only']); exit; }
$q = $db->query("SELECT prompt_key, language, prompt_text, audio_path FROM ivr_voice_prompts WHERE prompt_key LIKE 'outbound_%' AND is_active=1");
$cache = [];
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r)
    $cache[$r['prompt_key']][$r['language']] = ['prompt_text'=>$r['prompt_text'],'audio_path'=>$r['audio_path']];
$file = __DIR__.'/inc/vonage_prompt_cache.php';
file_put_contents($file, '<?php return '.var_export($cache, true).';'.PHP_EOL, LOCK_EX);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok'=>true,'prompts'=>count($cache)]);
