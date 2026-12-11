<?php
declare(strict_types=1);
// Idempotent: creates/extends withdrawal_requests_v1 and adds the history, wallet-ledger and e-mail-outbox tables.
// Only adds; nothing existing is dropped. Safe to run more than once.
require_once __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/WithdrawalRequestValidator.php';
require_once __DIR__.'/../app/WithdrawalRequestService.php';
\App\WithdrawalRequestService::ensureSchema(Database::pdo());
echo "withdrawal-workflow-schema-ok\n";
