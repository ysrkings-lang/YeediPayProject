<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
$enable = in_array('--enable', array_slice($argv ?? [], 1), true);
require_once $root . '/app/bootstrap.php';
require_once $root . '/app/GoLiveGate.php';

$errors = [];
$bool = static fn(string $key, bool $default = false): bool => filter_var(Env::get($key, $default ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN);
$requireHttps = static function (string $key) use (&$errors): void {
    $value = trim((string)Env::get($key, ''));
    $parts = $value !== '' ? parse_url($value) : false;
    if ($parts === false || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || trim((string)($parts['host'] ?? '')) === '') {
        $errors[] = "{$key} must be configured as HTTPS before go-live.";
    }
};

if (strtolower(trim((string)Env::get('APP_ENV', ''))) !== 'production') $errors[] = 'APP_ENV must be production.';
if (strlen(trim((string)Env::get('APP_KEY', ''))) < 32) $errors[] = 'APP_KEY must be at least 32 characters.';
if (!$bool('SESSION_COOKIE_SECURE', true)) $errors[] = 'SESSION_COOKIE_SECURE must be true.';
if ($bool('WEBHOOK_ALLOW_HTTP', false)) $errors[] = 'WEBHOOK_ALLOW_HTTP must be false.';
if ($bool('ALLOW_WEB_SETUP', false)) $errors[] = 'ALLOW_WEB_SETUP must be false.';
foreach (['ADMIN_PUBLIC_URL','SUPER_ADMIN_PUBLIC_URL','PAY_PUBLIC_URL'] as $urlKey) $requireHttps($urlKey);

try {
    $db = Database::pdo();
    BankSmsService::ensureSchema($db);
    PaymentRouteService::ensureSchema($db);
    $result = GoLiveGate::evaluate(
        BankSmsService::devices($db),
        PaymentRouteService::routes($db),
        time(),
        PaymentRouteService::heartbeatTimeoutSeconds(),
        10
    );
} catch (Throwable $e) {
    fwrite(STDERR, "GO-LIVE GATE ERROR: {$e->getMessage()}\n");
    exit(1);
}

$errors = array_merge($errors, $result['errors']);
echo "YEEDIPAY strict production go-live gate\n" . str_repeat('=', 64) . "\n";
echo 'READY Android SIM routes: ' . $result['ready_android_count'] . "/10\n";
echo 'Enabled QR routes:        ' . $result['enabled_route_count'] . "/10\n";
echo 'Healthy QR routes:        ' . $result['healthy_route_count'] . "/10\n";
echo 'Distinct SIM device rows: ' . $result['distinct_route_device_count'] . "/10\n";
echo 'Duplicate endpoints:      ' . count($result['duplicate_endpoints']) . "\n";
foreach ($result['duplicate_endpoints'] as $endpoint => $names) {
    echo '  DUP ' . $endpoint . ' => ' . implode(', ', $names) . "\n";
}
if ($errors) {
    foreach ($errors as $error) echo "BLOCK: {$error}\n";
    echo "NOT READY: Multi-QR remains unchanged.\n";
    exit(2);
}

echo "READY: all strict 5-phone/10-SIM requirements passed.\n";
if (!$enable) {
    echo "INFO: read-only check only. Run with --enable to turn on MULTI_QR_ROUTING_ENABLED after controlled live payments.\n";
    exit(0);
}

$envPath = $root . '/.env';
if (!is_file($envPath) || !is_writable($envPath)) {
    fwrite(STDERR, "ENABLE ERROR: .env is missing or not writable.\n");
    exit(1);
}
$content = (string)file_get_contents($envPath);
if (preg_match('/^MULTI_QR_ROUTING_ENABLED=true$/mi', $content)) {
    echo "ENABLED: MULTI_QR_ROUTING_ENABLED is already true.\n";
    exit(0);
}
$backupDir = $root . '/storage/backup';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "ENABLE ERROR: cannot create storage/backup.\n"); exit(1);
}
$backup = $backupDir . '/.env.pre-go-live.' . gmdate('Ymd-His');
if (!copy($envPath, $backup)) { fwrite(STDERR, "ENABLE ERROR: could not back up .env.\n"); exit(1); }
@chmod($backup, 0600);

if (preg_match('/^MULTI_QR_ROUTING_ENABLED=.*$/mi', $content)) {
    $updated = preg_replace('/^MULTI_QR_ROUTING_ENABLED=.*$/mi', 'MULTI_QR_ROUTING_ENABLED=true', $content, 1);
} else {
    $updated = rtrim($content) . "\nMULTI_QR_ROUTING_ENABLED=true\n";
}
if (!is_string($updated)) { fwrite(STDERR, "ENABLE ERROR: could not prepare .env update.\n"); exit(1); }
$tmp = $envPath . '.tmp.' . bin2hex(random_bytes(4));
if (file_put_contents($tmp, $updated, LOCK_EX) === false) { fwrite(STDERR, "ENABLE ERROR: could not write temporary .env.\n"); exit(1); }
@chmod($tmp, 0600);
if (!rename($tmp, $envPath)) { @unlink($tmp); fwrite(STDERR, "ENABLE ERROR: atomic .env replacement failed.\n"); exit(1); }

echo "ENABLED: MULTI_QR_ROUTING_ENABLED=true\n";
echo "BACKUP: {$backup}\n";
echo "IMPORTANT: reload PHP-FPM/Apache if your host caches environment values.\n";
