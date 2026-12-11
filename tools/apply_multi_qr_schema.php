<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/bootstrap.php';
try {
    $db = Database::pdo();
    TransactionService::ensureSchema($db);
    BankSmsService::ensureSchema($db);
    PaymentRouteService::ensureSchema($db);
    GsmGatewayService::ensureSchema($db);
    echo "OK: multi-QR + GSM schema is ready.\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: ".$e->getMessage()."\n");
    exit(1);
}
