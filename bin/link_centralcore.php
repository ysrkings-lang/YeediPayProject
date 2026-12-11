<?php
declare(strict_types=1);
// Usage: php bin/link_centralcore.php CUSTOMER_CODE COLLECT_SLUG
// Reads CentralCore credentials from .env (CENTRALCORE_API_KEY, CENTRALCORE_API_SECRET,
// CENTRALCORE_SIGNING_SECRET, optional CENTRALCORE_SETTLE_ACCOUNT).
require_once __DIR__.'/../app/bootstrap.php';
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
if ($argc < 3) { fwrite(STDERR, "Usage: php bin/link_centralcore.php CUSTOMER_CODE COLLECT_SLUG\n"); exit(1); }

$db = Database::pdo();
try {
    $r = CentralCoreService::linkCustomer(
        $db,
        (string)$argv[1],
        (string)Env::get('CENTRALCORE_API_KEY', ''),
        (string)Env::get('CENTRALCORE_API_SECRET', ''),
        (string)Env::get('CENTRALCORE_SIGNING_SECRET', ''),
        (string)$argv[2],
        (string)Env::get('CENTRALCORE_SETTLE_ACCOUNT', '')
    );
} catch (Throwable $e) {
    fwrite(STDERR, 'Link failed: '.$e->getMessage()."\n");
    exit(1);
}

echo "Linked customer {$r['customer_code']} to CentralCore.\n";
echo "Internal merchant ID: {$r['merchant_id']}\n";
echo "Internal API key:     {$r['api_key']}\n";
echo "Internal API secret:  {$r['api_secret']}\n";
echo "Webhook secret:       {$r['webhook_secret']}\n";
echo "Collect URL:          {$r['collect_url']}\n";
echo "Copy the API secret and webhook secret now; they are shown only once.\n";
