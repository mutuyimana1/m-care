<?php
/** Configurable multilingual response generation for the existing M-CARE chatbot.
 * Emergency routing remains in mother_assistant.php and must run before this file.
 */
require_once __DIR__ . '/rag_bridge.php';

function mcare_llm_enabled(): bool
{
    $provider = strtolower(trim((string)(getenv('MCARE_LLM_PROVIDER') ?: '')));
    if ($provider === 'ollama') return trim((string)(getenv('MCARE_LLM_BASE_URL') ?: '')) !== '';
    return in_array($provider, ['openai', 'gemini', 'anthropic'], true)
        && trim((string)(getenv('MCARE_LLM_API_KEY') ?: '')) !== '';
}

function mcare_llm_retrieve_knowledge(PDO $db, string $question, string $language, int $limit = 5): array
{
    $terms = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stop = ['the','and','for','with','what','when','where','how','does','should','can','you','your','about','from','are','is','have','has','need','want','tell','please','this','that','ese','mbese','ni','mu','ku','wa','ya','na','ko','iki','ikihe','ninde','nigute','ryari'];
    $terms = array_values(array_unique(array_filter($terms, static fn($word) => mb_strlen($word, 'UTF-8') >= 3 && !in_array($word, $stop, true))));
    $candidates = [];
    if (!$terms) return ['items'=>[],'sources'=>[]];
    $queries = [];
    try {
        $columns = $db->query('SHOW COLUMNS FROM tbl_ai_knowledge_documents')->fetchAll(PDO::FETCH_COLUMN);
        $has = array_fill_keys($columns, true);
        $fields = ['d.title','d.source_organization AS source','d.version','d.language','d.content_body AS body'];
        foreach (['source_url','publication_date','clinical_topic','attribution','reviewer_role'] as $optional) {
            $fields[] = isset($has[$optional]) ? 'd.'.$optional : "'' AS ".$optional;
        }
        $filters = ["d.approval_status='approved'",'d.approved_by IS NOT NULL','u.log_role=2','d.language=?'];
        foreach (['reviewer_role','source_url','publication_date','clinical_topic','attribution'] as $requiredProvenance) {
            if (isset($has[$requiredProvenance])) $filters[] = "d.$requiredProvenance IS NOT NULL AND d.$requiredProvenance<>''";
        }
        foreach (['effective_at','review_due_at'] as $dateField) {
            if (isset($has[$dateField])) $filters[] = "(d.$dateField IS NULL OR d.$dateField".($dateField==='effective_at'?'<=':'>=')."CURRENT_DATE)";
        }
        $queries[] = ['SELECT '.implode(',',$fields).' FROM tbl_ai_knowledge_documents d JOIN tbl_users u ON u.u_id=d.approved_by WHERE '.implode(' AND ',$filters).' ORDER BY d.approved_at DESC LIMIT 100',[$language]];
    } catch (Throwable $e) {
        error_log('M-CARE knowledge schema lookup failed: '.$e->getMessage());
    }
    foreach ($queries as [$sql, $params]) {
        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $title = (string)$row['title'];
                $body = trim((string)$row['body']);
                if ($body === '') continue;
                $titleNorm = mb_strtolower($title, 'UTF-8');
                $haystack = mb_strtolower($title . ' ' . $body, 'UTF-8');
                $score = 0;
                foreach ($terms as $term) {
                    if (mb_strpos($titleNorm, $term) !== false) $score += 3;
                    elseif (mb_strpos($haystack, $term) !== false) $score++;
                }
                if ($score > 0) $candidates[] = [
                    'title'=>$title,
                    'source'=>(string)$row['source'],
                    'source_url'=>(string)($row['source_url']??''),
                    'publication_date'=>(string)($row['publication_date']??''),
                    'version'=>(string)($row['version']??''),
                    'clinical_topic'=>(string)($row['clinical_topic']??''),
                    'attribution'=>(string)($row['attribution']??''),
                    'reviewer_role'=>(string)($row['reviewer_role']??''),
                    'review_status'=>'approved',
                    'language'=>(string)$row['language'],
                    'body'=>mb_substr($body,0,500,'UTF-8'),
                    'score'=>$score,
                ];
            }
        } catch (Throwable $e) {
            error_log('M-CARE knowledge retrieval query failed: ' . $e->getMessage());
        }
    }
    usort($candidates, static fn($a,$b) => ($b['score'] <=> $a['score']));
    $selected = array_slice($candidates, 0, max(1, min(8, $limit)));
    return ['items'=>$selected,'sources'=>array_values(array_unique(array_column($selected,'title')))];
}

function mcare_llm_request(string $provider, string $system, array $messages): ?string
{
    if (!function_exists('curl_init')) return null;
    $model = trim((string)(getenv('MCARE_LLM_MODEL') ?: ''));
    $base = rtrim((string)(getenv('MCARE_LLM_BASE_URL') ?: ''), '/');
    $key = (string)(getenv('MCARE_LLM_API_KEY') ?: '');
    if ($provider === 'openai' || $provider === 'ollama') {
        if ($model === '') return null;
        if ($provider === 'openai') $base = $base !== '' ? $base : 'https://api.openai.com/v1';
        $payload = ['model'=>$model,'messages'=>array_merge([['role'=>'system','content'=>$system]],$messages),'temperature'=>0.25,'max_tokens'=>450];
        $headers = ['Content-Type: application/json'];
        if ($provider === 'openai') $headers[] = 'Authorization: Bearer ' . $key;
        $url = $provider === 'ollama' && !str_ends_with($base, '/v1') ? $base . '/api/chat' : $base . '/chat/completions';
        if ($provider === 'ollama' && !str_ends_with($base, '/v1')) {
            $payload['stream'] = false;
            $payload['think'] = false;
            $payload['options'] = ['num_predict'=>64,'num_ctx'=>2048,'num_thread'=>4,'num_batch'=>512];
        }
        $body = mcare_llm_http($url, $headers, $payload);
        $json = is_string($body) ? json_decode($body, true) : null;
        if ($provider === 'ollama' && !str_ends_with($base, '/v1')) {
            $raw = trim((string)($json['message']['content'] ?? ''));
        } else {
            $raw = trim((string)($json['choices'][0]['message']['content'] ?? ''));
        }
        // Strip qwen3 <think>...</think> blocks
        $raw = preg_replace('/<think>[\s\S]*?<\/think>/i', '', $raw) ?? $raw;
        return trim($raw) ?: null;
    }
    if ($provider === 'anthropic') {
        if ($model === '' || $key === '') return null;
        $payload = ['model'=>$model,'system'=>$system,'messages'=>$messages,'max_tokens'=>700,'temperature'=>0.35];
        $body = mcare_llm_http($base !== '' ? $base : 'https://api.anthropic.com/v1/messages', ['Content-Type: application/json','x-api-key: '.$key,'anthropic-version: 2023-06-01'], $payload);
        $json = is_string($body) ? json_decode($body, true) : null;
        foreach (($json['content'] ?? []) as $part) if (($part['type'] ?? '') === 'text') return trim((string)$part['text']) ?: null;
    }
    if ($provider === 'gemini') {
        if ($model === '' || $key === '') return null;
        $base = $base !== '' ? $base : 'https://generativelanguage.googleapis.com/v1beta';
        $contents = [];
        foreach ($messages as $message) $contents[] = ['role'=>$message['role']==='assistant'?'model':'user','parts'=>[['text'=>$message['content']]]];
        $payload = ['systemInstruction'=>['parts'=>[['text'=>$system]]],'contents'=>$contents,'generationConfig'=>['temperature'=>0.35,'maxOutputTokens'=>700]];
        $url = $base . '/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($key);
        $body = mcare_llm_http($url, ['Content-Type: application/json'], $payload);
        $json = is_string($body) ? json_decode($body, true) : null;
        return trim((string)($json['candidates'][0]['content']['parts'][0]['text'] ?? '')) ?: null;
    }
    return null;
}

/** Translate staff-authored nutrition text with the configured Gemini/LLM provider. */
function mcare_llm_translate_nutrition(string $title, string $body, string $sourceLanguage, string $targetLanguage): ?array
{
    if (!mcare_llm_enabled() || !in_array($sourceLanguage, ['en','rw'], true) || !in_array($targetLanguage, ['en','rw'], true) || $sourceLanguage === $targetLanguage) return null;
    $provider = strtolower(trim((string)getenv('MCARE_LLM_PROVIDER')));
    $sourceName = $sourceLanguage === 'rw' ? 'Kinyarwanda' : 'English';
    $targetName = $targetLanguage === 'rw' ? 'Kinyarwanda' : 'English';
    $system = "Translate maternal nutrition education from {$sourceName} to {$targetName}. Preserve the original meaning and all health details; do not add, remove, or infer advice. Return only a valid JSON object with string keys title and content_body.";
    $message = json_encode(['title'=>$title,'content_body'=>$body], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    $response = mcare_llm_request($provider, $system, [['role'=>'user','content'=>$message]]);
    if ($response === null) return null;
    $response = preg_replace('/^```(?:json)?\s*|\s*```$/mi', '', trim($response));
    $translated = json_decode((string)$response, true);
    if (!is_array($translated)) return null;
    $translatedTitle = trim((string)($translated['title'] ?? ''));
    $translatedBody = trim((string)($translated['content_body'] ?? ''));
    if ($translatedTitle === '' || $translatedBody === '' || mb_strlen($translatedTitle,'UTF-8') > 200) return null;
    return ['title'=>$translatedTitle,'content_body'=>$translatedBody];
}

function mcare_llm_http(string $url, array $headers, array $payload): ?string
{
    $ch = curl_init($url);
    $timeout=max(4,min(120,(int)(getenv('MCARE_LLM_TIMEOUT_SECONDS')?:120)));
    curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>$timeout,CURLOPT_SSL_VERIFYPEER=>true]);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false || $status < 200 || $status >= 300) error_log('M-CARE LLM request failed; HTTP ' . $status . ': ' . curl_error($ch));
    curl_close($ch);
    return is_string($body) && $status >= 200 && $status < 300 ? $body : null;
}

function mcare_llm_generate_reply(PDO $db, string $question, string $language, array $state, int $conversationId): ?array
{
    $phpLlmEnabled = mcare_llm_enabled();
    $ragServiceReady = rag_service_available();
    if (!$phpLlmEnabled && !$ragServiceReady) return null;
    $provider = strtolower(trim((string)getenv('MCARE_LLM_PROVIDER')));
    $retrieval = mcare_llm_retrieve_knowledge($db, $question, $language, 2);
    $reportedSymptoms = array_map(static fn(array $symptom): array => array_filter([
        'name'=>$symptom['name']??null,
        'onset'=>$symptom['onset']??null,
        'severity'=>$symptom['reported_severity']??null,
        'duration'=>$symptom['duration']??null,
        'worsening'=>$symptom['worsening']??null,
        'status'=>$symptom['status']??null,
        'associated_symptoms'=>$symptom['associated_symptoms']??null,
    ],static fn($value): bool => $value!==null&&$value!==''&&$value!==[]),$state['reported_symptoms']??[]);
    $lastIntents=$state['last_extracted']['intent']??[];
    $urgentContext=mcare_chat_has_recent_urgent_context($state);
    $lastExtraction=$state['last_extracted']??[];
    $hasClinicalUpdate=!empty($lastExtraction['symptoms'])||!empty($lastExtraction['negated_symptoms'])||!empty($lastExtraction['reported_severity'])||!empty($lastExtraction['time_reference'])||!empty($lastExtraction['pregnancy_status_reported'])||($lastExtraction['worsening']??null)!==null;
    $useClinicalContext=$hasClinicalUpdate||$urgentContext||array_intersect($lastIntents,['maternal_question','help_request','discomfort']);
    $context=['language'=>$language==='rw'?'Kinyarwanda':'English'];
    if($useClinicalContext){
        $context['patient_status']=$state['patient_context']['status']??'unknown';
        $context['symptoms']=$reportedSymptoms;
        $context['missing_information']=array_slice($state['missing_information']??[],0,4);
        $context['asked_questions']=array_slice($state['asked_questions']??[],-4);
        $context['pending_question']=$state['pending_question']??null;
        if($urgentContext){$context['urgent_cues']=$state['urgent_cues']??[];$context['care_team_notified']=!empty($state['urgent_team_notified']);}
    }
    $knowledge = [];
    foreach ($retrieval['items'] as $item) $knowledge[] = [
        'title'=>$item['title'],
        'source'=>$item['source'],
        'source_url'=>$item['source_url']??'',
        'publication_date'=>$item['publication_date']??'',
        'version'=>$item['version']??'',
        'clinical_topic'=>$item['clinical_topic']??'',
        'attribution'=>$item['attribution']??'',
        'reviewer_role'=>$item['reviewer_role']??'',
        'review_status'=>'approved',
        'language'=>$item['language'],
        'content'=>$item['body'],
    ];
    // Build full conversation history for the LLM (last 10 turns)
    $historyQ = $db->prepare('SELECT speaker,original_text FROM tbl_mcare_chat_turns WHERE conversation_id=? ORDER BY turn_id DESC LIMIT 10');
    $historyQ->execute([$conversationId]);
    $turns = array_reverse($historyQ->fetchAll(PDO::FETCH_ASSOC));
    $messages = [];
    foreach ($turns as $turn) {
        $role = $turn['speaker'] === 'mother' ? 'user' : 'assistant';
        $messages[] = ['role' => $role, 'content' => $turn['original_text']];
    }
    // Append current question if not already last
    if (empty($messages) || end($messages)['content'] !== $question) {
        $messages[] = ['role' => 'user', 'content' => $question];
    }

    $lang = $language === 'rw' ? 'Kinyarwanda' : 'English';
    $patientStatus = $context['patient_status'] ?? 'unknown';
    $gaWeeks = $state['patient_context']['gestational_age_weeks'] ?? null;
    $trimester = $state['patient_context']['trimester'] ?? null;
    $pendingQ = $state['pending_question'] ?? null;
    $missingInfo = implode(', ', array_slice($state['missing_information'] ?? [], 0, 3));
    $urgentCues = implode(', ', $state['urgent_cues'] ?? []);
    $teamNotified = !empty($state['urgent_team_notified']) ? 'yes' : 'no';

    $knowledgeBlock = '';
    foreach ($knowledge as $k) {
        $knowledgeBlock .= "\n---\nTitle: {$k['title']}\nSource: {$k['source']}\n{$k['content']}";
    }

    $system = "/no_think\nYou are M-CARE, a bilingual maternal health assistant for pregnant and postpartum women in Rwanda."
        . "\nAlways reply in {$lang} only. Be warm, clear, and concise (2-4 sentences max unless listing steps)."
        . "\nPatient status: {$patientStatus}" . ($gaWeeks !== null ? ", gestational age: {$gaWeeks} weeks (trimester {$trimester})" : '') . "."
        . ($urgentCues ? "\nURGENT symptoms reported: {$urgentCues}. Care team notified: {$teamNotified}. Advise immediate in-person care first, then answer." : '')
        . ($pendingQ ? "\nYou previously asked about: {$pendingQ}. Acknowledge the answer before continuing." : '')
        . ($missingInfo ? "\nMissing clinical info still needed: {$missingInfo}. Ask ONE of these if relevant." : '')
        . "\nRules: Use ONLY the approved knowledge below for clinical facts. If no knowledge matches, say you don't have that information and suggest contacting the care team. Never diagnose, prescribe, or invent facts. Do not repeat the same question twice."
        . ($knowledgeBlock ? "\n\nAPPROVED KNOWLEDGE:{$knowledgeBlock}" : "\n\nNo approved knowledge matched this question. Acknowledge the question and advise contacting the care team.");

    $clinicalRequest = true;

    if ($ragServiceReady) {
        $approvedKnowledge = array_map(static fn(array $item): array => [
            'title'=>$item['title'],
            'source'=>$item['source'],
            'source_url'=>$item['source_url']??'',
            'publication_date'=>$item['publication_date']??'',
            'version'=>$item['version']??'',
            'clinical_topic'=>$item['clinical_topic']??'',
            'attribution'=>$item['attribution']??'',
            'reviewer_role'=>$item['reviewer_role']??'',
            'language'=>$item['language'],
            'body'=>$item['body'],
            'review_status'=>'approved',
        ], $retrieval['items']);
        $ragHistory = array_slice($messages, 0, -1);
        $ragResult = rag_chat($question, $language, $ragHistory, $context, $approvedKnowledge);
        if (!empty($ragResult['llm_used']) && trim((string)($ragResult['reply'] ?? '')) !== '') {
            return [
                'reply'=>(string)$ragResult['reply'],
                'sources'=>is_array($ragResult['sources'] ?? null) ? $ragResult['sources'] : $retrieval['sources'],
                'provider'=>(string)($ragResult['provider'] ?? 'rag_service'),
                'model'=>(string)($ragResult['model'] ?? getenv('MCARE_LLM_MODEL')),
            ];
        }
    }

    if (!$phpLlmEnabled) return null;
    $answer = mcare_llm_request($provider, $system, $messages);
    if ($answer === null || mb_strlen($answer, 'UTF-8') > 5000) return null;
    return ['reply' => $answer, 'sources' => $retrieval['sources'], 'provider' => $provider, 'model' => trim((string)getenv('MCARE_LLM_MODEL'))];
}
