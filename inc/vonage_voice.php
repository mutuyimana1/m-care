<?php
declare(strict_types=1);

function mcare_vonage_config(): array
{
    $env = function(string $k): string { return trim((string)(getenv($k) ?: ($_ENV[$k] ?? ''))); };
    $appId = $env('VONAGE_APPLICATION_ID');
    $privateKeyPath = $env('VONAGE_PRIVATE_KEY_PATH');
    $signatureSecret = $env('VONAGE_SIGNATURE_SECRET');
    $apiKey = $env('VONAGE_API_KEY');
    $publicBase = rtrim($env('MCARE_PUBLIC_BASE_URL'), '/');
    $from = preg_replace('/[^0-9]/', '', $env('VONAGE_CALLER_ID'));
    $answerUrl  = $env('VONAGE_ANSWER_URL')   ?: $publicBase.'/voice/answer.php';
    $eventUrl   = $env('VONAGE_EVENT_URL')    ?: $publicBase.'/voice/event.php';
    $fallbackUrl= $env('VONAGE_FALLBACK_URL') ?: $publicBase.'/voice/fallback.php';
    $region     = $env('VONAGE_REGION');
    if ($appId === '' || !is_file($privateKeyPath) || !is_readable($privateKeyPath) || $signatureSecret === '' || $apiKey === '' || $publicBase === '' || !str_starts_with($publicBase, 'https://') || strlen((string)$from) < 7) {
        throw new RuntimeException('Vonage calling is not configured. Set the Application ID, private-key path, API key, webhook signature secret, authorized caller ID, and public HTTPS URL.');
    }
    return compact('appId', 'privateKeyPath', 'signatureSecret', 'apiKey', 'publicBase', 'from', 'answerUrl', 'eventUrl', 'fallbackUrl', 'region');
}

function mcare_vonage_b64url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function mcare_vonage_jwt(array $config): string
{
    $now = time();
    $header = mcare_vonage_b64url(json_encode(['typ'=>'JWT','alg'=>'RS256'], JSON_THROW_ON_ERROR));
    $claims = mcare_vonage_b64url(json_encode(['application_id'=>$config['appId'],'iat'=>$now,'exp'=>$now+300,'jti'=>bin2hex(random_bytes(16))], JSON_THROW_ON_ERROR));
    $input = $header.'.'.$claims;
    $key = openssl_pkey_get_private('file://'.$config['privateKeyPath']);
    if (!$key || !openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Could not sign the Vonage JWT. Check the private-key file and OpenSSL configuration.');
    return $input.'.'.mcare_vonage_b64url($signature);
}

function mcare_vonage_request(array $config, string $method, string $path, ?array $body = null): array
{
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is required for Vonage Voice API requests.');
    $region = trim((string)($config['region'] ?? ''));
    $host   = ($region !== '') ? 'https://'.$region.'.api.vonage.com' : 'https://api.nexmo.com';
    $curl = curl_init($host.'/v1/'.ltrim($path, '/'));
    $headers = ['Authorization: Bearer '.mcare_vonage_jwt($config), 'Accept: application/json'];
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_POSTFIELDS=>$body===null?null:json_encode($body, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    $raw = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($raw === false) throw new RuntimeException('Vonage transport error: '.$error);
    $decoded = json_decode($raw, true);
    return ['http_status'=>$status,'body'=>is_array($decoded)?$decoded:['raw'=>$raw],'raw'=>$raw];
}

function mcare_vonage_verify_webhook(array $config): bool
{
    $authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+([A-Za-z0-9_.-]+)$/i', $authorization, $match)) return false;
    $parts = explode('.', $match[1]);
    if (count($parts)!==3) return false;
    $header = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true);
    $claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
    if (!is_array($header)||!is_array($claims)||($header['alg']??'')!=='HS256'||($claims['api_key']??'')!==$config['apiKey']||!isset($claims['iat'],$claims['exp'])||(int)$claims['exp']<time()||(int)$claims['iat']>time()+60) return false;
    $expected = mcare_vonage_b64url(hash_hmac('sha256', $parts[0].'.'.$parts[1], $config['signatureSecret'], true));
    return hash_equals($expected, $parts[2]);
}

function mcare_vonage_webhook_json(int $status, array $data): never
{
    http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit;
}

function mcare_vonage_get_call(PDO $db, array $config, int $callId): ?array
{
    $query=$db->prepare('SELECT c.*,m.mother_id FROM mcare_outbound_calls c JOIN tbl_mothers m ON m.mother_id=c.mother_id WHERE c.call_id=?');
    $query->execute([$callId]); $call=$query->fetch(PDO::FETCH_ASSOC);
    return $call ?: null;
}

function mcare_vonage_prompt(PDO $db, string $key, string $language): array
{
    static $cache = null;
    if ($cache === null) {
        $f = __DIR__.'/vonage_prompt_cache.php';
        $cache = (is_file($f) ? (include $f) : []) ?: [];
    }
    if (isset($cache[$key][$language])) return $cache[$key][$language];
    $q=$db->prepare('SELECT prompt_text,audio_path FROM ivr_voice_prompts WHERE prompt_key=? AND language=? AND is_active=1 LIMIT 1');
    $q->execute([$key,$language]); $row=$q->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Missing active '.$language.' voice prompt: '.$key);
    return $row;
}

function mcare_vonage_talk_or_stream(PDO $db, array $config, string $key, string $language): array
{
    $prompt=mcare_vonage_prompt($db,$key,$language);
    $audio=(string)($prompt['audio_path']??'');
    if ($audio!=='' && preg_match('~^assets/ivr-prompts/[A-Za-z0-9._-]+\.(wav|mp3|ogg)$~i',$audio)) return ['action'=>'stream','streamUrl'=>[$config['publicBase'].'/'.$audio]];
    if ($language==='rw') throw new RuntimeException('Kinyarwanda needs approved uploaded audio prompts; Vonage Voice TTS does not support Kinyarwanda.');
    if (trim((string)$prompt['prompt_text'])==='') throw new RuntimeException('The English prompt has no text or audio.');
    return ['action'=>'talk','text'=>(string)$prompt['prompt_text'],'language'=>'en-US'];
}

function mcare_vonage_input_action(array $config, int $callId, string $step, string $token, string $lang, string $script): array
{
    $q='call_id='.$callId.'&step='.rawurlencode($step).'&token='.rawurlencode($token).'&lang='.rawurlencode($lang).'&script='.rawurlencode($script);
    return ['action'=>'input','type'=>['dtmf'],'dtmf'=>['maxDigits'=>1,'timeOut'=>8],'eventUrl'=>[$config['publicBase'].'/voice/input.php?'.$q]];
}

function mcare_vonage_ncco_for_step(PDO $db, array $config, array $call, string $step, string $token, string $lang, string $script): array
{
    $language=$lang==='rw'?'rw':'en';
    if ($step==='welcome') {
        $actions=[mcare_vonage_talk_or_stream($db,$config,'outbound_welcome',$language)];
        if($script==='danger_signs')$actions[]=mcare_vonage_talk_or_stream($db,$config,'outbound_general_info',$language);
        $actions[]=mcare_vonage_talk_or_stream($db,$config,'outbound_vonage_menu',$language);
        $actions[]=mcare_vonage_input_action($config,(int)$call['call_id'],'main',$token,$lang,$script);
        return $actions;
    }
    if ($step==='general') return [mcare_vonage_talk_or_stream($db,$config,'outbound_general_info',$language),mcare_vonage_talk_or_stream($db,$config,'outbound_callback_ack',$language),mcare_vonage_input_action($config,(int)$call['call_id'],'followup',$token,$lang,$script)];
    if ($step==='urgent') return [mcare_vonage_talk_or_stream($db,$config,'outbound_general_info',$language),mcare_vonage_talk_or_stream($db,$config,'outbound_callback_ack',$language),['action'=>'hangup']];
    if ($step==='followup') return [mcare_vonage_talk_or_stream($db,$config,'outbound_goodbye',$language),['action'=>'hangup']];
    return [mcare_vonage_talk_or_stream($db,$config,'outbound_invalid',$language),mcare_vonage_input_action($config,(int)$call['call_id'],'main',$token,$lang,$script)];
}

function mcare_vonage_public_ncco(PDO $db, array $config, array $call, string $step, string $token='', string $lang='', string $script=''): array
{
    $lang=$lang!==''?$lang:(string)($call['language']??'en');
    $script=$script!==''?$script:(string)($call['ivr_script_key']??'maternal_wellbeing');
    return mcare_vonage_ncco_for_step($db,$config,$call,$step,$token,$lang,$script);
}
