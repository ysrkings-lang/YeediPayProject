<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$args = array_slice($argv ?? [], 1);
$skipDb = in_array('--skip-db', $args, true);
$requireRoutingOff = in_array('--require-routing-off', $args, true);

require_once $root . '/app/Env.php';
Env::load($root . '/.env');
require_once $root . '/app/Database.php';

$errors = [];
$warnings = [];
$pass = static function (string $message): void { echo "PASS: {$message}\n"; };
$fail = static function (string $message) use (&$errors): void { $errors[] = $message; echo "FAIL: {$message}\n"; };
$warn = static function (string $message) use (&$warnings): void { $warnings[] = $message; echo "WARN: {$message}\n"; };
$bool = static fn(string $key, bool $default = false): bool => filter_var(Env::get($key, $default ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN);
$required = static function (string $key) use ($fail): string {
    $value = trim((string)Env::get($key, ''));
    if ($value === '' || str_starts_with($value, 'CHANGE_ME_')) $fail("{$key} is missing or still a CHANGE_ME placeholder");
    return $value;
};
$https = static function (string $key, bool $requiredUrl = true) use ($fail): void {
    $value = trim((string)Env::get($key, ''));
    if ($value === '' && !$requiredUrl) return;
    if ($value === '') { $fail("{$key} is required"); return; }
    $parts = parse_url($value);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($scheme !== 'https' || $host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
        $fail("{$key} must be a public HTTPS URL");
    }
};

echo "YEEDIPAY production preflight\n" . str_repeat('=', 60) . "\n";

if (PHP_VERSION_ID < 80100) $fail('PHP 8.1+ is required; found ' . PHP_VERSION);
else $pass('PHP ' . PHP_VERSION);
foreach (['PDO', 'pdo_mysql', 'openssl', 'curl'] as $extension) {
    if (!extension_loaded($extension)) $fail("Missing PHP extension: {$extension}");
    else $pass("PHP extension {$extension}");
}

$envFile = $root . '/.env';
if (!is_file($envFile)) {
    $fail('Live .env is missing. Copy .env.production.example to .env and fill real server values.');
} else {
    $pass('.env present');
    $perms = @fileperms($envFile);
    if ($perms !== false) {
        $mode = $perms & 0777;
        if (($mode & 0007) !== 0 || ($mode & 0020) !== 0) $warn('.env permissions are broader than recommended; use chmod 600 (or host-approved 640).');
    }
}

if (strtolower(trim((string)Env::get('APP_ENV', ''))) !== 'production') $fail('APP_ENV must be production');
else $pass('APP_ENV=production');

$appKey = $required('APP_KEY');
if ($appKey !== '' && strlen($appKey) < 32) $fail('APP_KEY must be at least 32 characters');
elseif ($appKey !== '') $pass('APP_KEY length');

foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS'] as $key) $required($key);
$https('ADMIN_PUBLIC_URL');
$https('SUPER_ADMIN_PUBLIC_URL');
$https('PAY_PUBLIC_URL');
$https('SMS_DEMO_PUBLIC_URL', false);

if (!$bool('SESSION_COOKIE_SECURE', true)) $fail('SESSION_COOKIE_SECURE must be true in production');
else $pass('secure session cookie enabled');
if ($bool('WEBHOOK_ALLOW_HTTP', false)) $fail('WEBHOOK_ALLOW_HTTP must be false in production');
else $pass('HTTP webhooks disabled');
if ($bool('ALLOW_WEB_SETUP', false)) $fail('ALLOW_WEB_SETUP must be false in production');
else $pass('web setup disabled');
if ($requireRoutingOff && $bool('MULTI_QR_ROUTING_ENABLED', false)) $fail('MULTI_QR_ROUTING_ENABLED must remain false during install/provisioning');
elseif ($requireRoutingOff) $pass('Multi-QR routing remains off for provisioning');

$storage = $root . '/storage';
if (!is_dir($storage)) $fail('storage/ directory is missing');
elseif (!is_writable($storage)) $fail('storage/ is not writable by the PHP user');
else $pass('storage/ writable');
foreach (['logs','cache'] as $child) {
    $path = $storage . '/' . $child;
    if (!is_dir($path)) $warn("storage/{$child} does not exist yet; installer should create it");
    elseif (!is_writable($path)) $fail("storage/{$child} is not writable");
}

if (!$skipDb && !$errors) {
    try {
        $db = Database::pdo();
        $value = $db->query('SELECT 1')->fetchColumn();
        if ((string)$value !== '1') $fail('Database SELECT 1 returned unexpected result');
        else {
            $pass('MySQL connection and SELECT 1');
            $version = (string)$db->query('SELECT VERSION()')->fetchColumn();
            echo "INFO: MySQL/MariaDB version {$version}\n";
        }
    } catch (Throwable $e) {
        $fail('Database connection failed: ' . $e->getMessage());
    }
} elseif ($skipDb) {
    echo "INFO: DB connection skipped by --skip-db\n";
}

echo str_repeat('-', 60) . "\n";
if ($errors) {
    echo 'NOT READY: ' . count($errors) . " blocking issue(s).\n";
    exit(1);
}
echo 'READY: production prerequisites passed';
if ($warnings) echo ' with ' . count($warnings) . ' warning(s)';
echo ".\n";
exit(0);
