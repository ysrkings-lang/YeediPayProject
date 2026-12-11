<?php
declare(strict_types=1);

final class PaymentRouteBusyException extends RuntimeException {}

/**
 * Exact-amount multi-QR allocator.
 *
 * A route is an enabled bank_profiles row explicitly bound to one active
 * bank_sms_devices row. The same route + exact amount is never allocated to
 * two live PENDING transactions at the same time.
 */
final class PaymentRouteService {
    private static bool $schemaReady = false;

    public static function enabled(): bool {
        return filter_var(Env::get('MULTI_QR_ROUTING_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function holdSeconds(): int {
        return max(120, min(1800, Env::int('PAYMENT_ROUTE_HOLD_SECONDS', 900)));
    }

    public static function reuseGuardSeconds(): int {
        return max(60, min(900, Env::int('PAYMENT_ROUTE_REUSE_GUARD_SECONDS', 300)));
    }

    public static function heartbeatTimeoutSeconds(): int {
        // WorkManager periodic heartbeat minimum is 15 minutes; allow a small grace.
        return max(900, min(3600, Env::int('ANDROID_RELAY_HEARTBEAT_TIMEOUT_SECONDS', 1500)));
    }

    public static function ensureSchema(PDO $db): void {
        if (self::$schemaReady) return;
        $bankCols = [];
        foreach ($db->query('SHOW COLUMNS FROM bank_profiles') as $r) {
            $bankCols[strtolower((string)$r['Field'])] = true;
        }
        if (!isset($bankCols['route_enabled'])) $db->exec('ALTER TABLE bank_profiles ADD COLUMN route_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER enabled');
        if (!isset($bankCols['sms_device_row_id'])) $db->exec('ALTER TABLE bank_profiles ADD COLUMN sms_device_row_id BIGINT UNSIGNED NULL AFTER route_enabled');
        if (!isset($bankCols['route_account_last4'])) $db->exec('ALTER TABLE bank_profiles ADD COLUMN route_account_last4 CHAR(4) NULL AFTER sms_device_row_id');
        if (!isset($bankCols['last_assigned_at'])) $db->exec('ALTER TABLE bank_profiles ADD COLUMN last_assigned_at DATETIME NULL AFTER route_account_last4');
        try { $db->exec('ALTER TABLE bank_profiles ADD INDEX idx_bank_payment_route(route_enabled, enabled, sms_device_row_id, rotation_order)'); } catch (Throwable $e) {}

        $txnCols = [];
        foreach ($db->query('SHOW COLUMNS FROM transactions') as $r) {
            $txnCols[strtolower((string)$r['Field'])] = true;
        }
        if (!isset($txnCols['route_sms_device_row_id'])) $db->exec('ALTER TABLE transactions ADD COLUMN route_sms_device_row_id BIGINT UNSIGNED NULL AFTER bank_id');
        if (!isset($txnCols['route_account_last4'])) $db->exec('ALTER TABLE transactions ADD COLUMN route_account_last4 CHAR(4) NULL AFTER route_sms_device_row_id');
        if (!isset($txnCols['route_reserved_until'])) $db->exec('ALTER TABLE transactions ADD COLUMN route_reserved_until DATETIME NULL AFTER route_account_last4');
        try { $db->exec('ALTER TABLE transactions ADD INDEX idx_txn_route_amount(route_sms_device_row_id, status, requested_amount, route_reserved_until)'); } catch (Throwable $e) {}
        try { $db->exec('ALTER TABLE transactions ADD INDEX idx_txn_bank_amount(bank_id, status, requested_amount, created_at)'); } catch (Throwable $e) {}
        self::$schemaReady = true;
    }

    /**
     * Pure selector used by tests and DB allocator.
     * @param list<array<string,mixed>> $routes
     * @param array<int,bool> $busyRouteIds
     * @return array<string,mixed>|null
     */
    public static function selectCandidate(array $routes, array $busyRouteIds): ?array {
        $eligible = array_values(array_filter($routes, static function(array $r) use ($busyRouteIds): bool {
            $id = (int)($r['id'] ?? 0);
            $last4 = trim((string)($r['route_account_last4'] ?? ''));
            if ($last4 === '') $last4 = trim((string)($r['sms_device_account_last4'] ?? ''));
            return $id > 0
                && (int)($r['enabled'] ?? 0) === 1
                && (int)($r['route_enabled'] ?? 0) === 1
                && (int)($r['sms_device_active'] ?? 0) === 1
                && (int)($r['sms_device_health_ok'] ?? 1) === 1
                && (int)($r['sms_device_row_id'] ?? 0) > 0
                && preg_match('/^\d{4}$/', $last4) === 1
                && empty($busyRouteIds[$id]);
        }));
        if (!$eligible) return null;
        usort($eligible, static function(array $a, array $b): int {
            $aa = trim((string)($a['last_assigned_at'] ?? ''));
            $bb = trim((string)($b['last_assigned_at'] ?? ''));
            if ($aa === '' && $bb !== '') return -1;
            if ($aa !== '' && $bb === '') return 1;
            if ($aa !== $bb) return strcmp($aa, $bb);
            $ao = (int)($a['rotation_order'] ?? 0);
            $bo = (int)($b['rotation_order'] ?? 0);
            if ($ao !== $bo) return $ao <=> $bo;
            return (int)$a['id'] <=> (int)$b['id'];
        });
        return $eligible[0];
    }

    /**
     * Must be called inside the same DB transaction that inserts the payment.
     * Candidate bank rows are locked so concurrent customers cannot receive the
     * same route + amount collision.
     * @return array<string,mixed>
     */
    public static function allocateLocked(PDO $db, float $amount): array {
        self::ensureSchema($db);
        if (!$db->inTransaction()) {
            throw new LogicException('Payment route allocation requires a DB transaction');
        }
        $amountKey = number_format($amount, 2, '.', '');
        $heartbeatCutoff = gmdate('Y-m-d H:i:s', time() - self::heartbeatTimeoutSeconds());
        $q = $db->prepare("SELECT b.*, d.active AS sms_device_active,
                                    d.device_id AS sms_device_id,
                                    d.bank_code AS sms_device_bank_code,
                                    d.account_last4 AS sms_device_account_last4,
                                    d.source_type AS sms_device_source_type,
                                    d.heartbeat_required AS sms_device_heartbeat_required,
                                    d.last_heartbeat_at AS sms_device_last_heartbeat_at,
                                    CASE
                                      WHEN COALESCE(d.heartbeat_required,0)=0 THEN 1
                                      WHEN d.last_heartbeat_at IS NOT NULL AND d.last_heartbeat_at>=? THEN 1
                                      ELSE 0
                                    END AS sms_device_health_ok
                             FROM bank_profiles b
                             LEFT JOIN bank_sms_devices d ON d.id=b.sms_device_row_id
                             WHERE b.enabled=1 AND b.route_enabled=1
                             ORDER BY b.rotation_order,b.id
                             FOR UPDATE");
        $q->execute([$heartbeatCutoff]);
        $routes = $q->fetchAll();
        if (!$routes) {
            throw new RuntimeException('No payment QR route is enabled/bound to an SMS device.');
        }

        $busy = [];
        $busyKeys = [];
        $guardFrom = gmdate('Y-m-d H:i:s', time() - self::reuseGuardSeconds());
        $st = $db->prepare("SELECT bank_id,route_sms_device_row_id,route_account_last4
                            FROM transactions
                            WHERE ROUND(requested_amount,2)=ROUND(?,2)
                              AND (
                                  (status='PENDING' AND (route_reserved_until IS NULL OR route_reserved_until>UTC_TIMESTAMP()))
                                  OR
                                  (status='EXPIRED' AND confirmation_source='ROUTE_TIMEOUT' AND route_reserved_until>=?)
                              )");
        $st->execute([$amountKey,$guardFrom]);
        foreach ($st->fetchAll() as $row) {
            $busy[(int)$row['bank_id']] = true;
            $dev = (int)($row['route_sms_device_row_id'] ?? 0);
            $last4 = trim((string)($row['route_account_last4'] ?? ''));
            if ($dev > 0 && preg_match('/^\d{4}$/', $last4)) $busyKeys[$dev.'|'.$last4] = true;
        }
        // Two different QR profile IDs pointing to the same relay device/account are
        // one receiving route. Mark every profile on an already-busy endpoint busy.
        foreach ($routes as $candidate) {
            $dev = (int)($candidate['sms_device_row_id'] ?? 0);
            $last4 = trim((string)($candidate['route_account_last4'] ?? ''));
            if ($last4 === '') $last4 = trim((string)($candidate['sms_device_account_last4'] ?? ''));
            if ($dev > 0 && isset($busyKeys[$dev.'|'.$last4])) $busy[(int)$candidate['id']] = true;
        }

        $route = self::selectCandidate($routes, $busy);
        if (!$route) {
            throw new PaymentRouteBusyException('All payment channels for ₹'.$amountKey.' are currently busy. Preparing the next available payment QR automatically.');
        }
        $last4 = trim((string)($route['route_account_last4'] ?? ''));
        if ($last4 === '') $last4 = trim((string)($route['sms_device_account_last4'] ?? ''));
        if (!preg_match('/^\d{4}$/', $last4)) {
            throw new RuntimeException('Selected payment route is missing receiving account last-4 mapping.');
        }
        $route['resolved_account_last4'] = $last4;
        $route['reserved_until_utc'] = gmdate('Y-m-d H:i:s', time() + self::holdSeconds());
        return $route;
    }

    /**
     * @param list<array<string,mixed>> $routes
     * @return list<int>
     */
    public static function deviceScopedRouteIds(array $routes, int $deviceRowId, string $last4): array {
        $last4 = trim($last4);
        $out = [];
        foreach ($routes as $r) {
            if ((int)($r['enabled'] ?? 0) !== 1 || (int)($r['route_enabled'] ?? 0) !== 1) continue;
            if ((int)($r['sms_device_row_id'] ?? 0) !== $deviceRowId) continue;
            if (!hash_equals(trim((string)($r['route_account_last4'] ?? '')), $last4)) continue;
            $id = (int)($r['id'] ?? 0);
            if ($id > 0) $out[] = $id;
        }
        sort($out, SORT_NUMERIC);
        return array_values(array_unique($out));
    }

    /** @return list<int> */
    public static function bankIdsForSmsDevice(PDO $db, int $deviceRowId, string $last4): array {
        self::ensureSchema($db);
        $st = $db->prepare("SELECT b.id,b.enabled,b.route_enabled,b.sms_device_row_id,
                                   COALESCE(NULLIF(b.route_account_last4,''),d.account_last4) AS route_account_last4
                            FROM bank_profiles b
                            JOIN bank_sms_devices d ON d.id=b.sms_device_row_id AND d.active=1
                            WHERE b.sms_device_row_id=? AND b.enabled=1 AND b.route_enabled=1");
        $st->execute([$deviceRowId]);
        return self::deviceScopedRouteIds($st->fetchAll(), $deviceRowId, $last4);
    }

    public static function markAssigned(PDO $db, int $bankId): void {
        $db->prepare('UPDATE bank_profiles SET last_assigned_at=UTC_TIMESTAMP() WHERE id=?')->execute([$bankId]);
    }

    /** @return list<array<string,mixed>> */
    public static function routes(PDO $db): array {
        self::ensureSchema($db);
        $cutoff = gmdate('Y-m-d H:i:s', time() - self::heartbeatTimeoutSeconds());
        $st = $db->prepare("SELECT b.id,b.code,b.bank_name,b.vpa,b.enabled,b.route_enabled,b.sms_device_row_id,
                                  b.route_account_last4,b.rotation_order,b.last_assigned_at,
                                  d.name AS sms_device_name,d.device_id,d.active AS sms_device_active,d.last_seen_at,
                                  d.source_type AS sms_device_source_type,d.heartbeat_required AS sms_device_heartbeat_required,
                                  d.last_heartbeat_at AS sms_device_last_heartbeat_at,
                                  CASE
                                    WHEN COALESCE(d.heartbeat_required,0)=0 THEN 1
                                    WHEN d.last_heartbeat_at IS NOT NULL AND d.last_heartbeat_at>=? THEN 1
                                    ELSE 0
                                  END AS sms_device_health_ok
                           FROM bank_profiles b
                           LEFT JOIN bank_sms_devices d ON d.id=b.sms_device_row_id
                           ORDER BY b.rotation_order,b.id");
        $st->execute([$cutoff]);
        return $st->fetchAll();
    }

    public static function bind(PDO $db, int $bankId, int $deviceRowId, string $last4, bool $enabled = true): void {
        self::ensureSchema($db);
        $last4 = trim($last4);
        if (!preg_match('/^\d{4}$/', $last4)) throw new InvalidArgumentException('Receiving account last 4 is required');
        $bank = self::bankById($db, $bankId);
        if (!$bank) throw new InvalidArgumentException('Payment QR route not found');
        $st = $db->prepare('SELECT id,active,account_last4 FROM bank_sms_devices WHERE id=? LIMIT 1');
        $st->execute([$deviceRowId]);
        $device = $st->fetch();
        if (!$device) throw new InvalidArgumentException('SMS device not found');
        if (!(int)$device['active']) throw new InvalidArgumentException('SMS device is disabled');
        $known = [(string)$device['account_last4']];
        $extra = $db->prepare('SELECT account_last4 FROM bank_sms_device_accounts WHERE device_row_id=?');
        $extra->execute([$deviceRowId]);
        foreach ($extra->fetchAll(PDO::FETCH_COLUMN) as $v) $known[] = (string)$v;
        if (!in_array($last4, array_values(array_unique($known)), true)) {
            throw new InvalidArgumentException('This last-4 is not registered on the selected SMS device');
        }
        $db->prepare('UPDATE bank_profiles SET sms_device_row_id=?,route_account_last4=?,route_enabled=?,last_assigned_at=NULL WHERE id=?')
           ->execute([$deviceRowId,$last4,$enabled?1:0,$bankId]);
    }

    public static function disable(PDO $db, int $bankId): void {
        self::ensureSchema($db);
        $db->prepare('UPDATE bank_profiles SET route_enabled=0 WHERE id=?')->execute([$bankId]);
    }

    /** @return array<string,mixed>|null */
    public static function bankById(PDO $db, int $bankId): ?array {
        $st = $db->prepare('SELECT * FROM bank_profiles WHERE id=? LIMIT 1');
        $st->execute([$bankId]);
        $r = $st->fetch();
        return $r ?: null;
    }
}
