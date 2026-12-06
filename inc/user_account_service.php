<?php
declare(strict_types=1);

require_once __DIR__ . '/password_security.php';

function mcare_create_user_account(PDO $db, array $input, int $actorId): int
{
    $length = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    $firstName = trim((string)($input['f_name'] ?? ''));
    $lastName = trim((string)($input['l_name'] ?? ''));
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $username = trim((string)($input['usn'] ?? ''));
    $phone = trim((string)($input['phone'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $role = filter_var($input['log_role'] ?? null, FILTER_VALIDATE_INT);

    if (!in_array($role, [1, 2, 3, 4, 5], true)) {
        throw new InvalidArgumentException('Choose a valid account role.');
    }
    if ($role !== 5 && ($firstName === '' || $length($firstName) > 50 || $lastName === '' || $length($lastName) > 50)) {
        throw new InvalidArgumentException('Enter first and last names (up to 50 characters each).');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $length($email) > 100) {
        throw new InvalidArgumentException('Enter a valid email address (up to 100 characters).');
    }
    if ($username === '' || $length($username) > 50 || !preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
        throw new InvalidArgumentException('Username must be 1–50 characters and use only letters, numbers, dots, dashes, or underscores.');
    }
    if ($role !== 5 && $length($phone) > 20) {
        throw new InvalidArgumentException('Phone number must be 20 characters or fewer.');
    }
    if (strlen($password) < 12 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        throw new InvalidArgumentException('Temporary password must have at least 12 characters, including a letter and a number.');
    }
    if (strlen($password) > 72) {
        throw new InvalidArgumentException('Temporary password must be no more than 72 bytes.');
    }
    $language = in_array(($input['preferred_language'] ?? ''), ['en', 'rw'], true)
        ? (string)$input['preferred_language']
        : 'en';
    $facilityId = null;
    $motherId = null;

    $db->beginTransaction();
    try {
        $duplicate = $db->prepare('SELECT 1 FROM tbl_users WHERE email=? OR usn=? LIMIT 1');
        $duplicate->execute([$email, $username]);
        if ($duplicate->fetchColumn()) {
            throw new InvalidArgumentException('That email address or username is already in use.');
        }

        if ($role === 5) {
            $motherId = filter_var($input['mother_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$motherId || $motherId < 1) {
                throw new InvalidArgumentException('Select an active mother profile for a woman account.');
            }
            $motherQuery = $db->prepare("SELECT mother_id,f_name,l_name,phone,facility_id,preferred_language FROM tbl_mothers WHERE mother_id=? AND is_active=1 AND EXISTS (SELECT 1 FROM tbl_pregnancies p WHERE p.mother_id=tbl_mothers.mother_id AND p.pregnancy_status='active') FOR UPDATE");
            $motherQuery->execute([$motherId]);
            $mother = $motherQuery->fetch(PDO::FETCH_ASSOC);
            if (!$mother) {
                throw new InvalidArgumentException('The selected mother profile is inactive or does not exist.');
            }
            $firstName = (string)$mother['f_name'];
            $lastName = (string)$mother['l_name'];
            $phone = (string)($mother['phone'] ?? '');
            $linked = $db->prepare('SELECT 1 FROM tbl_users WHERE mother_id=? LIMIT 1');
            $linked->execute([$motherId]);
            if ($linked->fetchColumn()) {
                throw new InvalidArgumentException('That mother already has a portal account.');
            }
            $facilityId = $mother['facility_id'] !== null ? (int)$mother['facility_id'] : null;
            $language = $mother['preferred_language'] === 'rw' ? 'rw' : 'en';
        } else {
            $postedFacility = filter_var($input['facility_id'] ?? null, FILTER_VALIDATE_INT);
            if (in_array($role, [2, 3, 4], true) && (!$postedFacility || $postedFacility < 1)) {
                throw new InvalidArgumentException('Select a facility for this staff account.');
            }
            if ($postedFacility && $postedFacility > 0) {
                $facility = $db->prepare('SELECT 1 FROM tbl_facilities WHERE facility_id=? AND is_active=1');
                $facility->execute([$postedFacility]);
                if (!$facility->fetchColumn()) {
                    throw new InvalidArgumentException('Choose an active facility.');
                }
                $facilityId = $postedFacility;
            }
        }

        $insert = $db->prepare('INSERT INTO tbl_users(f_name,l_name,email,phone,usn,pwd,log_role,facility_id,mother_id,preferred_language) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $insert->execute([
            $firstName, $lastName, $email, $phone !== '' ? $phone : null, $username,
            hashUserPassword($password), $role, $facilityId, $motherId, $language,
        ]);
        $userId = (int)$db->lastInsertId();
        $db->prepare('INSERT INTO tbl_password_updates(user_id,password_updated) VALUES(?,0)')->execute([$userId]);
        audit_log($db, $actorId, 'CREATE_USER_ACCOUNT', 'tbl_users', $userId, null, [
            'log_role' => $role,
            'facility_id' => $facilityId,
            'mother_id' => $motherId,
        ]);
        $db->commit();
        return $userId;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function mcare_toggle_user_account(PDO $db, int $userId, int $actorId): void
{
    if ($userId < 1) throw new InvalidArgumentException('Choose a valid user account.');

    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT log_role,is_active FROM tbl_users WHERE u_id=? FOR UPDATE');
        $query->execute([$userId]);
        $account = $query->fetch(PDO::FETCH_ASSOC);
        if (!$account) throw new InvalidArgumentException('That user account was not found.');

        $currentlyActive = (int)$account['is_active'] === 1;
        if ($currentlyActive && $userId === $actorId) {
            throw new InvalidArgumentException('You cannot deactivate your own account.');
        }
        if ($currentlyActive && (int)$account['log_role'] === 1) {
            $admins = (int)$db->query('SELECT COUNT(*) FROM tbl_users WHERE log_role=1 AND is_active=1')->fetchColumn();
            if ($admins <= 1) throw new InvalidArgumentException('You cannot deactivate the last active administrator.');
        }

        $newStatus = $currentlyActive ? 0 : 1;
        $db->prepare('UPDATE tbl_users SET is_active=? WHERE u_id=?')->execute([$newStatus, $userId]);
        audit_log($db, $actorId, $newStatus ? 'ACTIVATE_USER_ACCOUNT' : 'DEACTIVATE_USER_ACCOUNT', 'tbl_users', $userId, ['is_active' => (int)$account['is_active']], ['is_active' => $newStatus]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
