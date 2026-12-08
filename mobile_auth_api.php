<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Vary: Origin');
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigin = (string)(getenv('MCARE_MOBILE_ALLOWED_ORIGIN') ?: '');
if ($origin !== '' && $allowedOrigin !== '' && hash_equals($allowedOrigin, $origin)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/inc/connect.php';
require_once __DIR__ . '/inc/password_security.php';
require_once __DIR__ . '/inc/report_analysis.php';
require_once __DIR__ . '/inc/report_guidance.php';

function mobile_auth_reply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function mobile_auth_body(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '{}', true);
    return is_array($data) ? $data : [];
}

function mobile_auth_bearer(): string
{
    $header = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    if ($header === '') {
        $header = trim((string)($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    }

    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string)$name, 'Authorization') === 0) {
                $header = trim((string)$value);
                break;
            }
        }
    }

    return preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $header, $match)
        ? strtolower($match[1])
        : '';
}

function mobile_auth_role(int $roleId): ?string
{
    return match ($roleId) {
        1, 2, 4 => 'doctor',
        3 => 'chw',
        5 => 'mother',
        default => null,
    };
}

function mobile_auth_public_user(array $row): array
{
    $roleId = (int)$row['log_role'];
    return [
        'id' => (int)$row['u_id'],
        'username' => (string)$row['usn'],
        'email' => (string)$row['email'],
        'name' => trim((string)$row['f_name'] . ' ' . (string)$row['l_name']),
        'firstName' => (string)$row['f_name'],
        'lastName' => (string)$row['l_name'],
        'phone' => (string)($row['phone'] ?? ''),
        'role' => mobile_auth_role($roleId),
        'webRoleId' => $roleId,
        'facilityId' => $row['facility_id'] === null ? null : (int)$row['facility_id'],
        'motherId' => $row['mother_id'] === null ? null : (int)$row['mother_id'],
        'preferredLanguage' => (string)($row['preferred_language'] ?? 'en'),
    ];
}

function mobile_auth_password_change_required(PDO $db, int $userId): bool
{
    $stmt = $db->prepare('SELECT password_updated FROM tbl_password_updates WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn() !== 1;
}

function mobile_auth_issue_token(PDO $db, array $row): string
{
    $token = bin2hex(random_bytes(32));
    $db->beginTransaction();
    try {
        $db->prepare(
            "INSERT INTO mcare_mobile_sessions (user_id, token_hash, expires_at)
             VALUES (?, ?, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 30 DAY))"
        )->execute([(int)$row['u_id'], hash('sha256', $token)]);

        $sessionId = bin2hex(random_bytes(16));
        $fullName = trim((string)$row['f_name'] . ' ' . (string)$row['l_name']);
        $db->prepare(
            "INSERT INTO tbl_user_session (sess_id, username, ip, time_login, status)
             VALUES (?, ?, ?, CURRENT_TIMESTAMP, 'ON')"
        )->execute([$sessionId, $fullName, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
        $db->prepare('UPDATE tbl_users SET last_logged_in = CURRENT_TIMESTAMP WHERE u_id = ?')
            ->execute([(int)$row['u_id']]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }

    return $token;
}

function mobile_auth_current_user(PDO $db): ?array
{
    $token = mobile_auth_bearer();
    if ($token === '') return null;

    $stmt = $db->prepare(
        'SELECT u.* FROM mcare_mobile_sessions s
         JOIN tbl_users u ON u.u_id = s.user_id
         WHERE s.token_hash = ? AND s.expires_at > CURRENT_TIMESTAMP
           AND s.revoked_at IS NULL AND u.is_active = 1 AND u.log_status = 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function mobile_auth_mother_home(PDO $db, int $userId): array
{
    $stmt = $db->prepare(
        'SELECT m.mother_id, m.f_name, m.l_name, m.phone, m.emergency_contact_phone,
                m.facility_id, m.chw_id,
                f.facility_name,
                TRIM(CONCAT_WS(\' \', chw.f_name, chw.l_name)) AS chw_name,
                chw.phone AS chw_phone
         FROM tbl_users u
         JOIN tbl_mothers m ON m.mother_id = u.mother_id
         LEFT JOIN tbl_facilities f ON f.facility_id = m.facility_id
         LEFT JOIN tbl_users chw ON chw.u_id = m.chw_id AND chw.is_active = 1
         WHERE u.u_id = ? AND u.log_role = 5 AND m.is_active = 1'
    );
    $stmt->execute([$userId]);
    $mother = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mother) {
        mobile_auth_reply([
            'notLinked' => true,
            'portal' => ['openReports' => 0, 'openReferrals' => 0, 'unreadUpdates' => 0, 'reminders' => []],
            'patient' => [
                'id' => 0, 'name' => '', 'pregnancyResult' => '', 'pregnancyStatus' => '',
                'gestationalAgeWeeks' => '', 'gestationalAgeMonths' => '', 'postpartumStatus' => 'pregnant',
                'nextAppointmentDate' => '', 'facility' => '', 'communityHealthWorker' => '',
                'communityHealthWorkerPhone' => '', 'emergencyContactPhone' => '',
            ],
        ]);
    }

    $stmt = $db->prepare(
        "SELECT pregnancy_id, pregnancy_status, delivery_date, postpartum_followup_date,
                CASE
                    WHEN lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, lmp)
                    WHEN ultrasound_edd IS NOT NULL
                        THEN 280 - DATEDIFF(ultrasound_edd, CURRENT_DATE)
                    ELSE NULL
                END AS gestation_days
         FROM tbl_pregnancies
         WHERE mother_id = ?
         ORDER BY (pregnancy_status = 'active') DESC,
                  (pregnancy_status = 'delivered') DESC,
                  created_at DESC
         LIMIT 1"
    );
    $stmt->execute([(int)$mother['mother_id']]);
    $pregnancy = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $appointment = null;
    if (($pregnancy['pregnancy_status'] ?? '') === 'active') {
        $stmt = $db->prepare(
            'SELECT a.next_visit_date, a.facility_id, f.facility_name AS appointment_facility FROM tbl_anc_visits a
             LEFT JOIN tbl_facilities f ON f.facility_id = a.facility_id
             WHERE a.mother_id = ? AND a.pregnancy_id = ? AND a.next_visit_date >= CURRENT_DATE
             ORDER BY next_visit_date ASC LIMIT 1'
        );
        $stmt->execute([(int)$mother['mother_id'], (int)$pregnancy['pregnancy_id']]);
        $appointment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $facilityName = (string)($appointment['appointment_facility'] ?? $mother['facility_name'] ?? '');
    if ($facilityName === '' && !empty($appointment['facility_id'])) {
        $stmt = $db->prepare('SELECT facility_name FROM tbl_facilities WHERE facility_id = ?');
        $stmt->execute([(int)$appointment['facility_id']]);
        $facilityName = (string)($stmt->fetchColumn() ?: '');
    }

    $pregnancyStatus = (string)($pregnancy['pregnancy_status'] ?? '');
    $nextVisitDate = $pregnancyStatus === 'delivered'
        ? ($pregnancy['postpartum_followup_date'] ?? null)
        : ($appointment['next_visit_date'] ?? null);
    $testResult = 'Positive';

    $gestationDays = $pregnancy['gestation_days'] ?? null;
    if ($gestationDays !== null) $gestationDays = max(0, min(280, (int)$gestationDays));
    $gestationalWeeks = $pregnancy && $pregnancyStatus === 'active' && $gestationDays !== null
        ? (string)intdiv(max(0, (int)$gestationDays), 7)
        : '';
    $gestationalMonths = $pregnancy && $pregnancyStatus === 'active' && $gestationDays !== null
        ? (string)max(1, min(10, (int)ceil(max(1, (int)$gestationDays) / 30.44)))
        : '';

    $stmt = $db->prepare("SELECT COUNT(*) FROM tbl_symptom_reports WHERE mother_id = ? AND status IN ('pending','reviewed')");
    $stmt->execute([(int)$mother['mother_id']]);
    $openReports = (int)$stmt->fetchColumn();
    $stmt = $db->prepare("SELECT COUNT(*) FROM tbl_referrals WHERE mother_id = ? AND status IN ('pending','in_transit','arrived')");
    $stmt->execute([(int)$mother['mother_id']]);
    $openReferrals = (int)$stmt->fetchColumn();
    $stmt = $db->prepare('SELECT reminder_type, reminder_message, reminder_date FROM tbl_reminders WHERE mother_id = ? AND reminder_date >= CURRENT_TIMESTAMP ORDER BY reminder_date LIMIT 3');
    $stmt->execute([(int)$mother['mother_id']]);
    $reminders = array_map(static fn(array $row): array => [
        'type' => (string)$row['reminder_type'],
        'message' => (string)$row['reminder_message'],
        'date' => (string)$row['reminder_date'],
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    $stmt = $db->prepare('SELECT COUNT(*) FROM tbl_notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    $unreadUpdates = (int)$stmt->fetchColumn();

    return [
        'portal' => [
            'openReports' => $openReports,
            'openReferrals' => $openReferrals,
            'unreadUpdates' => $unreadUpdates,
            'reminders' => $reminders,
        ],
        'patient' => [
            'id' => (int)$mother['mother_id'],
            'name' => trim((string)$mother['f_name'] . ' ' . (string)$mother['l_name']),
            'pregnancyResult' => $testResult,
            'pregnancyStatus' => $pregnancyStatus,
            'gestationalAgeWeeks' => $gestationalWeeks,
            'gestationalAgeMonths' => $gestationalMonths,
            'postpartumStatus' => $pregnancyStatus === 'delivered' ? 'postpartum' : 'pregnant',
            'nextAppointmentDate' => $nextVisitDate ? (string)$nextVisitDate : '',
            'facility' => $facilityName,
            'communityHealthWorker' => (string)($mother['chw_name'] ?? ''),
            'communityHealthWorkerPhone' => (string)($mother['chw_phone'] ?? ''),
            'emergencyContactPhone' => (string)($mother['emergency_contact_phone'] ?? ''),
        ],
    ];
}

function mobile_auth_mother_nutrition(PDO $db, int $userId): array
{
    $stmt = $db->prepare(
        'SELECT m.mother_id, m.preferred_language
         FROM tbl_users u
         JOIN tbl_mothers m ON m.mother_id = u.mother_id
         WHERE u.u_id = ? AND u.log_role = 5 AND m.is_active = 1'
    );
    $stmt->execute([$userId]);
    $mother = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mother) {
        mobile_auth_reply(['error' => 'Your account is not linked to an active maternal profile. Contact your M-CARE care team.'], 403);
    }
    $motherId = (int)$mother['mother_id'];

    $stmt = $db->prepare(
        "SELECT pregnancy_id, pregnancy_status,
                CASE
                    WHEN lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, lmp)
                    WHEN ultrasound_edd IS NOT NULL
                        THEN 280 - DATEDIFF(ultrasound_edd, CURRENT_DATE)
                    ELSE NULL
                END AS gestation_days
         FROM tbl_pregnancies
         WHERE mother_id = ? AND pregnancy_status IN ('active', 'delivered')
         ORDER BY (pregnancy_status = 'active') DESC, created_at DESC
         LIMIT 1"
    );
    $stmt->execute([$motherId]);
    $pregnancy = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $days = $pregnancy['gestation_days'] ?? null;
    if ($days !== null) $days = max(0, min(280, (int)$days));
    $weeksElapsed = ($pregnancy && $pregnancy['pregnancy_status'] === 'active' && $days !== null)
        ? intdiv($days, 7)
        : null;
    $trimester = $weeksElapsed === null
        ? null
        : ($weeksElapsed < 13 ? 1 : ($weeksElapsed < 28 ? 2 : 3));
    $isPostpartum = ($pregnancy['pregnancy_status'] ?? '') === 'delivered';
    $language = ($mother['preferred_language'] ?? '') === 'rw' ? 'rw' : 'en';

    $stage = $trimester === null ? 'all' : (string)$trimester;
    $stmt = $db->prepare(
        "SELECT content_id, title, content_body, trimester, content_type, language
         FROM tbl_nutrition_content
         WHERE is_active = 1 AND language = ?
           AND (trimester = ? OR trimester = 'all' OR trimester IS NULL)
         ORDER BY CASE WHEN trimester = ? THEN 0 WHEN trimester = 'all' THEN 1 ELSE 2 END,
                  created_at DESC, content_id DESC"
    );
    $stmt->execute([$language, $stage, $stage]);
    $content = array_map(static fn(array $row): array => [
        'id' => (int)$row['content_id'],
        'title' => (string)$row['title'],
        'body' => (string)$row['content_body'],
        'trimester' => (string)$row['trimester'],
        'type' => (string)$row['content_type'],
        'language' => (string)$row['language'],
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));

    $stmt = $db->prepare(
        'SELECT checkin_id, checkin_date, meals_per_day, has_eaten, fruit_vegetable,
                nausea_or_difficulty, food_access_difficulty, notes
         FROM tbl_nutrition_checkins
         WHERE mother_id = ? ORDER BY checkin_date DESC, created_at DESC LIMIT 10'
    );
    $stmt->execute([$motherId]);
    $checkins = array_map(static fn(array $row): array => [
        'id' => (int)$row['checkin_id'],
        'recordedAt' => (string)$row['checkin_date'],
        'mealsPerDay' => $row['meals_per_day'] === null ? null : (int)$row['meals_per_day'],
        'ateToday' => $row['has_eaten'] === null ? null : (bool)$row['has_eaten'],
        'ateFruitOrVegetables' => $row['fruit_vegetable'] === null ? null : (bool)$row['fruit_vegetable'],
        'nauseaOrEatingDifficulty' => $row['nausea_or_difficulty'] === null ? null : (bool)$row['nausea_or_difficulty'],
        'foodAccessDifficulty' => $row['food_access_difficulty'] === null ? null : (bool)$row['food_access_difficulty'],
        'notes' => (string)($row['notes'] ?? ''),
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));

    return [
        'patientId' => $motherId,
        'preferredLanguage' => $language,
        'pregnancyStatus' => (string)($pregnancy['pregnancy_status'] ?? ''),
        'isPostpartum' => $isPostpartum,
        'gestationalAgeWeeks' => $weeksElapsed,
        'trimester' => $trimester,
        'content' => $content,
        'checkins' => $checkins,
    ];
}

function mobile_auth_mother_profile(PDO $db, int $userId): array
{
    $stmt = $db->prepare(
        'SELECT m.* FROM tbl_users u
         JOIN tbl_mothers m ON m.mother_id = u.mother_id
         WHERE u.u_id = ? AND u.log_role = 5 AND u.is_active = 1 AND u.log_status = 1 AND m.is_active = 1'
    );
    $stmt->execute([$userId]);
    $mother = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mother) {
        mobile_auth_reply(['error' => 'Your account is not linked to an active maternal profile. Contact your M-CARE care team.'], 403);
    }
    return $mother;
}

function mobile_auth_mother_roadmap(PDO $db, int $userId): array
{
    $mother = mobile_auth_mother_profile($db, $userId);
    $motherId = (int)$mother['mother_id'];
    $stmt = $db->prepare(
        "SELECT pregnancy_id, lmp, edd, ultrasound_edd, pregnancy_status,
                CASE
                    WHEN lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, lmp)
                    WHEN ultrasound_edd IS NOT NULL THEN 280 - DATEDIFF(ultrasound_edd, CURRENT_DATE)
                    ELSE NULL
                END AS gestation_days
         FROM tbl_pregnancies
         WHERE mother_id = ? AND pregnancy_status = 'active'
         ORDER BY created_at DESC LIMIT 1"
    );
    $stmt->execute([$motherId]);
    $pregnancy = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $days = $pregnancy && $pregnancy['gestation_days'] !== null
        ? max(0, min(280, (int)$pregnancy['gestation_days']))
        : null;
    $weeks = $days === null ? null : intdiv($days, 7);
    $trimester = $weeks === null ? null : ($weeks < 13 ? 1 : ($weeks < 28 ? 2 : 3));
    $month = $days === null ? null : max(1, min(10, (int)ceil(max(1, $days) / 30.44)));
    $ancVisits = [];
    if ($pregnancy) {
        $stmt = $db->prepare(
            'SELECT anc_id, visit_date, bp_systolic, bp_diastolic, hemoglobin,
                    urine_protein, fetal_heart_rate, ultrasound_summary, other_tests,
                    notes, blood_group, weight
             FROM tbl_anc_visits
             WHERE mother_id = ? AND pregnancy_id = ?
             ORDER BY visit_date DESC, anc_id DESC LIMIT 2'
        );
        $stmt->execute([$motherId, (int)$pregnancy['pregnancy_id']]);
        $ancVisits = array_map(static fn(array $row): array => [
            'id' => (int)$row['anc_id'],
            'visitDate' => (string)$row['visit_date'],
            'bloodPressure' => ($row['bp_systolic'] !== null && $row['bp_diastolic'] !== null)
                ? $row['bp_systolic'] . '/' . $row['bp_diastolic'] : '',
            'hemoglobin' => $row['hemoglobin'] === null ? '' : (string)$row['hemoglobin'],
            'urineProtein' => (string)($row['urine_protein'] ?? ''),
            'fetalHeartRate' => $row['fetal_heart_rate'] === null ? '' : (string)$row['fetal_heart_rate'],
            'ultrasoundSummary' => (string)($row['ultrasound_summary'] ?? ''),
            'otherTests' => (string)($row['other_tests'] ?? ''),
            'notes' => (string)($row['notes'] ?? ''),
            'bloodGroup' => (string)($row['blood_group'] ?? ''),
            'weight' => $row['weight'] === null ? '' : (string)$row['weight'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
    return [
        'hasActivePregnancy' => $pregnancy !== null,
        'pregnancy' => $pregnancy ? [
            'id' => (int)$pregnancy['pregnancy_id'],
            'lmp' => (string)($pregnancy['lmp'] ?? ''),
            'dueDate' => (string)($pregnancy['edd'] ?: $pregnancy['ultrasound_edd'] ?: ''),
            'days' => $days,
            'weeksElapsed' => $weeks,
            'trimester' => $trimester,
            'month' => $month,
        ] : null,
        'ancVisits' => $ancVisits,
    ];
}

function mobile_auth_symptoms(PDO $db, array $mother): array
{
    $language = ($mother['preferred_language'] ?? '') === 'rw' ? 'rw' : 'en';
    $stmt = $db->query(
        'SELECT symptom_id, symptom_name, symptom_name_rw, severity_weight
         FROM tbl_symptoms WHERE is_active = 1 ORDER BY symptom_name'
    );
    $urgentNames = ['Blurred vision', 'Chest pain', 'Convulsions', 'Difficulty breathing', 'Severe abdominal pain', 'Severe headache', 'Vaginal bleeding', 'Reduced fetal movement', 'Fever'];
    $symptoms = array_map(static function (array $row) use ($language, $urgentNames): array {
        return [
            'id' => (int)$row['symptom_id'],
            'name' => (string)($language === 'rw' && $row['symptom_name_rw'] ? $row['symptom_name_rw'] : $row['symptom_name']),
            'urgent' => in_array((string)$row['symptom_name'], $urgentNames, true),
        ];
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    $chwPhone = '';
    if (!empty($mother['chw_id'])) {
        $stmt = $db->prepare('SELECT phone FROM tbl_users WHERE u_id = ? AND is_active = 1 AND log_status = 1');
        $stmt->execute([(int)$mother['chw_id']]);
        $chwPhone = (string)($stmt->fetchColumn() ?: '');
    }
    return ['symptoms' => $symptoms, 'chwPhone' => $chwPhone];
}

function mobile_auth_submit_report(PDO $db, array $mother, int $userId, array $input): array
{
    $selected = array_values(array_unique(array_filter(array_map('intval', (array)($input['symptomIds'] ?? [])))));
    if (!$selected) mobile_auth_reply(['error' => 'Choose at least one symptom.'], 422);
    $marks = implode(',', array_fill(0, count($selected), '?'));
    $stmt = $db->prepare("SELECT symptom_id, symptom_name, symptom_name_rw, severity_weight FROM tbl_symptoms WHERE is_active = 1 AND symptom_id IN ($marks)");
    $stmt->execute($selected);
    $symptomRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$symptomRows) mobile_auth_reply(['error' => 'Choose a symptom from the list.'], 422);

    $severity = (string)($input['severity'] ?? '');
    $pattern = (string)($input['symptomPattern'] ?? '');
    if ($severity !== '' && !in_array($severity, ['mild', 'moderate', 'severe'], true)) {
        mobile_auth_reply(['error' => 'Choose a valid severity.'], 422);
    }
    if ($pattern !== '' && !in_array($pattern, ['continuous', 'comes_goes'], true)) {
        mobile_auth_reply(['error' => 'Choose a valid symptom pattern.'], 422);
    }
    $notes = trim((string)($input['notes'] ?? ''));
    if (mb_strlen($notes, 'UTF-8') > 4000) mobile_auth_reply(['error' => 'Your note must be 4,000 characters or fewer.'], 422);

    $onset = trim((string)($input['onsetAt'] ?? ''));
    if ($onset !== '') {
        $onset = str_replace('T', ' ', $onset);
        try {
            $onset = (new DateTimeImmutable($onset))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            mobile_auth_reply(['error' => 'Choose a valid symptom start time.'], 422);
        }
    } else {
        $onset = null;
    }

    $temperature = $input['temperature'] ?? null;
    $systolic = $input['systolic'] ?? null;
    $diastolic = $input['diastolic'] ?? null;
    foreach (['temperature' => $temperature, 'systolic' => $systolic, 'diastolic' => $diastolic] as $name => $value) {
        if ($value !== null && $value !== '' && !is_numeric($value)) {
            mobile_auth_reply(['error' => 'Enter numeric values for the optional measurements.'], 422);
        }
    }
    $temperature = ($temperature === '' || $temperature === null) ? null : (float)$temperature;
    $systolic = ($systolic === '' || $systolic === null) ? null : (int)$systolic;
    $diastolic = ($diastolic === '' || $diastolic === null) ? null : (int)$diastolic;
    $worsening = !empty($input['worsening']);
    $alreadySoughtCare = !empty($input['alreadySoughtCare']);
    $language = ($mother['preferred_language'] ?? '') === 'rw' ? 'rw' : 'en';
    $stmt = $db->prepare("SELECT pregnancy_id FROM tbl_pregnancies WHERE mother_id = ? AND pregnancy_status = 'active' ORDER BY created_at DESC LIMIT 1");
    $stmt->execute([(int)$mother['mother_id']]);
    $pregnancyId = $stmt->fetchColumn() ?: null;
    $reference = 'MC-' . strtoupper(bin2hex(random_bytes(5)));
    $reportId = 0;

    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'INSERT INTO tbl_symptom_reports
                (mother_id, pregnancy_id, reported_by, symptoms_json, onset_at, severity,
                 symptom_pattern, worsening, already_sought_care, reported_temperature,
                 reported_systolic, reported_diastolic, reference_code, additional_notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int)$mother['mother_id'], $pregnancyId ? (int)$pregnancyId : null, $userId,
            json_encode(array_map('intval', array_column($symptomRows, 'symptom_id'))), $onset,
            $severity !== '' ? $severity : null, $pattern !== '' ? $pattern : null,
            (int)$worsening, (int)$alreadySoughtCare, $temperature, $systolic, $diastolic,
            $reference, $notes,
        ]);
        $reportId = (int)$db->lastInsertId();
        $analysis = mcare_create_report_analysis($db, $reportId, (int)$mother['mother_id'], $reference, [
            'onset_at' => $onset,
            'severity' => $severity,
            'symptom_pattern' => $pattern,
            'worsening' => (int)$worsening,
            'already_sought_care' => (int)$alreadySoughtCare,
            'reported_temperature' => $temperature === null ? '' : (string)$temperature,
            'reported_systolic' => $systolic === null ? '' : (string)$systolic,
            'reported_diastolic' => $diastolic === null ? '' : (string)$diastolic,
            'additional_notes' => $notes,
        ], $symptomRows);

        $maxWeight = max(array_map('intval', array_column($symptomRows, 'severity_weight')));
        $priority = $maxWeight >= 3 ? 'critical' : ($maxWeight === 2 ? 'high' : 'medium');
        $stmt = $db->prepare(
            'INSERT INTO tbl_alerts (report_id, mother_id, pregnancy_id, alert_level, alert_message, assigned_to, facility_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $reportId, (int)$mother['mother_id'], $pregnancyId ? (int)$pregnancyId : null, $priority,
            'Woman-submitted symptom report. Priority source: configured symptom catalogue weights (' . $maxWeight . '); this is a routing priority, not a diagnosis.',
            !empty($mother['chw_id']) ? (int)$mother['chw_id'] : null,
            !empty($mother['facility_id']) ? (int)$mother['facility_id'] : null,
        ]);
        $alertId = (int)$db->lastInsertId();
        $stmt = $db->prepare('INSERT INTO tbl_alert_events(alert_id, actor_user_id, event_type, to_user_id, event_note) VALUES(?,?,?,?,?)');
        $stmt->execute([$alertId, $userId, 'created', $mother['chw_id'] ?: null, 'Generated from selected symptom catalogue entries; maximum configured weight ' . $maxWeight . ' produced ' . $priority . ' priority.']);
        if (!empty($mother['chw_id'])) {
            $stmt->execute([$alertId, null, 'assigned', (int)$mother['chw_id'], 'Assigned to the mother’s linked CHW.']);
        }
        $db->prepare('UPDATE tbl_symptom_reports SET alert_generated = 1 WHERE report_id = ?')->execute([$reportId]);
        $recipients = mcare_notify_report_reviewers($db, $mother, $reportId, $reference, $priority);
        foreach ($recipients as $recipient) {
            $stmt->execute([$alertId, $userId, 'notified', $recipient, 'In-app report review notification sent; generated intake summary is available.']);
        }
        audit_log($db, $userId, 'MOTHER_SYMPTOM_REPORT', 'tbl_symptom_reports', $reportId, null, ['mother_id' => (int)$mother['mother_id']]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }

    $guidance = mcare_build_immediate_report_guidance($symptomRows, $severity, $worsening, $language, $reference);
    try {
        $db->prepare("INSERT INTO tbl_notifications(user_id, notif_type, notif_message, reference_id, reference_type) VALUES(?, 'guidance', ?, ?, 'symptom_guidance')")
            ->execute([$userId, $guidance, $reportId]);
    } catch (Throwable $error) {
        error_log('Could not save mobile symptom guidance notification: ' . $error->getMessage());
    }

    return ['reportId' => $reportId, 'referenceCode' => $reference, 'priority' => $priority, 'guidance' => $guidance, 'summary' => $analysis['summary_text']];
}


function mobile_auth_staff_records(PDO $db, array $user): array
{
    $role = (int)$user['log_role'];
    $scope = "m.is_active = 1 AND m.consent_given = 1";
    $params = [];
    if ($role === 3) {
        $scope .= ' AND m.chw_id = ?';
        $params[] = (int)$user['u_id'];
    } elseif (in_array($role, [2, 4], true)) {
        $scope .= ' AND m.facility_id = ?';
        $params[] = (int)$user['facility_id'];
    } elseif ($role !== 1) {
        mobile_auth_reply(['error' => 'Clinical records are not available to this account.'], 403);
    }

    $stmt = $db->prepare(
        "SELECT m.mother_id, m.national_id, m.f_name, m.l_name, m.dob, m.phone, m.emergency_contact_name,
                m.emergency_contact_phone, m.address, m.district,
                m.sector, m.cell, m.village, m.preferred_language, m.consent_given, m.consent_at,
                m.created_at AS mother_created_at, f.facility_name, f.contact AS facility_phone,
                chw.f_name AS chw_first_name, chw.l_name AS chw_last_name,
                account.email AS account_email,
                p.pregnancy_id, p.lmp, p.edd, p.ultrasound_edd, p.dating_source, p.dating_confidence,
                p.gravida, p.parity, p.pregnancy_status, p.confirmation_method,
                p.pregnancy_test_date, p.delivery_date, p.postpartum_followup_date, p.confirmed_at,
                (CASE WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp)
                      WHEN p.ultrasound_edd IS NOT NULL THEN 280 - DATEDIFF(p.ultrasound_edd, CURRENT_DATE)
                      ELSE NULL END) AS gestation_days,
                a.visit_date, a.gestational_age_weeks, a.gestational_age_days, a.weight,
                a.bp_systolic, a.bp_diastolic, a.fundal_height, a.fetal_heart_rate, a.hemoglobin,
                a.urine_protein, a.urine_glucose, a.hiv_status, a.syphilis_status, a.height_cm,
                a.temperature_c, a.respiratory_rate, a.pulse, a.oxygen_saturation,
                a.estimated_baby_weight_grams, a.blood_group, a.rhesus_factor, a.hepatitis_b_status,
                a.malaria_status, a.sickle_cell_status, a.ultrasound_summary, a.investigation_source,
                a.other_tests, a.next_visit_date,
                h.previous_pregnancies, h.living_children, h.pregnancy_outcomes, h.previous_delivery_mode,
                h.last_birth_date, h.birth_spacing, h.current_symptoms, h.complications, h.conditions,
                h.surgical_history, h.family_history, h.mental_health_history, h.medications, h.allergies,
                h.risk_factors, h.priority_findings, h.missing_assessments, h.follow_up, h.care_plan,
                h.care_team_message, h.reviewed_at, reviewer.f_name AS reviewer_first_name,
                reviewer.l_name AS reviewer_last_name,
                ref.referral_id, ref.referral_reason, ref.status AS referral_status, ref.outcome,
                rf.facility_name AS referral_facility, hist.last_ivr_call, hist.last_ivr_outcome
         FROM tbl_mothers m
         LEFT JOIN tbl_facilities f ON f.facility_id = m.facility_id
         LEFT JOIN tbl_users chw ON chw.u_id = m.chw_id
         LEFT JOIN LATERAL (SELECT email FROM tbl_users WHERE mother_id = m.mother_id AND log_role = 5 AND is_active = 1 ORDER BY u_id LIMIT 1) account ON TRUE
         LEFT JOIN LATERAL (SELECT * FROM tbl_pregnancies WHERE mother_id = m.mother_id ORDER BY (pregnancy_status = 'active') DESC, created_at DESC LIMIT 1) p ON TRUE
         LEFT JOIN LATERAL (SELECT * FROM tbl_anc_visits WHERE mother_id = m.mother_id AND (pregnancy_id = p.pregnancy_id OR p.pregnancy_id IS NULL) ORDER BY visit_date DESC, anc_id DESC LIMIT 1) a ON TRUE
         LEFT JOIN LATERAL (SELECT * FROM tbl_maternal_history WHERE mother_id = m.mother_id AND (pregnancy_id = p.pregnancy_id OR pregnancy_id IS NULL) ORDER BY created_at DESC, history_id DESC LIMIT 1) h ON TRUE
         LEFT JOIN tbl_users reviewer ON reviewer.u_id = h.reviewed_by
         LEFT JOIN LATERAL (SELECT * FROM tbl_referrals WHERE mother_id = m.mother_id ORDER BY referral_date DESC, referral_id DESC LIMIT 1) ref ON TRUE
         LEFT JOIN tbl_facilities rf ON rf.facility_id = ref.referred_to_facility
         LEFT JOIN LATERAL (SELECT created_at AS last_ivr_call, status AS last_ivr_outcome
                            FROM mcare_outbound_calls WHERE mother_id = m.mother_id
                            ORDER BY created_at DESC, call_id DESC LIMIT 1) hist ON TRUE
         WHERE $scope ORDER BY m.created_at DESC, m.mother_id DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $motherIds = array_map(static fn(array $row): int => (int)$row['mother_id'], $rows);
    if (!$motherIds) return ['patients' => [], 'symptomReports' => [], 'followUpRequests' => [], 'nutritionCheckIns' => []];

    $patients = [];
    $languageByMother = [];
    foreach ($rows as $row) {
        $id = (int)$row['mother_id'];
        $language = (string)($row['preferred_language'] ?? 'en');
        $languageByMother[$id] = $language;
        $days = $row['gestation_days'] === null ? null : max(0, min(294, (int)$row['gestation_days']));
        $weeks = $days === null ? '' : (string)intdiv($days, 7);
        $patients[] = [
            'id' => (string)$id,
            'name' => trim((string)$row['f_name'] . ' ' . (string)$row['l_name']),
            'phone' => (string)($row['phone'] ?? ''),
            'motherAccountEmail' => (string)($row['account_email'] ?? ''),
            'dateOfBirth' => (string)($row['dob'] ?? ''),
            'nationalId' => (string)($row['national_id'] ?? ''),
            'preferredLanguage' => $language,
            'district' => (string)($row['district'] ?? ''),
            'sector' => (string)($row['sector'] ?? ''),
            'cell' => (string)($row['cell'] ?? ''),
            'village' => (string)($row['village'] ?? ''),
            'facility' => (string)($row['facility_name'] ?? ''),
            'facilityContactPhone' => (string)($row['facility_phone'] ?? ''),
            'emergencyContactName' => (string)($row['emergency_contact_name'] ?? ''),
            'emergencyContactPhone' => (string)($row['emergency_contact_phone'] ?? ''),
            'communityHealthWorker' => trim((string)($row['chw_first_name'] ?? '') . ' ' . (string)($row['chw_last_name'] ?? '')),
            'consent' => (bool)$row['consent_given'],
            'consentRecordedAt' => (string)($row['consent_at'] ?? ''),
            'confirmationMethod' => (string)($row['confirmation_method'] ?? ''),
            'pregnancyResult' => 'Positive',
            'confirmationDate' => (string)($row['confirmed_at'] ?? ''),
            'pregnancyTestDate' => (string)($row['pregnancy_test_date'] ?? ''),
            'clinicianName' => trim((string)($row['reviewer_first_name'] ?? '') . ' ' . (string)($row['reviewer_last_name'] ?? '')),
            'lastMenstrualPeriod' => (string)($row['lmp'] ?? ''),
            'estimatedDueDate' => (string)(($row['edd'] ?? '') ?: ($row['ultrasound_edd'] ?? '')),
            'datingMethod' => (string)($row['dating_source'] ?? ''),
            'datingSource' => (string)($row['dating_confidence'] ?? ''),
            'gestationalAgeWeeks' => $weeks,
            'gestationalAgeDays' => $days === null ? '' : (string)($days % 7),
            'gravida' => (string)($row['gravida'] ?? ''),
            'para' => (string)($row['parity'] ?? ''),
            'previousPregnancies' => (string)($row['previous_pregnancies'] ?? ''),
            'livingChildren' => (string)($row['living_children'] ?? ''),
            'pregnancyOutcomes' => (string)($row['pregnancy_outcomes'] ?? ''),
            'previousDeliveryMode' => (string)($row['previous_delivery_mode'] ?? ''),
            'lastBirthDate' => (string)($row['last_birth_date'] ?? ''),
            'birthSpacing' => (string)($row['birth_spacing'] ?? ''),
            'currentSymptoms' => (string)($row['current_symptoms'] ?? ''),
            'complications' => (string)($row['complications'] ?? ''),
            'conditions' => (string)($row['conditions'] ?? ''),
            'surgicalHistory' => (string)($row['surgical_history'] ?? ''),
            'familyHistory' => (string)($row['family_history'] ?? ''),
            'mentalHealthHistory' => (string)($row['mental_health_history'] ?? ''),
            'medications' => (string)($row['medications'] ?? ''),
            'allergies' => (string)($row['allergies'] ?? ''),
            'systolic' => (string)($row['bp_systolic'] ?? ''),
            'diastolic' => (string)($row['bp_diastolic'] ?? ''),
            'weightKg' => (string)($row['weight'] ?? ''),
            'heightCm' => (string)($row['height_cm'] ?? ''),
            'temperatureC' => (string)($row['temperature_c'] ?? ''),
            'pulse' => (string)($row['pulse'] ?? ''),
            'respiratoryRate' => (string)($row['respiratory_rate'] ?? ''),
            'oxygenSaturation' => (string)($row['oxygen_saturation'] ?? ''),
            'fundalHeightCm' => (string)($row['fundal_height'] ?? ''),
            'fetalHeartRate' => (string)($row['fetal_heart_rate'] ?? ''),
            'estimatedBabyWeightGrams' => (string)($row['estimated_baby_weight_grams'] ?? ''),
            'hemoglobin' => (string)($row['hemoglobin'] ?? ''),
            'bloodGroup' => (string)($row['blood_group'] ?? ''),
            'rhesusFactor' => (string)($row['rhesus_factor'] ?? ''),
            'hiv' => (string)($row['hiv_status'] ?? ''),
            'syphilis' => (string)($row['syphilis_status'] ?? ''),
            'urineProtein' => (string)($row['urine_protein'] ?? ''),
            'urineGlucose' => (string)($row['urine_glucose'] ?? ''),
            'hepatitisB' => (string)($row['hepatitis_b_status'] ?? ''),
            'malaria' => (string)($row['malaria_status'] ?? ''),
            'sickleCell' => (string)($row['sickle_cell_status'] ?? ''),
            'ultrasoundSummary' => (string)($row['ultrasound_summary'] ?? ''),
            'investigationSource' => (string)($row['investigation_source'] ?? ''),
            'otherTests' => (string)($row['other_tests'] ?? ''),
            'nextAppointmentDate' => (string)($row['next_visit_date'] ?? ''),
            'riskFactors' => (string)($row['risk_factors'] ?? ''),
            'priorityFindings' => (string)($row['priority_findings'] ?? ''),
            'missingAssessments' => (string)($row['missing_assessments'] ?? ''),
            'followUp' => (string)($row['follow_up'] ?? ''),
            'carePlan' => (string)($row['care_plan'] ?? ''),
            'referralFacility' => (string)($row['referral_facility'] ?? ''),
            'referralReason' => (string)($row['referral_reason'] ?? ''),
            'referralStatus' => match ((string)($row['referral_status'] ?? '')) { 'pending', 'in_transit', 'sent' => 'sent', 'arrived', 'received' => 'received', 'completed' => 'completed', default => 'not-started' },
            'referralOutcome' => (string)($row['outcome'] ?? ''),
            'postpartumStatus' => ($row['pregnancy_status'] ?? '') === 'delivered' ? 'postpartum' : 'pregnant',
            'deliveryDate' => (string)($row['delivery_date'] ?? ''),
            'postpartumFollowUpDate' => (string)($row['postpartum_followup_date'] ?? ''),
            'careTeamMessage' => (string)($row['care_team_message'] ?? ''),
            'lastIvrCallDate' => (string)($row['last_ivr_call'] ?? ''),
            'lastIvrOutcome' => (string)($row['last_ivr_outcome'] ?? ''),
            'clinicianApproved' => !empty($row['reviewed_at']) || !empty($row['reviewer_first_name']),
            'reviewedBy' => trim((string)($row['reviewer_first_name'] ?? '') . ' ' . (string)($row['reviewer_last_name'] ?? '')),
            'reviewedAt' => (string)($row['reviewed_at'] ?? ''),
            'createdAt' => (string)($row['mother_created_at'] ?? ''),
        ];
    }

    $ids = implode(',', array_fill(0, count($motherIds), '?'));
    $stmt = $db->prepare(
        "SELECT r.report_id, r.mother_id, r.report_date, r.symptoms_json, r.onset_at, r.severity,
                r.symptom_pattern, r.worsening, r.already_sought_care, r.reported_temperature,
                r.reported_systolic, r.reported_diastolic, r.additional_notes, r.reference_code, r.status AS report_status,
                a.alert_id, a.status AS alert_status
         FROM tbl_symptom_reports r LEFT JOIN tbl_alerts a ON a.report_id = r.report_id
         WHERE r.mother_id IN ($ids) ORDER BY r.report_date DESC, r.report_id DESC LIMIT 500"
    );
    $stmt->execute($motherIds);
    $reportRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $symptomIds = [];
    foreach ($reportRows as $row) $symptomIds = array_merge($symptomIds, array_map('intval', json_decode((string)$row['symptoms_json'], true) ?: []));
    $symptomIds = array_values(array_unique(array_filter($symptomIds)));
    $symptomNames = [];
    if ($symptomIds) {
        $marks = implode(',', array_fill(0, count($symptomIds), '?'));
        $stmt = $db->prepare("SELECT symptom_id, symptom_name, symptom_name_rw FROM tbl_symptoms WHERE symptom_id IN ($marks)");
        $stmt->execute($symptomIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $symptomNames[(int)$row['symptom_id']] = [
                'en' => (string)$row['symptom_name'],
                'rw' => (string)($row['symptom_name_rw'] ?: $row['symptom_name']),
            ];
        }
    }
    $reports = [];
    $alertIds = [];
    foreach ($reportRows as $row) {
        $id = (int)$row['report_id'];
        if (!empty($row['alert_id'])) $alertIds[] = (int)$row['alert_id'];
        $alertStatus = (string)($row['alert_status'] ?? $row['report_status'] ?? 'pending');
        $status = match ($alertStatus) {
            'acknowledged' => 'acknowledged',
            'contacted' => 'contacted',
            'referred' => 'referred',
            'closed', 'resolved' => 'closed',
            default => 'new',
        };
        $motherId = (int)$row['mother_id'];
        $lang = ($languageByMother[$motherId] ?? 'en') === 'rw' ? 'rw' : 'en';
        $names = array_map(static fn(int $sid): string => $symptomNames[$sid][$lang] ?? '', array_map('intval', json_decode((string)$row['symptoms_json'], true) ?: []));
        $reports[] = [
            'id' => (string)$id,
            'patientId' => (string)$motherId,
            'symptoms' => array_values(array_filter($names)),
            'notes' => (string)($row['additional_notes'] ?? ''),
            'onset' => (string)($row['onset_at'] ?? ''),
            'severity' => ucfirst((string)($row['severity'] ?? '')),
            'pattern' => match ((string)($row['symptom_pattern'] ?? '')) { 'comes_goes' => 'Comes and goes', 'continuous' => 'Constant', default => '' },
            'worsening' => (int)$row['worsening'] ? 'Yes' : 'No',
            'contactedChw' => in_array($status, ['acknowledged', 'contacted', 'referred', 'closed'], true),
            'visitedFacility' => (bool)$row['already_sought_care'],
            'temperatureReading' => (string)($row['reported_temperature'] ?? ''),
            'bloodPressureReading' => ($row['reported_systolic'] && $row['reported_diastolic']) ? $row['reported_systolic'] . '/' . $row['reported_diastolic'] : '',
            'reportedAt' => (string)$row['report_date'],
            'status' => $status,
            'actions' => [],
            'reviewed' => $status !== 'new',
            'referenceCode' => (string)($row['reference_code'] ?? ''),
        ];
    }
    $actions = [];
    if ($alertIds) {
        $marks = implode(',', array_fill(0, count($alertIds), '?'));
        $stmt = $db->prepare(
            "SELECT e.alert_id, e.event_type, e.event_note, e.created_at, actor.f_name, actor.l_name
             FROM tbl_alert_events e LEFT JOIN tbl_users actor ON actor.u_id = e.actor_user_id
             WHERE e.alert_id IN ($marks) ORDER BY e.created_at"
        );
        $stmt->execute($alertIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!in_array((string)$row['event_type'], ['acknowledged', 'contacted', 'referred', 'closed'], true)) continue;
            $actions[(int)$row['alert_id']][] = [
                'status' => (string)$row['event_type'],
                'actor' => trim((string)($row['f_name'] ?? '') . ' ' . (string)($row['l_name'] ?? '')),
                'note' => (string)($row['event_note'] ?? ''),
                'occurredAt' => (string)$row['created_at'],
            ];
        }
        foreach ($reports as &$report) {
            foreach ($reportRows as $row) {
                if ((string)$row['report_id'] === $report['id'] && !empty($row['alert_id'])) {
                    $report['actions'] = $actions[(int)$row['alert_id']] ?? [];
                    break;
                }
            }
        }
        unset($report);
    }

    $stmt = $db->prepare("SELECT checkin_id, mother_id, checkin_date, has_eaten, fruit_vegetable, nausea_or_difficulty, food_access_difficulty, notes, created_at FROM tbl_nutrition_checkins WHERE mother_id IN ($ids) ORDER BY created_at DESC LIMIT 500");
    $stmt->execute($motherIds);
    $checkins = array_map(static fn(array $row): array => [
        'id' => (string)$row['checkin_id'],
        'patientId' => (string)$row['mother_id'],
        'ateToday' => $row['has_eaten'] === null ? 'Not sure' : ((int)$row['has_eaten'] ? 'Yes' : 'No'),
        'ateFruitOrVegetables' => (int)$row['fruit_vegetable'] ? 'Yes' : 'No',
        'nauseaOrEatingDifficulty' => (int)$row['nausea_or_difficulty'] ? 'Yes' : 'No',
        'foodAccessDifficulty' => (int)$row['food_access_difficulty'] ? 'Yes' : 'No',
        'notes' => (string)($row['notes'] ?? ''),
        'recordedAt' => (string)($row['created_at'] ?? $row['checkin_date']),
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));

    $stmt = $db->prepare(
        "SELECT m.mother_id, x.message_id, x.sender_id, x.receiver_id, x.message_body, x.sent_at,
                sender.f_name AS sender_first, sender.l_name AS sender_last
         FROM tbl_messages x JOIN tbl_mothers m ON m.mother_id = x.mother_id
         JOIN tbl_users sender ON sender.u_id = x.sender_id
         WHERE m.mother_id IN ($ids) ORDER BY x.sent_at, x.message_id"
    );
    $stmt->execute($motherIds);
    $messageRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $requests = [];
    foreach ($messageRows as $row) {
        if ((int)$row['sender_id'] !== (int)$user['u_id']) continue;
        $key = (int)$row['message_id'];
        $requests[] = [
            'id' => (string)$key,
            'patientId' => (string)$row['mother_id'],
            'message' => (string)$row['message_body'],
            'requestedAt' => (string)$row['sent_at'],
            'responses' => [],
            'reviewed' => false,
        ];
    }
    foreach ($messageRows as $row) {
        if ((int)$row['receiver_id'] !== (int)$user['u_id']) continue;
        foreach ($requests as &$request) {
            if ($request['patientId'] === (string)$row['mother_id'] && strtotime($row['sent_at']) >= strtotime($request['requestedAt'])) {
                $request['responses'][] = [
                    'message' => (string)$row['message_body'],
                    'responder' => trim((string)$row['sender_first'] . ' ' . (string)$row['sender_last']),
                    'respondedAt' => (string)$row['sent_at'],
                ];
            }
        }
        unset($request);
    }

    return ['patients' => $patients, 'symptomReports' => $reports, 'followUpRequests' => $requests, 'nutritionCheckIns' => $checkins];
}

function mobile_auth_mother_followup(PDO $db, array $mother): array
{
    $motherId = (int)$mother['mother_id'];
    $language = ($mother['preferred_language'] ?? '') === 'rw' ? 'rw' : 'en';
    $stmt = $db->prepare(
        'SELECT f.facility_name, chw.f_name AS chw_first_name, chw.l_name AS chw_last_name, chw.phone AS chw_phone
         FROM tbl_mothers m
         LEFT JOIN tbl_facilities f ON f.facility_id = m.facility_id
         LEFT JOIN tbl_users chw ON chw.u_id = m.chw_id
         WHERE m.mother_id = ?'
    );
    $stmt->execute([$motherId]);
    $careContacts = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $mother = array_merge($mother, $careContacts);

    $stmt = $db->prepare(
        'SELECT report_id, reference_code, report_date, symptoms_json, status,
                severity, additional_notes
         FROM tbl_symptom_reports WHERE mother_id = ?
         ORDER BY report_date DESC, report_id DESC LIMIT 30'
    );
    $stmt->execute([$motherId]);
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $allIds = [];
    foreach ($reports as $report) {
        $allIds = array_merge($allIds, array_map('intval', json_decode((string)$report['symptoms_json'], true) ?: []));
    }
    $symptomNames = [];
    $allIds = array_values(array_unique(array_filter($allIds)));
    if ($allIds) {
        $marks = implode(',', array_fill(0, count($allIds), '?'));
        $stmt = $db->prepare("SELECT symptom_id, symptom_name, symptom_name_rw FROM tbl_symptoms WHERE symptom_id IN ($marks) ORDER BY symptom_name");
        $stmt->execute($allIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $symptomNames[(int)$row['symptom_id']] = (string)($language === 'rw' && $row['symptom_name_rw'] ? $row['symptom_name_rw'] : $row['symptom_name']);
        }
    }
    $reports = array_map(static function (array $report) use ($symptomNames): array {
        $ids = array_map('intval', json_decode((string)$report['symptoms_json'], true) ?: []);
        return [
            'id' => (int)$report['report_id'],
            'referenceCode' => (string)($report['reference_code'] ?: 'Report ' . $report['report_id']),
            'reportedAt' => (string)$report['report_date'],
            'status' => (string)$report['status'],
            'symptoms' => array_values(array_filter(array_map(static fn(int $id): ?string => $symptomNames[$id] ?? null, $ids))),
            'severity' => (string)($report['severity'] ?? ''),
            'notes' => (string)($report['additional_notes'] ?? ''),
        ];
    }, $reports);

    $stmt = $db->prepare(
        'SELECT r.referral_id, r.referral_date, r.referral_reason, r.status,
                r.arrival_confirmed, r.outcome, r.outcome_notes, f.facility_name
         FROM tbl_referrals r LEFT JOIN tbl_facilities f ON f.facility_id = r.referred_to_facility
         WHERE r.mother_id = ? ORDER BY r.referral_date DESC, r.referral_id DESC LIMIT 30'
    );
    $stmt->execute([$motherId]);
    $referrals = array_map(static fn(array $row): array => [
        'id' => (int)$row['referral_id'],
        'date' => (string)$row['referral_date'],
        'facility' => (string)($row['facility_name'] ?? ''),
        'reason' => (string)($row['referral_reason'] ?? ''),
        'status' => (string)$row['status'],
        'arrivalConfirmed' => (bool)$row['arrival_confirmed'],
        'outcome' => (string)($row['outcome'] ?? ''),
        'outcomeNotes' => (string)($row['outcome_notes'] ?? ''),
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));

    $stmt = $db->prepare(
        "SELECT p.pregnancy_id, p.edd, p.ultrasound_edd, p.pregnancy_status,
                p.lmp, p.delivery_date,
                CASE
                    WHEN p.lmp IS NOT NULL THEN DATEDIFF(CURRENT_DATE, p.lmp)
                    WHEN p.ultrasound_edd IS NOT NULL THEN 280 - DATEDIFF(p.ultrasound_edd, CURRENT_DATE)
                    ELSE NULL
                END AS gestation_days
         FROM tbl_pregnancies p WHERE p.mother_id = ?
         ORDER BY (p.pregnancy_status = 'active') DESC, p.created_at DESC LIMIT 1"
    );
    $stmt->execute([$motherId]);
    $pregnancy = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $anc = null;
    if ($pregnancy) {
        $stmt = $db->prepare(
            'SELECT blood_group, next_visit_date FROM tbl_anc_visits
             WHERE mother_id = ? AND pregnancy_id = ?
             ORDER BY visit_date DESC, anc_id DESC LIMIT 1'
        );
        $stmt->execute([$motherId, (int)$pregnancy['pregnancy_id']]);
        $anc = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $stmt = $db->prepare(
        'SELECT missing_assessments, care_plan FROM tbl_maternal_history
         WHERE mother_id = ? ORDER BY created_at DESC LIMIT 1'
    );
    $stmt->execute([$motherId]);
    $history = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'profile' => [
            'id' => $motherId,
            'name' => trim((string)$mother['f_name'] . ' ' . (string)$mother['l_name']),
            'bloodGroup' => (string)($anc['blood_group'] ?? ''),
            'dueDate' => (string)(($pregnancy['edd'] ?? '') ?: ($pregnancy['ultrasound_edd'] ?? '')),
            'nextAppointmentDate' => (string)($anc['next_visit_date'] ?? ''),
            'missingAssessments' => (string)($history['missing_assessments'] ?? ''),
            'carePlan' => (string)($history['care_plan'] ?? ''),
            'phone' => (string)($mother['phone'] ?? ''),
            'consentGiven' => (bool)($mother['consent_given'] ?? false),
            'preferredLanguage' => (string)($mother['preferred_language'] ?? ''),
            'facility' => (string)($mother['facility_name'] ?? ''),
            'pregnancyStatus' => (string)($pregnancy['pregnancy_status'] ?? ''),
            'pregnancyResult' => 'Positive',





            'gestationalAgeWeeks' => $pregnancy && $pregnancy['gestation_days'] !== null
                ? (string)intdiv(max(0, min(280, (int)$pregnancy['gestation_days'])), 7) : '',
            'gestationalAgeDays' => $pregnancy && $pregnancy['gestation_days'] !== null
                ? (string)(max(0, min(280, (int)$pregnancy['gestation_days'])) % 7) : '',
            'deliveryDate' => (string)($pregnancy['delivery_date'] ?? ''),
            'chwName' => trim((string)($mother['chw_first_name'] ?? '') . ' ' . (string)($mother['chw_last_name'] ?? '')),
            'chwPhone' => (string)($mother['chw_phone'] ?? ''),
        ],
        'reports' => $reports,
        'referrals' => $referrals,
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string)($_GET['action'] ?? '');
$input = mobile_auth_body();

if ($action === 'login' && $method === 'POST') {
    $identifier = trim((string)($input['identifier'] ?? $input['email'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $stmt = $db->prepare('SELECT * FROM tbl_users WHERE usn = ? OR email = ? LIMIT 1');
    $stmt->execute([$identifier, $identifier]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || !verifyUserPassword($password, (string)$row['pwd'])) {
        mobile_auth_reply(['error' => 'Incorrect username/email or password.'], 401);
    }
    if ((int)$row['is_active'] === 0) {
        mobile_auth_reply(['error' => 'Your account is not active. Please contact your administrator.'], 403);
    }
    if ((int)$row['log_status'] !== 1) {
        mobile_auth_reply(['error' => 'Your account is disabled. Please contact your administrator.'], 403);
    }
    if (mobile_auth_role((int)$row['log_role']) === null) {
        mobile_auth_reply(['error' => 'This account role cannot use the mobile app.'], 403);
    }
    if (mobile_auth_password_change_required($db, (int)$row['u_id'])) {
        mobile_auth_reply([
            'error' => 'Change your temporary password in the web portal before signing in to the mobile app.',
            'passwordChangeRequired' => true,
        ], 403);
    }

    try {
        $token = mobile_auth_issue_token($db, $row);
    } catch (Throwable $error) {
        error_log('M-CARE mobile login failed: ' . $error->getMessage());
        mobile_auth_reply(['error' => 'We could not sign you in right now. Please try again.'], 500);
    }
    mobile_auth_reply([
        'user' => mobile_auth_public_user($row),
        'token' => $token,
        'expiresIn' => 30 * 24 * 60 * 60,
    ]);
}

if ($action === 'logout' && $method === 'POST') {
    $token = mobile_auth_bearer();
    if ($token !== '') {
        $db->prepare('DELETE FROM mcare_mobile_sessions WHERE token_hash = ?')
            ->execute([hash('sha256', $token)]);
    }
    mobile_auth_reply(['ok' => true]);
}

if ($action === 'preferred_language' && $method === 'POST') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    $language = (string)($input['language'] ?? '');
    if (!in_array($language, ['en', 'rw'], true)) {
        mobile_auth_reply(['error' => 'Choose English or Kinyarwanda.'], 422);
    }
    $userId = (int)$user['u_id'];
    $db->beginTransaction();
    try {
        $db->prepare('UPDATE tbl_users SET preferred_language = ? WHERE u_id = ? AND is_active = 1')
            ->execute([$language, $userId]);
        if ((int)$user['log_role'] === 5 && !empty($user['mother_id'])) {
            $db->prepare('UPDATE tbl_mothers SET preferred_language = ? WHERE mother_id = ? AND is_active = 1')
                ->execute([$language, (int)$user['mother_id']]);
        }
        audit_log($db, $userId, 'UPDATE_INTERFACE_LANGUAGE', 'tbl_users', $userId, null, ['preferred_language' => $language]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Mobile interface language update failed: ' . $error->getMessage());
        mobile_auth_reply(['error' => 'Could not save your language preference.'], 500);
    }
    mobile_auth_reply(['ok' => true]);
}

if ($action === 'home' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) {
        mobile_auth_reply(['error' => 'The mother home screen is only available to mother accounts.'], 403);
    }
    mobile_auth_reply(mobile_auth_mother_home($db, (int)$user['u_id']));
}

if ($action === 'roadmap' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'The mother roadmap is only available to mother accounts.'], 403);
    mobile_auth_reply(mobile_auth_mother_roadmap($db, (int)$user['u_id']));
}

if ($action === 'symptoms' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'Symptom reporting is only available to mother accounts.'], 403);
    mobile_auth_reply(mobile_auth_symptoms($db, mobile_auth_mother_profile($db, (int)$user['u_id'])));
}

if ($action === 'report' && $method === 'POST') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'Symptom reporting is only available to mother accounts.'], 403);
    try {
        $result = mobile_auth_submit_report($db, mobile_auth_mother_profile($db, (int)$user['u_id']), (int)$user['u_id'], $input);
        mobile_auth_reply($result, 201);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('M-CARE mobile symptom report failed: ' . $error->getMessage());
        mobile_auth_reply(['error' => 'We could not save that request. Please try again or contact your care team.'], 500);
    }
}

if ($action === 'followup' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'Report follow-up is only available to mother accounts.'], 403);
    mobile_auth_reply(mobile_auth_mother_followup($db, mobile_auth_mother_profile($db, (int)$user['u_id'])));
}

if ($action === 'messages' && in_array($method, ['GET', 'POST'], true)) {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'Care-team messages are only available to mother accounts.'], 403);
    $mother = mobile_auth_mother_profile($db, (int)$user['u_id']);
    $partnerId = !empty($mother['chw_id']) ? (int)$mother['chw_id'] : 0;
    if (!$partnerId && !empty($mother['facility_id'])) {
        $stmt = $db->prepare('SELECT u_id FROM tbl_users WHERE facility_id = ? AND log_role IN (2,4) AND is_active = 1 ORDER BY log_role, u_id LIMIT 1');
        $stmt->execute([(int)$mother['facility_id']]);
        $partnerId = (int)($stmt->fetchColumn() ?: 0);
    }
    if (!$partnerId) mobile_auth_reply(['partner' => null, 'messages' => []]);

    if ($method === 'POST') {
        $message = trim((string)($input['message'] ?? ''));
        if ($message === '' || mb_strlen($message, 'UTF-8') > 4000) {
            mobile_auth_reply(['error' => 'Enter a message of up to 4,000 characters.'], 422);
        }
        $db->prepare('INSERT INTO tbl_messages(sender_id, receiver_id, mother_id, subject, message_body) VALUES(?, ?, ?, ?, ?)')
            ->execute([(int)$user['u_id'], $partnerId, (int)$mother['mother_id'], 'Mobile care-team message', $message]);
    } else {
        $db->prepare('UPDATE tbl_messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND mother_id = ? AND is_read = 0')
            ->execute([$partnerId, (int)$user['u_id'], (int)$mother['mother_id']]);
    }

    $stmt = $db->prepare(
        'SELECT message_id, sender_id, receiver_id, message_body, sent_at
         FROM tbl_messages WHERE mother_id = ? AND
             ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
         ORDER BY sent_at, message_id LIMIT 100'
    );
    $stmt->execute([(int)$mother['mother_id'], (int)$user['u_id'], $partnerId, $partnerId, (int)$user['u_id']]);
    $messages = array_map(static fn(array $row): array => [
        'id' => (int)$row['message_id'],
        'isMine' => (int)$row['sender_id'] === (int)$user['u_id'],
        'body' => (string)$row['message_body'],
        'sentAt' => (string)$row['sent_at'],
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    $stmt = $db->prepare('SELECT f_name, l_name FROM tbl_users WHERE u_id = ?');
    $stmt->execute([$partnerId]);
    $partner = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    mobile_auth_reply([
        'partner' => trim((string)($partner['f_name'] ?? '') . ' ' . (string)($partner['l_name'] ?? '')),
        'messages' => $messages,
    ], $method === 'POST' ? 201 : 200);
}

if ($action === 'education' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'Education content is only available to mother accounts.'], 403);
    $mother = mobile_auth_mother_profile($db, (int)$user['u_id']);
    $language = ($mother['preferred_language'] ?? '') === 'rw' ? 'rw' : 'en';
    $stmt = $db->prepare(
        "SELECT content_id, title, content_body, category, trimester, language
         FROM tbl_education_content WHERE is_active = 1 AND language = ?
         ORDER BY CASE WHEN trimester = 'all' THEN 1 ELSE 0 END, category, title"
    );
    $stmt->execute([$language]);
    $items = array_map(static fn(array $row): array => [
        'id' => (int)$row['content_id'],
        'title' => (string)$row['title'],
        'body' => (string)$row['content_body'],
        'category' => (string)($row['category'] ?? ''),
        'trimester' => (string)($row['trimester'] ?? 'all'),
        'language' => (string)$row['language'],
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    mobile_auth_reply(['language' => $language, 'items' => $items]);
}

if ($action === 'nutrition' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) {
        mobile_auth_reply(['error' => 'Nutrition check-ins are only available to mother accounts.'], 403);
    }
    mobile_auth_reply(mobile_auth_mother_nutrition($db, (int)$user['u_id']));
}

if ($action === 'nutrition_checkin' && $method === 'POST') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) {
        mobile_auth_reply(['error' => 'Nutrition check-ins are only available to mother accounts.'], 403);
    }
    $stmt = $db->prepare(
        "SELECT m.mother_id,
                (SELECT p.pregnancy_id FROM tbl_pregnancies p
                 WHERE p.mother_id = m.mother_id AND p.pregnancy_status = 'active'
                 ORDER BY p.created_at DESC LIMIT 1) AS pregnancy_id
         FROM tbl_users u JOIN tbl_mothers m ON m.mother_id = u.mother_id
         WHERE u.u_id = ? AND m.is_active = 1"
    );
    $stmt->execute([(int)$user['u_id']]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$profile) mobile_auth_reply(['error' => 'Your account is not linked to an active maternal profile.'], 403);

    $notes = trim((string)($input['notes'] ?? ''));
    if (mb_strlen($notes) > 300) mobile_auth_reply(['error' => 'Notes must be 300 characters or fewer.'], 422);
    $answers = [
        (string)($input['ateToday'] ?? ''),
        (string)($input['ateFruitOrVegetables'] ?? ''),
        (string)($input['nauseaOrEatingDifficulty'] ?? ''),
        (string)($input['foodAccessDifficulty'] ?? ''),
    ];
    if (!in_array($answers[0], ['Yes', 'No', 'Not sure'], true)
        || !in_array($answers[1], ['Yes', 'No', 'Not sure'], true)
        || !in_array($answers[2], ['Yes', 'No'], true)
        || !in_array($answers[3], ['Yes', 'No'], true)) {
        mobile_auth_reply(['error' => 'Answer each nutrition check-in question before saving.'], 422);
    }

    $stmt = $db->prepare(
        'INSERT INTO tbl_nutrition_checkins
            (mother_id, pregnancy_id, checkin_date, meals_per_day, has_eaten,
             fruit_vegetable, nausea_or_difficulty, food_access_difficulty, notes, recorded_by)
         VALUES (?, ?, CURRENT_DATE, NULL, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (int)$profile['mother_id'],
        $profile['pregnancy_id'] === null ? null : (int)$profile['pregnancy_id'],
        $answers[0] === 'Yes' ? 1 : ($answers[0] === 'No' ? 0 : null),
        $answers[1] === 'Yes' ? 1 : ($answers[1] === 'No' ? 0 : null),
        $answers[2] === 'Yes' ? 1 : 0,
        $answers[3] === 'Yes' ? 1 : 0,
        $notes,
        (int)$user['u_id'],
    ]);
    mobile_auth_reply(['ok' => true], 201);
}




if ($action === 'clinical_update' && $method === 'POST') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    $role = (int)$user['log_role'];
    if (!in_array($role, [1, 2, 3, 4], true)) mobile_auth_reply(['error' => 'Clinical updates are not available to this account.'], 403);
    $kind = (string)($input['kind'] ?? '');
    $motherId = (int)($input['patientId'] ?? 0);
    $scope = "mother_id = ? AND is_active = 1 AND consent_given = 1";
    $params = [$motherId];
    if ($role === 3) { $scope .= ' AND chw_id = ?'; $params[] = (int)$user['u_id']; }
    elseif (in_array($role, [2, 4], true)) { $scope .= ' AND facility_id = ?'; $params[] = (int)$user['facility_id']; }
    $stmt = $db->prepare("SELECT mother_id FROM tbl_mothers WHERE $scope LIMIT 1");
    $stmt->execute($params);
    if (!$stmt->fetchColumn()) mobile_auth_reply(['error' => 'This maternal record is outside your authorized scope.'], 403);

    if ($kind === 'report_action') {
        $reportId = (int)($input['reportId'] ?? 0);
        $status = (string)($input['status'] ?? '');
        $note = trim((string)($input['note'] ?? ''));
        if (!in_array($status, ['acknowledged', 'contacted', 'referred', 'closed'], true)) mobile_auth_reply(['error' => 'Choose a valid report action.'], 422);
        if (mb_strlen($note, 'UTF-8') > 500) mobile_auth_reply(['error' => 'Action note must be 500 characters or fewer.'], 422);
        $stmt = $db->prepare('SELECT a.alert_id FROM tbl_symptom_reports r JOIN tbl_alerts a ON a.report_id = r.report_id WHERE r.report_id = ? AND r.mother_id = ? LIMIT 1');
        $stmt->execute([$reportId, $motherId]);
        $alertId = (int)($stmt->fetchColumn() ?: 0);
        if (!$alertId) mobile_auth_reply(['error' => 'The report alert was not found.'], 404);
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE tbl_alerts SET status = ?, acknowledged_by = CASE WHEN ? = ? THEN ? ELSE acknowledged_by END, acknowledged_at = CASE WHEN ? = ? THEN CURRENT_TIMESTAMP ELSE acknowledged_at END WHERE alert_id = ?')
                ->execute([$status, $status, 'acknowledged', (int)$user['u_id'], $status, 'acknowledged', $alertId]);
            $db->prepare("UPDATE tbl_symptom_reports SET status = ? WHERE report_id = ?")
                ->execute([$status === 'closed' ? 'closed' : 'reviewed', $reportId]);
            $db->prepare('INSERT INTO tbl_alert_events(alert_id, actor_user_id, event_type, event_note) VALUES(?,?,?,?)')
                ->execute([$alertId, (int)$user['u_id'], $status, $note]);
            audit_log($db, (int)$user['u_id'], 'MOBILE_SYMPTOM_REPORT_ACTION', 'tbl_symptom_reports', $reportId, null, ['status' => $status]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        mobile_auth_reply(['ok' => true]);
    }

    if ($kind === 'patient_update') {
        $updates = is_array($input['updates'] ?? null) ? $input['updates'] : [];
        $db->beginTransaction();
        try {
            if (($updates['postpartumStatus'] ?? '') === 'postpartum') {
                $delivery = trim((string)($updates['deliveryDate'] ?? ''));
                $followup = trim((string)($updates['postpartumFollowUpDate'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $delivery)) mobile_auth_reply(['error' => 'Enter a valid delivery date.'], 422);
                $stmt = $db->prepare("UPDATE tbl_pregnancies SET pregnancy_status = 'delivered', delivery_date = ?, postpartum_followup_date = NULLIF(?, '') WHERE mother_id = ? AND pregnancy_status = 'active'");
                $stmt->execute([$delivery, $followup, $motherId]);
            }
            $refUpdates = [];
            foreach (['referralStatus' => 'status', 'referralReason' => 'referral_reason', 'referralOutcome' => 'outcome'] as $key => $column) {
                if (array_key_exists($key, $updates)) $refUpdates[$column] = (string)$updates[$key];
            }
            if ($refUpdates) {
                if (isset($refUpdates['status'])) {
                    $refUpdates['status'] = match ($refUpdates['status']) {
                        'sent' => 'in_transit', 'received' => 'arrived', 'completed' => 'completed', default => 'pending',
                    };
                }
                $set = implode(', ', array_map(static fn(string $column): string => $column . ' = ?', array_keys($refUpdates)));
                $stmt = $db->prepare("UPDATE tbl_referrals SET $set WHERE referral_id = (SELECT referral_id FROM tbl_referrals WHERE mother_id = ? ORDER BY referral_date DESC, referral_id DESC LIMIT 1)");
                $stmt->execute([...array_values($refUpdates), $motherId]);
            }
            audit_log($db, (int)$user['u_id'], 'MOBILE_MATERNAL_RECORD_UPDATED', 'tbl_mothers', $motherId, null, ['fields' => array_keys($updates)]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        mobile_auth_reply(['ok' => true]);
    }

    if ($kind === 'message_reply') {
        $requestId = (int)($input['requestId'] ?? 0);
        $message = trim((string)($input['message'] ?? ''));
        if ($message === '' || mb_strlen($message, 'UTF-8') > 4000) mobile_auth_reply(['error' => 'Enter a reply of up to 4,000 characters.'], 422);
        $stmt = $db->prepare('SELECT sender_id FROM tbl_messages WHERE message_id = ? AND mother_id = ?');
        $stmt->execute([$requestId, $motherId]);
        $motherAccountId = (int)($stmt->fetchColumn() ?: 0);
        if (!$motherAccountId) mobile_auth_reply(['error' => 'The message thread was not found.'], 404);
        $db->prepare('INSERT INTO tbl_messages(sender_id, receiver_id, mother_id, subject, message_body) VALUES(?, ?, ?, ?, ?)')
            ->execute([(int)$user['u_id'], $motherAccountId, $motherId, 'Care-team reply', $message]);
        mobile_auth_reply(['ok' => true], 201);
    }

    mobile_auth_reply(['error' => 'Unknown clinical update type.'], 400);
}

if ($action === 'clinical_register' && $method === 'POST') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if (!in_array((int)$user['log_role'], [1, 2, 4], true)) mobile_auth_reply(['error' => 'Only authorized facility staff can register a maternal profile.'], 403);
    $person = is_array($input['patient'] ?? null) ? $input['patient'] : [];
    $nameParts = preg_split('/\s+/', trim((string)($person['name'] ?? '')), 2);
    $firstName = trim((string)($nameParts[0] ?? ''));
    $lastName = trim((string)($nameParts[1] ?? ''));
    $phone = trim((string)($person['phone'] ?? ''));
    if ($firstName === '' || $phone === '') mobile_auth_reply(['error' => 'Mother name and phone are required.'], 422);
    if (empty($person['consent'])) mobile_auth_reply(['error' => 'Record consent before saving this profile.'], 422);

    $facilityId = !empty($user['facility_id']) ? (int)$user['facility_id'] : null;
    if (!$facilityId && !empty($person['facility'])) {
        $stmt = $db->prepare('SELECT facility_id FROM tbl_facilities WHERE LOWER(facility_name) = LOWER(?) AND is_active = 1 LIMIT 1');
        $stmt->execute([trim((string)$person['facility'])]);
        $matchedFacility = $stmt->fetchColumn();
        $facilityId = $matchedFacility ? (int)$matchedFacility : null;
    }
    $chwId = null;
    if (!empty($person['communityHealthWorker'])) {
        $chwSql = "SELECT u_id FROM tbl_users WHERE log_role = 3 AND is_active = 1 AND LOWER(TRIM(CONCAT_WS(' ', f_name, l_name))) = LOWER(?)";
        $chwParams = [trim((string)$person['communityHealthWorker'])];
        if ($facilityId !== null) {
            $chwSql .= ' AND facility_id = ?';
            $chwParams[] = $facilityId;
        }
        $stmt = $db->prepare($chwSql . ' LIMIT 1');
        $stmt->execute($chwParams);
        $matchedChw = $stmt->fetchColumn();
        $chwId = $matchedChw ? (int)$matchedChw : null;
    }
    $language = in_array(strtolower((string)($person['preferredLanguage'] ?? '')), ['rw', 'kinyarwanda'], true) ? 'rw' : 'en';
    $language = $language === 'en' && strtolower((string)($person['preferredLanguage'] ?? '')) === 'english' ? 'en' : $language;
    $nullable = static fn(string $key): ?string => trim((string)($person[$key] ?? '')) ?: null;

    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'INSERT INTO tbl_mothers
                (national_id, f_name, l_name, dob, phone, emergency_contact_name, emergency_contact_phone,
                 address, district, sector, cell, village, preferred_language,
                 consent_given, consent_at, chw_id, facility_id, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP, ?, ?, ?)'
        );
        $stmt->execute([
            $nullable('nationalId'), $firstName, $lastName, $nullable('dateOfBirth'), $phone,
            $nullable('emergencyContactName'), $nullable('emergencyContactPhone'),
            $nullable('address'), $nullable('district'), $nullable('sector'), $nullable('cell'), $nullable('village'),
            $language, $chwId, $facilityId, (int)$user['u_id'],
        ]);
        $motherId = (int)$db->lastInsertId();

        $pregnancyId = null;
        $pregnancyResult = strtolower((string)($person['pregnancyResult'] ?? ''));
        $hasPregnancy = $pregnancyResult !== '' || $nullable('lastMenstrualPeriod') || $nullable('estimatedDueDate');
        if ($hasPregnancy) {
            $pregnancyStatus = strtolower((string)($person['postpartumStatus'] ?? '')) === 'postpartum' ? 'delivered'
                : (in_array($pregnancyResult, ['positive', 'confirmed'], true) ? 'active' : 'pending');
            $stmt = $db->prepare(
                'INSERT INTO tbl_pregnancies
                    (mother_id, lmp, edd, ultrasound_edd, dating_source, dating_confidence, gravida, parity,
                     pregnancy_status, confirmed_by, confirmed_at, confirmation_method,
                     pregnancy_test_date, delivery_date, postpartum_followup_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $motherId, $nullable('lastMenstrualPeriod'), $nullable('estimatedDueDate'),
                strtolower((string)($person['datingMethod'] ?? '')) === 'ultrasound' ? $nullable('estimatedDueDate') : null,
                $nullable('datingMethod') ?: 'lmp', $nullable('datingSource') ?: 'unknown',
                is_numeric($person['gravida'] ?? null) ? (int)$person['gravida'] : 1,
                is_numeric($person['para'] ?? null) ? (int)$person['para'] : 0,
                $pregnancyStatus, (int)$user['u_id'], $nullable('confirmationDate') ? $nullable('confirmationDate') . ' 00:00:00' : null,
                $nullable('confirmationMethod'), $nullable('pregnancyTestDate'),
                $nullable('deliveryDate'), $nullable('postpartumFollowUpDate'),
            ]);
            $pregnancyId = (int)$db->lastInsertId();
        }

        $stmt = $db->prepare(
            'INSERT INTO tbl_maternal_history
                (mother_id, pregnancy_id, previous_pregnancies, living_children, pregnancy_outcomes,
                 previous_delivery_mode, last_birth_date, birth_spacing, current_symptoms, complications,
                 conditions, surgical_history, family_history, mental_health_history, medications, allergies,
                 risk_factors, priority_findings, missing_assessments, follow_up, care_plan, care_team_message,
                 recorded_by, reviewed_by, reviewed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
        );
        $stmt->execute([
            $motherId, $pregnancyId, $nullable('previousPregnancies'), $nullable('livingChildren'),
            $nullable('pregnancyOutcomes'), $nullable('previousDeliveryMode'), $nullable('lastBirthDate'),
            $nullable('birthSpacing'), $nullable('currentSymptoms'), $nullable('complications'),
            $nullable('conditions'), $nullable('surgicalHistory'), $nullable('familyHistory'),
            $nullable('mentalHealthHistory'), $nullable('medications'), $nullable('allergies'),
            $nullable('riskFactors'), $nullable('priorityFindings'), $nullable('missingAssessments'),
            $nullable('followUp'), $nullable('carePlan'), $nullable('careTeamMessage'),
            (int)$user['u_id'], (int)$user['u_id'],
        ]);

        if ($pregnancyId && array_filter([
            $nullable('systolic'), $nullable('diastolic'), $nullable('weightKg'), $nullable('hemoglobin'),
            $nullable('urineProtein'), $nullable('fetalHeartRate'),
        ])) {
            $stmt = $db->prepare(
                'INSERT INTO tbl_anc_visits
                    (pregnancy_id, mother_id, visit_date, weight, bp_systolic, bp_diastolic, fundal_height,
                     fetal_heart_rate, hemoglobin, urine_protein, urine_glucose, hiv_status, syphilis_status,
                     height_cm, temperature_c, respiratory_rate, pulse, oxygen_saturation,
                     estimated_baby_weight_grams, blood_group, rhesus_factor, hepatitis_b_status, malaria_status,
                     sickle_cell_status, ultrasound_summary, investigation_source, other_tests, next_visit_date, notes,
                     recorded_by, facility_id)
                 VALUES (?, ?, CURRENT_DATE, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $pregnancyId, $motherId, $nullable('weightKg'), $nullable('systolic'), $nullable('diastolic'),
                $nullable('fundalHeightCm'), $nullable('fetalHeartRate'), $nullable('hemoglobin'),
                $nullable('urineProtein'), $nullable('urineGlucose'), $nullable('hiv'), $nullable('syphilis'),
                $nullable('heightCm'), $nullable('temperatureC'), $nullable('respiratoryRate'),
                $nullable('pulse'), $nullable('oxygenSaturation'), $nullable('estimatedBabyWeightGrams'),
                $nullable('bloodGroup'), $nullable('rhesusFactor'), $nullable('hepatitisB'), $nullable('malaria'),
                $nullable('sickleCell'), $nullable('ultrasoundSummary'), $nullable('investigationSource'),
                $nullable('otherTests'), $nullable('nextAppointmentDate'), null, (int)$user['u_id'], $facilityId,
            ]);
        }

        $accountEmail = strtolower(trim((string)($person['motherAccountEmail'] ?? '')));
        if ($accountEmail !== '') {
            $stmt = $db->prepare("UPDATE tbl_users SET mother_id = ? WHERE LOWER(email) = ? AND log_role = 5 AND mother_id IS NULL");
            $stmt->execute([$motherId, $accountEmail]);
        }
        audit_log($db, (int)$user['u_id'], 'MOBILE_MATERNAL_PROFILE_CREATED', 'tbl_mothers', $motherId, null, ['facility_id' => $facilityId]);
        $db->commit();
        mobile_auth_reply(['motherId' => $motherId], 201);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('M-CARE mobile registration failed: ' . $error->getMessage());
        mobile_auth_reply(['error' => 'Could not save the maternal profile. Check the required fields and try again.'], 500);
    }
}

if ($action === 'clinical_records' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if (!in_array((int)$user['log_role'], [1, 2, 3, 4], true)) {
        mobile_auth_reply(['error' => 'Clinical records are not available to this account.'], 403);
    }
    mobile_auth_reply(mobile_auth_staff_records($db, $user));
}

if ($action === 'me' && $method === 'GET') {
    $row = mobile_auth_current_user($db);
    if (!$row || mobile_auth_role((int)$row['log_role']) === null) {
        mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    }
    mobile_auth_reply(['user' => mobile_auth_public_user($row)]);
}

if ($action === 'refresh' && $method === 'POST') {
    $token = mobile_auth_bearer();
    if ($token === '') mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    $tokenHash = hash('sha256', $token);
    $stmt = $db->prepare(
        'SELECT u.* FROM mcare_mobile_sessions s
         JOIN tbl_users u ON u.u_id = s.user_id
         WHERE s.token_hash = ? AND s.revoked_at IS NULL
           AND u.is_active = 1 AND u.log_status = 1'
    );
    $stmt->execute([$tokenHash]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || mobile_auth_role((int)$row['log_role']) === null) {
        mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    }
    $db->prepare(
        'UPDATE mcare_mobile_sessions
         SET expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 30 DAY)
         WHERE token_hash = ? AND revoked_at IS NULL'
    )->execute([$tokenHash]);
    mobile_auth_reply(['user' => mobile_auth_public_user($row), 'expiresIn' => 30 * 24 * 60 * 60]);
}

if ($action === 'notifications' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    $userId = (int)$user['u_id'];
    $stmt = $db->prepare(
        'SELECT notif_id, notif_type, notif_message, reference_id, reference_type, is_read, created_at
         FROM tbl_notifications WHERE user_id = ?
         ORDER BY created_at DESC, notif_id DESC LIMIT 50'
    );
    $stmt->execute([$userId]);
    $items = array_map(static fn(array $row): array => [
        'id' => (int)$row['notif_id'],
        'type' => (string)$row['notif_type'],
        'message' => (string)$row['notif_message'],
        'referenceId' => $row['reference_id'] === null ? null : (int)$row['reference_id'],
        'referenceType' => (string)($row['reference_type'] ?? ''),
        'isRead' => (bool)$row['is_read'],
        'createdAt' => (string)$row['created_at'],
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    mobile_auth_reply(['notifications' => $items]);
}

if ($action === 'mark_notifications_read' && $method === 'POST') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    $db->prepare('UPDATE tbl_notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')
        ->execute([(int)$user['u_id']]);
    mobile_auth_reply(['ok' => true]);
}

if ($action === 'chat' && $method === 'POST') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'Chat is only available to mother accounts.'], 403);

    $message = trim((string)($input['message'] ?? ''));
    if ($message === '' || mb_strlen($message, 'UTF-8') > 2000) {
        mobile_auth_reply(['error' => 'Enter a message of up to 2,000 characters.'], 422);
    }

    $stmt = $db->prepare(
        'SELECT m.mother_id, m.preferred_language FROM tbl_users u
         JOIN tbl_mothers m ON m.mother_id = u.mother_id
         WHERE u.u_id = ? AND u.log_role = 5 AND m.is_active = 1'
    );
    $stmt->execute([(int)$user['u_id']]);
    $mother = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mother) mobile_auth_reply(['error' => 'Your account is not linked to an active maternal profile.'], 403);

    $motherId = (int)$mother['mother_id'];
    $userId = (int)$user['u_id'];
    $language = ($mother['preferred_language'] ?? '') === 'rw' ? 'rw' : 'en';

    require_once __DIR__ . '/inc/mcare_chat_intelligence.php';
    require_once __DIR__ . '/inc/mcare_llm.php';
    require_once __DIR__ . '/inc/rag_bridge.php';

    // Load or create conversation
    $stmt = $db->prepare(
        "SELECT conversation_id, conversation_state FROM tbl_mcare_chat_conversations
         WHERE mother_id = ? AND user_id = ? AND status = 'active'
         ORDER BY updated_at DESC LIMIT 1"
    );
    $stmt->execute([$motherId, $userId]);
    $conv = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$conv) {
        $state = mcare_chat_initial_state(mcare_chat_patient_context($db, $motherId));
        $db->prepare(
            "INSERT INTO tbl_mcare_chat_conversations(mother_id, user_id, language, status, conversation_state)
             VALUES(?, ?, ?, 'active', ?)"
        )->execute([$motherId, $userId, $language, json_encode($state, JSON_UNESCAPED_UNICODE)]);
        $convId = (int)$db->lastInsertId();
    } else {
        $convId = (int)$conv['conversation_id'];
        $state = json_decode((string)$conv['conversation_state'], true);
        if (!is_array($state)) $state = mcare_chat_initial_state(mcare_chat_patient_context($db, $motherId));
    }

    // Store user turn
    $normalized = mcare_chat_normalize($message);
    $extracted = mcare_chat_extract_structured($message, $language, $state['patient_context'] ?? []);
    mcare_chat_store_turn($db, $convId, 'mother', $message, $normalized, $extracted, implode(',', $extracted['intent'] ?? []));

    // Try rule-based reply first
    $ruleResult = mcare_chat_select_reply($message, $language, $state);
    if ($ruleResult !== null) {
        $reply = (string)$ruleResult['reply'];
        $state = $ruleResult['state'];
    } else {
        // Fall back to LLM
        $llmReply = null;
        try {
            $ragContext = mcare_rag_context($db, $motherId, $message, $language);
            $llmReply = mcare_llm_chat($message, $ragContext, $language, $state);
        } catch (Throwable $ignored) {}
        $reply = $llmReply ?? ($language === 'rw'
            ? 'Mbabarira, ntibishoboka gusubiza ubu. Vugana n\'umujyanama wawe w\'ubuzima.'
            : 'Sorry, I could not generate a response right now. Please contact your care team.');
    }

    // Store assistant turn and save state
    mcare_chat_store_turn($db, $convId, 'assistant', $reply, mcare_chat_normalize($reply), null, 'reply');
    mcare_chat_save_state($db, $convId, $state);

    // Load recent history (last 20 turns)
    $stmt = $db->prepare(
        "SELECT speaker, original_text, created_at FROM tbl_mcare_chat_turns
         WHERE conversation_id = ? ORDER BY turn_id DESC LIMIT 20"
    );
    $stmt->execute([$convId]);
    $turns = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
    $history = array_map(static fn(array $row): array => [
        'role' => (string)$row['speaker'],
        'text' => (string)$row['original_text'],
        'at' => (string)$row['created_at'],
    ], $turns);

    mobile_auth_reply(['reply' => $reply, 'history' => $history, 'conversationId' => $convId]);
}

if ($action === 'chat_history' && $method === 'GET') {
    $user = mobile_auth_current_user($db);
    if (!$user) mobile_auth_reply(['error' => 'Session expired. Please sign in again.'], 401);
    if ((int)$user['log_role'] !== 5) mobile_auth_reply(['error' => 'Chat is only available to mother accounts.'], 403);
    $userId = (int)$user['u_id'];
    $stmt = $db->prepare(
        'SELECT m.mother_id FROM tbl_users u JOIN tbl_mothers m ON m.mother_id = u.mother_id
         WHERE u.u_id = ? AND m.is_active = 1'
    );
    $stmt->execute([$userId]);
    $motherId = (int)($stmt->fetchColumn() ?: 0);
    if (!$motherId) mobile_auth_reply(['history' => [], 'conversationId' => null]);
    $stmt = $db->prepare(
        "SELECT conversation_id FROM tbl_mcare_chat_conversations
         WHERE mother_id = ? AND user_id = ? AND status = 'active'
         ORDER BY updated_at DESC LIMIT 1"
    );
    $stmt->execute([$motherId, $userId]);
    $convId = (int)($stmt->fetchColumn() ?: 0);
    if (!$convId) mobile_auth_reply(['history' => [], 'conversationId' => null]);
    $stmt = $db->prepare(
        'SELECT speaker, original_text, created_at FROM tbl_mcare_chat_turns
         WHERE conversation_id = ? ORDER BY turn_id DESC LIMIT 40'
    );
    $stmt->execute([$convId]);
    $turns = array_reverse($stmt->fetchAll(PDO::FETCH_ASSOC));
    $history = array_map(static fn(array $row): array => [
        'role' => (string)$row['speaker'],
        'text' => (string)$row['original_text'],
        'at' => (string)$row['created_at'],
    ], $turns);
    mobile_auth_reply(['history' => $history, 'conversationId' => $convId]);
}

mobile_auth_reply(['error' => 'Unknown mobile authentication action.'], 404);
