<?php
declare(strict_types=1);
// Re-sends withdrawal e-mails that failed (max 5 attempts each; the outbox is unique per request+event+recipient, so no duplicates).
// Run from cron, e.g. every 10 minutes: php bin/withdrawal_email_retry.php
require_once __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/../app/WithdrawalRequestValidator.php';
require_once __DIR__.'/../app/WithdrawalRequestService.php';
echo 'sent: '.\App\WithdrawalRequestService::retryOutbox(Database::pdo())."\n";
