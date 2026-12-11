<?php
declare(strict_types=1);

/**
 * Direct HTTP receiver for Skyline/Ejoin GSM gateways.
 *
 * Ejoin recv-sms format (HTTP POST JSON):
 *   {"type":"recv-sms","sms_num":n,"sms":[[flag,port,epoch,sender,receiver,base64Body], ...]}
 * Only normal CREDIT SMS is forwarded to BankSmsService; OTP/debit/other SMS is ignored.
 */
final class GsmGatewayService {
    private static bool $schemaReady = false;

    public static function ensureSchema(PDO $db): void {
        if (self::$schemaReady) return;
        $db->exec("CREATE TABLE IF NOT EXISTS gsm_gateway_port_map (
            port_key VARCHAR(32) PRIMARY KEY,
            device_row_id BIGINT UNSIGNED NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL,
            INDEX idx_gsm_port_device(device_row_id,active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$schemaReady = true;
    }

    /**
     * Decode Ejoin recv-sms payload. Delivery reports are discarded.
     * @return list<array{port:string,received_epoch:int,sender:string,receiver:string,body:string}>
     */
    public static function decodeEjoinMessages(array $payload): array {
        if (strtolower(trim((string)($payload['type'] ?? ''))) !== 'recv-sms') {
            throw new InvalidArgumentException('Unsupported GSM gateway message type');
        }
        $items = $payload['sms'] ?? null;
        if (!is_array($items)) throw new InvalidArgumentException('GSM SMS array is missing');
        $out = [];
        foreach ($items as $item) {
            if (!is_array($item) || count($item) < 6) continue;
            if ((int)($item[0] ?? 1) !== 0) continue; // delivery report
            $port = self::normalizePort((string)($item[1] ?? ''));
            $epoch = (int)($item[2] ?? 0);
            $sender = trim((string)($item[3] ?? ''));
            $receiver = trim((string)($item[4] ?? ''));
            $encoded = (string)($item[5] ?? '');
            $decoded = base64_decode($encoded, true);
            $body = $decoded === false ? trim($encoded) : trim($decoded);
            if ($port === '' || $body === '') continue;
            $out[] = [
                'port' => $port,
                'received_epoch' => $epoch,
                'sender' => $sender,
                'receiver' => $receiver,
                'body' => $body,
            ];
        }
        return $out;
    }

    /**
     * Decode the simpler SMS-to-HTTP form used by several Skyline/Ejoin firmwares.
     * @return list<array{port:string,received_epoch:int,sender:string,receiver:string,body:string}>
     */
    public static function decodeForwardForm(array $form): array {
        $pick = static function(array $keys) use ($form): string {
            foreach ($keys as $k) {
                if (array_key_exists($k, $form) && trim((string)$form[$k]) !== '') return trim((string)$form[$k]);
            }
            return '';
        };
        $port = self::normalizePort($pick(['device_port','deviceport','port','slot','channel']));
        $sender = $pick(['sender','from','src','source']);
        $receiver = $pick(['receiver','to','dst','destination']);
        $body = $pick(['content','sms','message','text','body']);
        $charset = strtoupper($pick(['charset','encoding','content_charset']));
        if ($charset === 'BASE64' && $body !== '') {
            $decoded = base64_decode($body, true);
            if ($decoded !== false) $body = trim($decoded);
        }
        $timeRaw = $pick(['timestamp','time','sms_time','received_at']);
        $epoch = ctype_digit($timeRaw) ? (int)$timeRaw : 0;
        if ($epoch > 20000000000) $epoch = (int)floor($epoch / 1000);
        if ($port === '' || $body === '') throw new InvalidArgumentException('GSM forward form requires device port and SMS content');
        return [[
            'port'=>$port,
            'received_epoch'=>$epoch,
            'sender'=>$sender,
            'receiver'=>$receiver,
            'body'=>$body,
        ]];
    }

    public static function normalizePort(string $port): string {
        $port = strtoupper(trim($port));
        if ($port === '') return '';
        $port = preg_replace('/\s+/', '', $port) ?? '';
        if (!preg_match('/^\d{1,3}(?:\.(?:0?[1-9]|[1-9]\d)|[A-H])?$/', $port)) return '';
        return $port;
    }

    public static function mapPort(PDO $db, string $port, int $deviceRowId, bool $active = true): void {
        self::ensureSchema($db);
        $port = self::normalizePort($port);
        if ($port === '') throw new InvalidArgumentException('Gateway port must look like 1, 1.01 or 1A');
        $st = $db->prepare('SELECT id FROM bank_sms_devices WHERE id=? LIMIT 1');
        $st->execute([$deviceRowId]);
        if (!$st->fetchColumn()) throw new InvalidArgumentException('SMS device not found');
        $sql = "INSERT INTO gsm_gateway_port_map(port_key,device_row_id,active,updated_at)
                VALUES(?,?,?,UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE device_row_id=VALUES(device_row_id),active=VALUES(active),updated_at=UTC_TIMESTAMP()";
        $db->prepare($sql)->execute([$port,$deviceRowId,$active?1:0]);
    }

    /** @return list<array<string,mixed>> */
    public static function mappings(PDO $db): array {
        self::ensureSchema($db);
        return $db->query("SELECT m.port_key,m.device_row_id,m.active,m.updated_at,d.name,d.device_id,d.bank_code,d.account_last4,d.last_seen_at
                           FROM gsm_gateway_port_map m
                           JOIN bank_sms_devices d ON d.id=m.device_row_id
                           ORDER BY m.port_key")->fetchAll();
    }

    /** @return array<string,mixed>|null */
    private static function deviceForPort(PDO $db, string $port): ?array {
        self::ensureSchema($db);
        $st = $db->prepare("SELECT d.* FROM gsm_gateway_port_map m
                            JOIN bank_sms_devices d ON d.id=m.device_row_id
                            WHERE m.port_key=? AND m.active=1 AND d.active=1 LIMIT 1");
        $st->execute([$port]);
        $r = $st->fetch();
        return $r ?: null;
    }

    /** @return array{0:string,1:string} */
    public static function parseBasicAuthorization(string $header): array {
        $header = trim($header);
        if (!preg_match('/^Basic\s+(.+)$/i', $header, $m)) return ['', ''];
        $decoded = base64_decode(trim((string)$m[1]), true);
        if ($decoded === false || !str_contains($decoded, ':')) return ['', ''];
        [$user, $pass] = explode(':', $decoded, 2);
        return [(string)$user, (string)$pass];
    }

    private static function authenticateRequest(): void {
        $user = (string)(Env::get('GSM_GATEWAY_BASIC_USER', '') ?? '');
        $pass = (string)(Env::get('GSM_GATEWAY_BASIC_PASS', '') ?? '');
        if ($user === '' || $pass === '') {
            json_response(['ok'=>false,'error'=>'GSM gateway receiver is not configured'], 503);
        }
        $gotUser = (string)($_SERVER['PHP_AUTH_USER'] ?? '');
        $gotPass = (string)($_SERVER['PHP_AUTH_PW'] ?? '');
        if ($gotUser === '' && $gotPass === '') {
            $authHeader = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
            [$gotUser, $gotPass] = self::parseBasicAuthorization($authHeader);
        }
        if (!hash_equals($user, $gotUser) || !hash_equals($pass, $gotPass)) {
            header('WWW-Authenticate: Basic realm="YEEDIPAY GSM Gateway"');
            json_response(['ok'=>false,'error'=>'Unauthorized'], 401);
        }
        $allow = trim((string)(Env::get('GSM_GATEWAY_ALLOWED_IPS', '') ?? ''));
        if ($allow !== '') {
            $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $ips = array_values(array_filter(array_map('trim', explode(',', $allow))));
            if (!in_array($remote, $ips, true)) json_response(['ok'=>false,'error'=>'Source IP not allowed'], 403);
        }
    }

    public static function ingestEjoinHttp(PDO $db): never {
        self::authenticateRequest();
        self::ensureSchema($db);
        BankSmsService::ensureSchema($db);
        $raw = (string)file_get_contents('php://input');
        if ($raw === '' || strlen($raw) > 262144) json_response(['ok'=>false,'error'=>'Invalid request body'], 400);
        try {
            $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
            $payload = json_decode($raw, true);
            if (is_array($payload) && strtolower(trim((string)($payload['type'] ?? ''))) === 'recv-sms') {
                $messages = self::decodeEjoinMessages($payload);
            } else {
                $form = array_merge($_GET, $_POST);
                if (!$form && str_contains($contentType, 'application/x-www-form-urlencoded')) parse_str($raw, $form);
                $messages = self::decodeForwardForm(is_array($form) ? $form : []);
            }
        } catch (InvalidArgumentException $e) {
            json_response(['ok'=>false,'error'=>$e->getMessage()], 422);
        }
        $accepted = 0; $ignored = 0; $errors = [];
        foreach ($messages as $m) {
            // Do not send OTP/debit/other personal SMS into the payment matcher.
            if (!preg_match('/credit(?:ed)?/i', (string)$m['body'])) { $ignored++; continue; }
            $device = self::deviceForPort($db, (string)$m['port']);
            if (!$device) { $errors[] = ['port'=>$m['port'],'error'=>'unmapped_port']; continue; }
            $epoch = (int)$m['received_epoch'];
            $smsTime = $epoch > 0 ? gmdate('Y-m-d\TH:i:s\Z', $epoch) : gmdate('Y-m-d\TH:i:s\Z');
            $eventId = hash('sha256', (string)$m['port'].'|'.$epoch.'|'.(string)$m['sender'].'|'.(string)$m['body']);
            try {
                BankSmsService::ingestGatewayRawSms(
                    $db,
                    $device,
                    (string)$m['body'],
                    (string)$m['sender'],
                    $smsTime,
                    $eventId
                );
                $db->prepare('UPDATE bank_sms_devices SET last_seen_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=?')
                   ->execute([(int)$device['id']]);
                $accepted++;
            } catch (InvalidArgumentException $e) {
                // Invalid/non-payment bank SMS is ignored safely. Never log full SMS body.
                $errors[] = ['port'=>$m['port'],'error'=>$e->getMessage()];
            } catch (Throwable $e) {
                if ($db->inTransaction()) { try { $db->rollBack(); } catch (Throwable $ignoredEx) {} }
                $errors[] = ['port'=>$m['port'],'error'=>'processing_failed'];
            }
        }
        json_response(['ok'=>count($errors)===0,'accepted'=>$accepted,'ignored'=>$ignored,'errors'=>$errors], count($errors)===0 ? 200 : 207);
    }
}
