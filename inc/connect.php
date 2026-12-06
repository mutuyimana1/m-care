<?php
// Apache on local XAMPP does not inherit shell environment variables. Load the
// ignored project .env file when present, while keeping real credentials out of git.
$localEnvFile = dirname(__DIR__) . '/.env';
if (is_file($localEnvFile) && is_readable($localEnvFile)) {
    foreach (file($localEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key === '' || (getenv($key) !== false && getenv($key) !== '')) continue;
        if (strlen($value) >= 2 && (($value[0] === '"' && $value[-1] === '"') || ($value[0] === "'" && $value[-1] === "'"))) {
            $value = substr($value, 1, -1);
        }
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
}

session_start();
date_default_timezone_set('Africa/Kigali');

$databaseUrl = getenv('MCARE_DATABASE_URL');

try {
    if ($databaseUrl !== false && $databaseUrl !== '') {
        $url = parse_url($databaseUrl);
        if (!is_array($url) || empty($url['host']) || empty($url['path'])) {
            throw new RuntimeException('MCARE_DATABASE_URL must be a MySQL connection URL.');
        }
        if (isset($url['scheme']) && !in_array($url['scheme'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('MCARE_DATABASE_URL must use the mysql or mariadb scheme.');
        }
        $host = $url['host'];
        $port = $url['port'] ?? 3306;
        $database = ltrim($url['path'], '/');
        $user = rawurldecode($url['user'] ?? '');
        $password = rawurldecode($url['pass'] ?? '');
        parse_str($url['query'] ?? '', $query);
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
        $db = new PDO($dsn, $user, $password);
    } else {
        // Local MySQL/MariaDB or self-hosted production configuration.
        $host = getenv('MCARE_DB_HOST') ?: 'localhost';
        $port = (int)(getenv('MCARE_DB_PORT') ?: 3306);
        $user = getenv('MCARE_DB_USER') ?: 'root';
        $password = getenv('MCARE_DB_PASSWORD') ?: '';
        $database = getenv('MCARE_DB_NAME') ?: (getenv('MCARE_DB_DATABASE') ?: 'care_db');
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);
        $db = new PDO($dsn, $user, $password);
    }
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $db->exec("SET time_zone = '+02:00'");
    $conn = $db;
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    die("Contact system support if this error continues [DB Con err]");
} catch (RuntimeException $e) {
    error_log('DB configuration failed: ' . $e->getMessage());
    die("Contact system support if this error continues [DB Config err]");
}

$msg = '';
$msge = '';

try {
    $sqlsettings = $db->prepare("SELECT * FROM tbl_system_settings LIMIT 1");
    $sqlsettings->execute();
    $rowsettings = $sqlsettings->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    error_log('Database initialization failed while loading system settings: ' . $e->getMessage());
    die("The database connection works, but the M-CARE schema is missing or incomplete. Import care_db.sql and the required MySQL migrations, then reload the page.");
}
$com_name    = $rowsettings['system_name'] ?? 'M-CARE';
$com_email   = $rowsettings['system_email'] ?? '';
$com_contact = $rowsettings['system_contact'] ?? '';
$com_address = $rowsettings['system_address'] ?? '';
$com_logo    = $rowsettings['system_logo'] ?? 'logo.png';

function encryptor($action, $string) {
    $encrypt_method = "AES-256-CBC";
    $key = hash('sha256', 'MCARE_SECRET');
    $iv  = substr(hash('sha256', 'mcare@kigali'), 0, 16);
    if ($action == 'encrypt') return base64_encode(openssl_encrypt($string, $encrypt_method, $key, 0, $iv));
    return openssl_decrypt(base64_decode($string), $encrypt_method, $key, 0, $iv);
}

function generate_uuid(): string { return bin2hex(random_bytes(16)); }

// Load shared i18n and set up $t() for all pages
require_once __DIR__ . '/i18n.php';
$uiLang = 'en';
if (!empty($_SESSION['u_id'])) {
    $langRow = $db->prepare('SELECT preferred_language FROM tbl_users WHERE u_id=? LIMIT 1');
    $langRow->execute([(int)$_SESSION['u_id']]);
    $uiLang = $langRow->fetchColumn() ?: 'en';
    if (!in_array($uiLang, ['en','rw'], true)) $uiLang = 'en';
}
if (in_array($_SESSION['ui_language'] ?? '', ['en', 'rw'], true)) {
    $uiLang = $_SESSION['ui_language'];
}
$uiLanguage = $uiLang;
$t  = fn(string $text): string => mcare_t($text, $uiLang);
$te = fn(string $value): string => mcare_enum_t($value, $uiLang);

function audit_log($db, $user_id, $action, $table, $record_id, $old = null, $new = null) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $stmt = $db->prepare("INSERT INTO tbl_audit_log (user_id,action,table_name,record_id,old_values,new_values,ip_address) VALUES (?,?,?,?,?,?,?)");
    $stmt->execute([$user_id, $action, $table, $record_id, $old ? json_encode($old) : null, $new ? json_encode($new) : null, $ip]);
}

// Translate exact shared-catalog UI labels across legacy pages as they render.
// The callback deliberately skips scripts, styles, and textarea contents.
ob_start('mcare_translate_html');
