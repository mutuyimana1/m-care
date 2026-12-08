<?php
declare(strict_types=1);
require_once __DIR__.'/inc/connect.php';
require_once __DIR__.'/inc/auth.php';
require_once __DIR__.'/inc/vonage_voice.php';

function vonage_api_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function vonage_staff_can_access(PDO $db, int $motherId, int $role, int $user, int $facility): bool
{
    $sql = 'SELECT 1 FROM tbl_mothers WHERE mother_id=? AND is_active=1';
    $args = [$motherId];
    if ($role === 3) { $sql .= ' AND chw_id=?'; $args[] = $user; }
    elseif ($role === 2) { if ($facility < 1) return false; $sql .= ' AND facility_id=?'; $args[] = $facility; }
    elseif ($role !== 1) return false;
    $q = $db->prepare($sql); $q->execute($args);
    return (bool)$q->fetchColumn();
}

function vonage_rwanda_e164(string $phone): ?string
{
    $phone = preg_replace('/[\s().-]+/', '', $phone);
    if (preg_match('/^0(7[0-9]{8})$/', $phone, $m)) return '+250' . $m[1];
    if (preg_match('/^\+?250(7[0-9]{8})$/', $phone, $m)) return '+250' . $m[1];
    return null;
}

function vonage_test_e164(string $phone): ?string
{
    $phone = preg_replace('/[^0-9+]/', '', $phone);
    if ($phone === '') return null;
    // Rwanda 07xxxxxxxx → 2507xxxxxxxx
    if (preg_match('/^0(7[0-9]{8})$/', $phone, $m)) return '250' . $m[1];
    // Already has country code with or without +
    return ltrim($phone, '+') ?: null;
}

// Clear any aborted transaction from pooled connection
try { $db->exec('ROLLBACK'); } catch (Throwable $_) {}

$role = (int)($_SESSION['log_role'] ?? 0);
$user = (int)($_SESSION['u_id'] ?? 0);
$facility = (int)($_SESSION['facility_id'] ?? 0);

if (!in_array($role, [1, 2, 3], true))
    vonage_api_json(['ok' => false, 'error' => 'Not authorized to place real calls.'], 403);

$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

try {
    // GET history
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'history') {
        $motherId = (int)($_GET['mother_id'] ?? 0);
        if ($motherId < 1 || !vonage_staff_can_access($db, $motherId, $role, $user, $facility))
            vonage_api_json(['ok' => false, 'error' => 'Woman record not found.'], 404);
        $q = $db->prepare("SELECT call_id,call_uuid AS local_call_id,vonage_uuid,purpose,ivr_script_key,language,status,started_at,answered_at,ended_at,duration_seconds,retry_count,failure_reason,created_at FROM mcare_outbound_calls WHERE mother_id=? AND purpose='vonage_ivr' ORDER BY call_id DESC LIMIT 30");
        $q->execute([$motherId]);
        $calls = $q->fetchAll(PDO::FETCH_ASSOC);
        $r = $db->prepare('SELECT step_key,digits,timed_out,received_at FROM mcare_vonage_ivr_responses WHERE call_id=? ORDER BY received_at');
        foreach ($calls as &$call) { $r->execute([$call['call_id']]); $call['responses'] = $r->fetchAll(PDO::FETCH_ASSOC); } unset($call);
        vonage_api_json(['ok' => true, 'calls' => $calls]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $action !== 'start')
        vonage_api_json(['ok' => false, 'error' => 'Unknown action.'], 404);

    $motherId  = (int)($_POST['mother_id'] ?? 0);
    $language  = (string)($_POST['language'] ?? 'en');
    $script    = (string)($_POST['ivr_script_key'] ?? 'maternal_wellbeing');
    $retryOf   = (int)($_POST['retry_of'] ?? 0);

    if ($motherId < 1 || !in_array($language, ['en', 'rw'], true))
        vonage_api_json(['ok' => false, 'error' => 'Select a woman and English or Kinyarwanda.'], 422);

    try { $config = mcare_vonage_config(); }
    catch (Throwable $e) { vonage_api_json(['ok' => false, 'error' => $e->getMessage()], 503); }

    if (!preg_match('~^https://[^/]+(?:/[^?#]*)?$~i', $config['publicBase']))
        vonage_api_json(['ok' => false, 'error' => 'MCARE_PUBLIC_BASE_URL must be a public HTTPS URL.'], 503);

    $scriptQ = $db->prepare('SELECT script_key FROM mcare_vonage_ivr_scripts WHERE script_key=? AND is_active=TRUE');
    $scriptQ->execute([$script]);
    if (!$scriptQ->fetchColumn())
        vonage_api_json(['ok' => false, 'error' => 'Choose an approved active IVR script.'], 422);

    foreach (['outbound_welcome','outbound_vonage_menu','outbound_general_info','outbound_callback_ack','outbound_goodbye','outbound_invalid'] as $prompt) {
        try {
            $p = mcare_vonage_prompt($db, $prompt, $language);
            if ($language === 'rw' && (!preg_match('~^assets/ivr-prompts/[a-f0-9]{24}\.wav$~i', (string)($p['audio_path'] ?? '')) || !is_file(__DIR__ . '/' . (string)$p['audio_path'])))
                throw new RuntimeException('Approved Kinyarwanda WAV prompts must be uploaded before live calls.');
        } catch (Throwable $e) { vonage_api_json(['ok' => false, 'error' => $e->getMessage()], 503); }
    }

    // Calling hours — skipped in test mode
    $testMode = (($_ENV['MCARE_TEST_MODE'] ?? getenv('MCARE_TEST_MODE')) === '1');
    if (!$testMode) {
        $localNow = new DateTimeImmutable('now', new DateTimeZone('Africa/Kigali'));
        $open  = (int)(($_ENV['MCARE_CALLING_HOUR_START'] ?? getenv('MCARE_CALLING_HOUR_START')) ?: 8);
        $close = (int)(($_ENV['MCARE_CALLING_HOUR_END']   ?? getenv('MCARE_CALLING_HOUR_END'))   ?: 18);
        if ($open < 7 || $close > 20 || $close <= $open)
            vonage_api_json(['ok' => false, 'error' => 'Calling-hour configuration is invalid.'], 503);
        if ((int)$localNow->format('G') < $open || (int)$localNow->format('G') >= $close)
            vonage_api_json(['ok' => false, 'error' => "Calls can be started between {$open}:00 and {$close}:00 Kigali time."], 422);
    }

    $db->beginTransaction();

    $lock = $db->prepare('SELECT mother_id,phone FROM tbl_mothers WHERE mother_id=? AND is_active=1 FOR UPDATE');
    $lock->execute([$motherId]);
    $mother = $lock->fetch(PDO::FETCH_ASSOC);
    if (!$mother || !vonage_staff_can_access($db, $motherId, $role, $user, $facility)) {
        $db->rollBack();
        vonage_api_json(['ok' => false, 'error' => 'Woman record not found in your assigned scope.'], 404);
    }

    if (!$testMode) {
        $consentQ = $db->prepare("SELECT consent_status,consented_at FROM mcare_call_consent WHERE mother_id=? FOR UPDATE");
        $consentQ->execute([$motherId]);
        $consent = $consentQ->fetch(PDO::FETCH_ASSOC);
        if (!$consent || $consent['consent_status'] !== 'granted' || empty($consent['consented_at'])) {
            $db->rollBack();
            vonage_api_json(['ok' => false, 'error' => 'Recorded consent for automated calls is required.'], 403);
        }
    }

    $number = $testMode
        ? vonage_test_e164((string)$mother['phone'])
        : vonage_rwanda_e164((string)$mother['phone']);
    if (!$number) {
        $db->rollBack();
        vonage_api_json(['ok' => false, 'error' => $testMode ? 'No phone number on this record.' : 'The registered phone must be a Rwanda mobile number such as 0788123456.'], 422);
    }

    $retryCount = 0;
    if ($retryOf > 0) {
        $oldQ = $db->prepare("SELECT call_id,status,retry_count,ivr_script_key,language FROM mcare_outbound_calls WHERE call_id=? AND mother_id=? AND purpose='vonage_ivr' FOR UPDATE");
        $oldQ->execute([$retryOf, $motherId]);
        $old = $oldQ->fetch(PDO::FETCH_ASSOC);
        $latest = $db->prepare("SELECT MAX(call_id) FROM mcare_outbound_calls WHERE mother_id=? AND purpose='vonage_ivr'");
        $latest->execute([$motherId]);
        if (!$old || (int)$latest->fetchColumn() !== $retryOf || !in_array($old['status'], ['busy','no_answer','failed'], true) || (int)$old['retry_count'] >= 2) {
            $db->rollBack();
            vonage_api_json(['ok' => false, 'error' => 'This call is not eligible for retry.'], 409);
        }
        $retryCount = (int)$old['retry_count'] + 1;
        $script = $old['ivr_script_key'];
        $language = $old['language'];
        $db->prepare('UPDATE mcare_outbound_calls SET retry_count=? WHERE call_id=?')->execute([$retryCount, $retryOf]);
    } else {
        // In test mode only block truly active calls, not the 24-hour cooldown
        $dupeWhere = $testMode
            ? "status IN ('pending','queued','initiating','ringing','answered','in_progress')"
            : "(status IN ('pending','queued','initiating','ringing','answered','in_progress') OR created_at>=DATE_SUB(CURRENT_TIMESTAMP,INTERVAL 24 HOUR))";
        $dupe = $db->prepare("SELECT call_id FROM mcare_outbound_calls WHERE mother_id=? AND ($dupeWhere) LIMIT 1");
        $dupe->execute([$motherId]);
        if ($dupe->fetchColumn()) {
            $db->rollBack();
            vonage_api_json(['ok' => false, 'error' => 'A live call is already active for this woman.'], 409);
        }
    }

    $active = (int)$db->query("SELECT COUNT(*) FROM mcare_outbound_calls WHERE status IN ('pending','initiating','ringing','answered','in_progress')")->fetchColumn();
    if ($active >= max(1, min(10, (int)(getenv('MCARE_VONAGE_MAX_CONCURRENT') ?: 2)))) {
        $db->rollBack();
        vonage_api_json(['ok' => false, 'error' => 'Vonage outbound concurrency limit reached.'], 429);
    }

    $localUuid = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0,65535), random_int(0,65535), random_int(0,65535), (random_int(0,4095)|0x4000), (random_int(0,16383)|0x8000), random_int(0,65535), random_int(0,65535), random_int(0,65535));
    $webhookToken = bin2hex(random_bytes(32));
    $webhookQuery = 'call_id=CALL_ID&token=' . rawurlencode($webhookToken) . '&lang=' . rawurlencode($language) . '&script=' . rawurlencode($script);

    $insert = $db->prepare("INSERT INTO mcare_outbound_calls(call_uuid,webhook_token_hash,mother_id,destination_number,purpose,language,status,ivr_script_key,retry_count,initiated_by,started_at) VALUES(?,?,?,?,'vonage_ivr',?,'pending',?,?,?,CURRENT_TIMESTAMP)");
    $insert->execute([$localUuid, hash('sha256', $webhookToken), $motherId, $number, $language, $script, $retryCount, $user]);
    $callId = (int)$db->lastInsertId();
    $db->commit();

    $webhookQuery = str_replace('CALL_ID', (string)$callId, $webhookQuery);

    $request = [
        'to'            => [['type' => 'phone', 'number' => $number]],
        'from'          => ['type' => 'phone', 'number' => $config['from']],
        'answer_url'    => [$config['answerUrl']   . '?' . $webhookQuery],
        'answer_method' => 'GET',
        'event_url'     => [$config['eventUrl']    . '?' . $webhookQuery],
        'event_method'  => 'POST',
        'ringing_timer' => 35,
        'length_timer'  => 300,
    ];

    try {
        $response = mcare_vonage_request($config, 'POST', 'calls/', $request);
        if ($response['http_status'] < 200 || $response['http_status'] >= 300) {
            $message = substr(trim((string)($response['body']['title'] ?? $response['body']['detail'] ?? $response['body']['error_title'] ?? $response['body']['error'] ?? $response['raw'])), 0, 240);
            $db->prepare("UPDATE mcare_outbound_calls SET status='failed',ended_at=CURRENT_TIMESTAMP,failure_reason=? WHERE call_id=?")->execute([$message ?: 'Vonage rejected call request', $callId]);
            $db->prepare("INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,'vonage_rejected',?)")->execute([$callId, $message]);
            vonage_api_json(['ok' => false, 'call_id' => $callId, 'provider_http_status' => $response['http_status'], 'provider_response' => $response['body'], 'error' => $message ?: 'Vonage rejected the outbound call.'], 502);
        }
        $providerUuid = (string)($response['body']['uuid'] ?? '');
        if (!preg_match('/^[a-f0-9-]{32,36}$/i', $providerUuid))
            throw new RuntimeException('Vonage returned no call UUID. Check the Vonage request log.');
        $db->prepare("UPDATE mcare_outbound_calls SET vonage_uuid=?,status=CASE WHEN status='pending' THEN 'initiating' ELSE status END WHERE call_id=?")->execute([$providerUuid, $callId]);
        $db->prepare("INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,'vonage_accepted',?)")->execute([$callId, 'Vonage accepted call request']);
        vonage_api_json(['ok' => true, 'call_id' => $callId, 'vonage_uuid' => $providerUuid, 'status' => 'initiating', 'provider_response' => $response['body'], 'message' => 'Vonage accepted the call request.'], 200);
    } catch (Throwable $e) {
        $message = substr($e->getMessage(), 0, 240);
        $db->prepare("UPDATE mcare_outbound_calls SET status='failed',ended_at=CURRENT_TIMESTAMP,failure_reason=? WHERE call_id=? AND status='pending'")->execute([$message, $callId]);
        $db->prepare("INSERT INTO mcare_outbound_call_events(call_id,event_type,event_detail) VALUES(?,'vonage_transport_error',?)")->execute([$callId, $message]);
        error_log('M-CARE Vonage call request: ' . $message);
        vonage_api_json(['ok' => false, 'call_id' => $callId, 'error' => $message], 502);
    }

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('M-CARE Vonage call API: ' . $e->getMessage());
    vonage_api_json(['ok' => false, 'error' => $e->getMessage()], 500);
}
