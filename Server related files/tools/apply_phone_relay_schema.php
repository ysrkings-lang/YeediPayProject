<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/bootstrap.php';
try {
    $db = Database::pdo();
    TransactionService::ensureSchema($db);
    BankSmsService::ensureSchema($db);
    PaymentRouteService::ensureSchema($db);
    echo "OK: Android Dual-SIM + Multi-QR schema is ready.\n";
    echo "Columns added/verified: bank_sms_devices.source_type, heartbeat_required, last_heartbeat_at; payment route reservation fields.\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: ".$e->getMessage()."\n"); exit(1);
}
