<?php
declare(strict_types=1);
/** Client for the CentralCore collect API (payment links + signed webhooks). */
final class CentralCoreService {
    /** Parsed CENTRALCORE_COLLECT_URL: [base, slug] or null. */
    private static function collect(): ?array {
        $u = parse_url((string)Env::get('CENTRALCORE_COLLECT_URL',''));
        if (!$u || empty($u['host'])) return null;
        parse_str((string)($u['query'] ?? ''), $q);
        $slug = (string)($q['c'] ?? '');
        if ($slug === '') return null;
        return [($u['scheme'] ?? 'https').'://'.$u['host'].(isset($u['port']) ? ':'.$u['port'] : ''), $slug];
    }

    public static function configured(): bool { return self::collect() !== null; }

    private static function apiBase(): string {
        return rtrim((string)Env::get('CENTRALCORE_BASE_URL', 'https://centralcore.jlkcbank.in'), '/');
    }

    public static function verifySignature(string $rawBody, string $signature): bool {
        $secret = (string)Env::get('CENTRALCORE_WEBHOOK_SECRET','');
        if ($secret === '' || $signature === '') return false;
        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    /** Razorpay Checkout order from the permanent collect page (same call the /collect page makes). Returns checkout options or null. */
    public static function createCheckoutOrder(float $amount): ?array {
        $c = self::collect();
        if (!$c || $amount < 1) return null;
        [$base, $slug] = $c;
        $payload = json_encode(['amount' => number_format($amount, 2, '.', '')]);
        $url = $base.'/api/collect/page/'.rawurlencode($slug).'/order';
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n",
            'content' => $payload, 'timeout' => 20, 'ignore_errors' => true]]);
        $body = @file_get_contents($url, false, $ctx);
        $d = is_string($body) ? json_decode($body, true) : null;
        if (!is_array($d) || empty($d['key_id']) || empty($d['order_id'])) return null;
        return $d;
    }

    public static function ensureSchema(PDO $db): void {
        $db->exec("CREATE TABLE IF NOT EXISTS centralcore_links (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id BIGINT UNSIGNED NOT NULL,
            merchant_account_id BIGINT UNSIGNED NOT NULL,
            cc_key_id VARCHAR(80) NOT NULL,
            cc_secret_encrypted TEXT NOT NULL,
            cc_signing_secret_encrypted TEXT NOT NULL,
            collect_slug VARCHAR(80) NOT NULL,
            settle_account VARCHAR(40) NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            last_event_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_cc_customer(customer_id),
            UNIQUE KEY uq_cc_merchant(merchant_account_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * Creates the internal API key + webhook secret for a customer (shown once) and links them
     * to the CentralCore credentials for that customer's collect page.
     * @return array{customer_code:string,merchant_id:string,api_key:string,api_secret:string,webhook_secret:string,collect_url:string}
     */
    public static function linkCustomer(PDO $db, string $customerCode, string $ccKeyId, string $ccSecret, string $ccSigningSecret, string $collectSlug, string $settleAccount = ''): array {
        self::ensureSchema($db);
        $customer = TransactionService::customerByCode($db, strtoupper(trim($customerCode)));
        if (!$customer) throw new RuntimeException('Customer code not found');
        $ccKeyId = trim($ccKeyId);
        $collectSlug = trim($collectSlug);
        if ($ccKeyId === '' || $ccSecret === '' || $ccSigningSecret === '' || $collectSlug === '') {
            throw new InvalidArgumentException('CentralCore key ID, secret, signing secret and collect slug are all required');
        }
        $dup = $db->prepare('SELECT 1 FROM centralcore_links WHERE customer_id=? LIMIT 1');
        $dup->execute([(int)$customer['id']]);
        if ($dup->fetchColumn()) throw new RuntimeException('This customer is already linked to CentralCore');

        $merchant = MerchantApiService::provision($db, (string)$customer['code'], 'CentralCore', (string)($customer['service_callback_url'] ?? ''), '', 'LIVE');
        $ma = $db->prepare('SELECT id FROM merchant_accounts WHERE merchant_id=? LIMIT 1');
        $ma->execute([$merchant['merchant_id']]);
        $merchantAccountId = (int)$ma->fetchColumn();

        $db->prepare('INSERT INTO centralcore_links(customer_id,merchant_account_id,cc_key_id,cc_secret_encrypted,cc_signing_secret_encrypted,collect_slug,settle_account,active,created_at) VALUES(?,?,?,?,?,?,?,1,UTC_TIMESTAMP())')
            ->execute([(int)$customer['id'], $merchantAccountId, $ccKeyId, Crypto::encrypt($ccSecret), Crypto::encrypt($ccSigningSecret), $collectSlug, $settleAccount !== '' ? $settleAccount : null]);
        Audit::add($db, 'centralcore', 'centralcore.link', 'customer='.$customer['code'].' merchant='.$merchant['merchant_id'].' cc_key='.$ccKeyId);

        return [
            'customer_code' => (string)$customer['code'],
            'merchant_id' => (string)$merchant['merchant_id'],
            'api_key' => (string)$merchant['api_key'],
            'api_secret' => (string)$merchant['api_secret'],
            'webhook_secret' => (string)$merchant['webhook_secret'],
            'collect_url' => self::apiBase().'/collect/?c='.rawurlencode($collectSlug),
        ];
    }

    /**
     * Idempotent hook for customer create/edit: links a not-yet-linked customer to CentralCore
     * using the credentials and collect link in .env. Returns the new internal credentials
     * (same shape as MerchantApiService::provision) when a link was created, otherwise null.
     * Never throws.
     */
    public static function ensureCustomerLink(PDO $db, string $customerCode): ?array {
        try {
            $slug = self::collect()[1] ?? '';
            $keyId = trim((string)Env::get('CENTRALCORE_API_KEY', ''));
            $secret = trim((string)Env::get('CENTRALCORE_API_SECRET', ''));
            $signing = trim((string)Env::get('CENTRALCORE_SIGNING_SECRET', ''));
            if ($slug === '' || $keyId === '' || $secret === '' || $signing === '') return null;
            self::ensureSchema($db);
            $customer = TransactionService::customerByCode($db, strtoupper(trim($customerCode)));
            if (!$customer) return null;
            $dup = $db->prepare('SELECT 1 FROM centralcore_links WHERE customer_id=? LIMIT 1');
            $dup->execute([(int)$customer['id']]);
            if ($dup->fetchColumn()) return null;
            return self::linkCustomer($db, (string)$customer['code'], $keyId, $secret, $signing, $slug, (string)Env::get('CENTRALCORE_SETTLE_ACCOUNT', ''));
        } catch (Throwable $e) {
            Audit::add($db, 'centralcore', 'centralcore.link_failed', $customerCode.': '.$e->getMessage());
            return null;
        }
    }

    /** @return array{id:int,cc_key_id:string,cc_secret:string,collect_slug:string}|null */
    private static function linkForCustomerCode(PDO $db, string $customerCode): ?array {
        self::ensureSchema($db);
        $st = $db->prepare('SELECT l.* FROM centralcore_links l JOIN customers c ON c.id=l.customer_id WHERE c.code=? AND l.active=1 LIMIT 1');
        $st->execute([strtoupper(trim($customerCode))]);
        $r = $st->fetch();
        if (!$r) return null;
        return ['id' => (int)$r['id'], 'cc_key_id' => (string)$r['cc_key_id'], 'cc_secret' => Crypto::decrypt((string)$r['cc_secret_encrypted']), 'collect_slug' => (string)$r['collect_slug']];
    }

    /** Creates a payment link for a linked customer through the CentralCore API. */
    public static function createPaymentLink(PDO $db, string $customerCode, string $amount, string $reference): array {
        $link = self::linkForCustomerCode($db, $customerCode);
        if (!$link) throw new RuntimeException('Customer is not linked to CentralCore');
        return self::request('POST', '/api/collect/payment-links', json_encode(['amount' => $amount, 'reference' => $reference]), [
            'X-Api-Key: '.$link['cc_key_id'],
            'X-Api-Secret: '.$link['cc_secret'],
        ]);
    }

    private static function request(string $method, string $path, ?string $body, array $headers): array {
        $hdr = array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers);
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $hdr), 'content' => $body ?? '', 'timeout' => 20, 'ignore_errors' => true]]);
        $raw = @file_get_contents(self::apiBase().$path, false, $ctx);
        $d = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($d)) throw new RuntimeException('CentralCore did not return a JSON response');
        return $d;
    }

    /**
     * Verifies a CentralCore webhook against the global secret or any active linked signing secret.
     * Returns the matched link row (null for the global secret) or false when no secret matches.
     * @return array|null|false
     */
    public static function verifyWebhook(PDO $db, string $rawBody, string $signature): array|null|false {
        $sig = strtolower(trim($signature));
        if ($sig === '') return false;
        $global = (string)Env::get('CENTRALCORE_WEBHOOK_SECRET', '');
        if ($global !== '' && hash_equals(hash_hmac('sha256', $rawBody, $global), $sig)) return null;
        self::ensureSchema($db);
        foreach ($db->query('SELECT * FROM centralcore_links WHERE active=1')->fetchAll() as $row) {
            $secret = Crypto::decrypt((string)$row['cc_signing_secret_encrypted']);
            if ($secret !== '' && hash_equals(hash_hmac('sha256', $rawBody, $secret), $sig)) return $row;
        }
        return false;
    }
}
