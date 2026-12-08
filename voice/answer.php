<?php
declare(strict_types=1);
// Load env + vonage helpers without session overhead for speed
require_once dirname(__DIR__).'/inc/vonage_voice.php';

// Load .env manually (same logic as connect.php but no DB/session)
$localEnvFile = dirname(__DIR__).'/.env';
if (is_file($localEnvFile)) {
    foreach (file($localEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v);
        if ($k === '' || (getenv($k) !== false && getenv($k) !== '')) continue;
        putenv($k.'='.$v); $_ENV[$k] = $v;
    }
}

try {
    $config = mcare_vonage_config();
    $callId  = (int)($_GET['call_id'] ?? 0);
    $token   = (string)($_GET['token'] ?? '');
    $lang    = in_array((string)($_GET['lang'] ?? ''), ['rw','en'], true) ? (string)$_GET['lang'] : 'en';
    $script  = preg_replace('/[^a-z0-9_]/', '', (string)($_GET['script'] ?? 'maternal_wellbeing')) ?: 'maternal_wellbeing';

    if ($callId < 1 || strlen($token) < 32) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"error":"Call not found"}';
        exit;
    }

    // Build NCCO entirely from prompt cache — no DB needed
    $stub = ['call_id' => $callId, 'language' => $lang, 'ivr_script_key' => $script, 'vonage_uuid' => ''];
    // Pass a dummy PDO-like null; mcare_vonage_prompt uses static cache first
    // We need a real PDO only as fallback — connect lazily
    $db = null;
    $ncco = (function() use ($config, $stub, $lang, $script, $token, $callId, &$db): array {
        // Inline prompt fetch using cache only (no DB)
        $cacheFile = __DIR__.'/../inc/vonage_prompt_cache.php';
        $cache = is_file($cacheFile) ? (include $cacheFile) : [];
        $talkOrStream = function(string $key) use ($cache, $config, $lang): array {
            $row = $cache[$key][$lang] ?? null;
            if (!$row && $lang === 'rw') throw new RuntimeException('Missing Kinyarwanda prompt: '.$key);
            if (!$row) throw new RuntimeException('Missing prompt: '.$key);
            $audio = (string)($row['audio_path'] ?? '');
            if ($audio !== '' && preg_match('~^assets/ivr-prompts/[A-Za-z0-9._-]+\.(wav|mp3|ogg)$~i', $audio))
                return ['action'=>'stream','streamUrl'=>[$config['publicBase'].'/'.$audio]];
            if ($lang === 'rw') throw new RuntimeException('Kinyarwanda requires uploaded audio prompts.');
            if (trim((string)$row['prompt_text']) === '') throw new RuntimeException('Prompt has no text: '.$key);
            return ['action'=>'talk','text'=>(string)$row['prompt_text'],'language'=>'en-US'];
        };
        $inputQ = 'call_id='.$callId.'&step=main&token='.rawurlencode($token).'&lang='.rawurlencode($lang).'&script='.rawurlencode($script);
        $input = ['action'=>'input','type'=>['dtmf'],'dtmf'=>['maxDigits'=>1,'timeOut'=>8],'eventUrl'=>[$config['publicBase'].'/voice/input.php?'.$inputQ]];
        $actions = [$talkOrStream('outbound_welcome')];
        if ($script === 'danger_signs') $actions[] = $talkOrStream('outbound_general_info');
        $actions[] = $talkOrStream('outbound_vonage_menu');
        $actions[] = $input;
        return $actions;
    })();

    $body = json_encode($ncco, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('Content-Length: '.strlen($body));
    echo $body;

    // Flush response to Vonage immediately
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    else { if (ob_get_level()) ob_end_flush(); flush(); }

    // DB update after response is already sent
    require_once dirname(__DIR__).'/inc/connect.php';
    $raw = file_get_contents('php://input') ?: '';
    $payload = json_decode($raw, true) ?: [];
    $call = voice_find_call($db, $payload, $callId);
    if ($call) {
        $uuid = (string)($payload['uuid'] ?? '');
        if ($uuid !== '' && empty($call['vonage_uuid']))
            $db->prepare('UPDATE mcare_outbound_calls SET vonage_uuid=?,status=CASE WHEN status IN (\'pending\',\'initiating\',\'ringing\') THEN \'answered\' ELSE status END,answered_at=COALESCE(answered_at,CURRENT_TIMESTAMP) WHERE call_id=?')->execute([$uuid, $callId]);
    }
} catch (Throwable $e) {
    error_log('Vonage answer webhook failed: '.$e->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'IVR instructions unavailable']);
    }
}
