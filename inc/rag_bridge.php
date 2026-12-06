<?php
/**
 * inc/rag_bridge.php — PHP bridge to the Python RAG service.
 *
 * Provides thin wrappers around the RAG service HTTP API.
 * Falls back gracefully when the service is unavailable.
 */

function rag_service_url(): string
{
    return rtrim((string)(getenv('MCARE_RAG_SERVICE_URL') ?: 'http://127.0.0.1:8001'), '/');
}

function rag_service_token(): string
{
    return (string)(getenv('MCARE_RAG_TOKEN') ?: '');
}

function rag_service_available(): bool
{
    if (!function_exists('curl_init')) return false;
    $token = rag_service_token();
    if ($token === '') return false;
    // Cache result in session for 60 s to avoid blocking every chat message.
    $cacheKey = 'rag_avail_' . md5(rag_service_url());
    $cached = $_SESSION[$cacheKey] ?? null;
    if (is_array($cached) && isset($cached['ts']) && (time() - (int)$cached['ts']) < 60) {
        return (bool)$cached['ok'];
    }
    $ch = curl_init(rag_service_url() . '/health');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 600,
        CURLOPT_TIMEOUT_MS => 1200,
        CURLOPT_NOSIGNAL => 1,
    ]);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $ok = is_string($body) && $status === 200 && (json_decode($body, true)['status'] ?? '') === 'ok';
    $_SESSION[$cacheKey] = ['ok' => $ok, 'ts' => time()];
    return $ok;
}

/**
 * Send a question to the RAG service and return the response array.
 * Returns null on failure.
 */
function rag_chat(
    string $question,
    string $language,
    array $conversationHistory = [],
    array $patientContext = [],
    array $approvedKnowledge = []
): ?array {
    if (!function_exists('curl_init')) return null;
    $token = rag_service_token();
    if ($token === '') return null;

    $payload = [
        'question'             => mb_substr($question, 0, 2000, 'UTF-8'),
        'language_hint'        => in_array($language, ['en', 'rw'], true) ? $language : 'auto',
        'conversation_history' => array_slice($conversationHistory, -6),
        'patient_context'      => $patientContext,
        'approved_knowledge'   => array_slice($approvedKnowledge, 0, 50),
    ];

    $ch = curl_init(rag_service_url() . '/v1/chat');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body   = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($body) || $status < 200 || $status >= 300) {
        error_log('M-CARE RAG chat request failed; HTTP ' . $status);
        return null;
    }
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}

/**
 * Fetch dataset status from the RAG service for the admin page.
 */
function rag_status(): ?array
{
    if (!function_exists('curl_init')) return null;
    $token = rag_service_token();
    if ($token === '') return null;

    $ch = curl_init(rag_service_url() . '/v1/status');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body   = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($body) || $status !== 200) return null;
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}

/**
 * Trigger a (re)index of all downloaded datasets.
 */
function rag_trigger_index(bool $force = false): ?array
{
    if (!function_exists('curl_init')) return null;
    $token = rag_service_token();
    if ($token === '') return null;

    $ch = curl_init(rag_service_url() . '/v1/index');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['force' => $force]),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body   = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($body) || $status < 200 || $status >= 300) return null;
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}

/**
 * Queue a registered dataset download in the private RAG service.
 */
function rag_trigger_download(?string $datasetId = null, bool $force = false): ?array
{
    if (!function_exists('curl_init')) return null;
    $token = rag_service_token();
    if ($token === '') return null;

    $payload = ['force' => $force];
    if ($datasetId !== null) $payload['dataset_id'] = $datasetId;
    $ch = curl_init(rag_service_url() . '/v1/datasets/download');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($body) || $status < 200 || $status >= 300) return null;
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}

/**
 * Run the registered dataset validator through the private RAG service.
 */
function rag_validate_dataset(string $datasetId): ?array
{
    if (!function_exists('curl_init')) return null;
    $token = rag_service_token();
    if ($token === '') return null;
    $ch = curl_init(rag_service_url() . '/v1/datasets/validate');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['dataset_id' => $datasetId]),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($body) || $status < 200 || $status >= 300) return null;
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}
