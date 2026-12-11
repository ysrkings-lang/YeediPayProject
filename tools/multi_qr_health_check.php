<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/bootstrap.php';

function line(string $label, string $value): void { echo str_pad($label, 34).$value.PHP_EOL; }
function yn(bool $v): string { return $v ? 'YES' : 'NO'; }

try {
    $db = Database::pdo();
    BankSmsService::ensureSchema($db);
    TransactionService::ensureSchema($db);
    GsmGatewayService::ensureSchema($db);

    echo "YEEDIPAY Multi-QR / GSM Health Check\n";
    echo str_repeat('=', 64)."\n";
    line('Multi-QR routing enabled:', yn(PaymentRouteService::enabled()));
    line('Route hold seconds:', (string)PaymentRouteService::holdSeconds());
    line('Route reuse guard seconds:', (string)PaymentRouteService::reuseGuardSeconds());

    $routes = PaymentRouteService::routes($db);
    $enabledRoutes = array_values(array_filter($routes, static fn(array $r): bool => (int)$r['enabled']===1 && (int)$r['route_enabled']===1));
    $ready = array_values(array_filter($enabledRoutes, static fn(array $r): bool => (int)($r['sms_device_row_id']??0)>0 && (int)($r['sms_device_active']??0)===1 && (int)($r['sms_device_health_ok']??0)===1 && preg_match('/^\d{4}$/',(string)($r['route_account_last4']??''))));
    line('Enabled payment routes:', (string)count($enabledRoutes));
    line('Ready device-bound routes:', (string)count($ready));

    $endpointGroups = [];
    foreach ($ready as $r) {
        $key=(int)$r['sms_device_row_id'].'|'.(string)$r['route_account_last4'];
        $endpointGroups[$key][]=(string)$r['code'];
    }
    $duplicates = array_filter($endpointGroups, static fn(array $codes): bool => count($codes)>1);
    line('Duplicate receiving endpoints:', (string)count($duplicates));
    foreach ($duplicates as $key=>$codes) {
        echo "  WARN {$key}: ".implode(', ', $codes)." share one device/account; they do not add same-amount capacity.\n";
    }

    $maps = GsmGatewayService::mappings($db);
    line('Mapped GSM gateway ports:', (string)count($maps));
    foreach ($maps as $m) {
        $seen = trim((string)($m['last_seen_at']??''));
        echo "  {$m['port_key']} -> {$m['name']} / {$m['bank_code']} / ****{$m['account_last4']} / last_seen=".($seen!==''?$seen:'NEVER')." UTC\n";
    }

    $sql="SELECT route_sms_device_row_id,route_account_last4,requested_amount,COUNT(*) c,GROUP_CONCAT(reference ORDER BY id DESC SEPARATOR ',') refs
          FROM transactions
          WHERE status='PENDING' AND route_sms_device_row_id IS NOT NULL
          GROUP BY route_sms_device_row_id,route_account_last4,requested_amount
          HAVING COUNT(*)>1";
    $collisions=$db->query($sql)->fetchAll();
    line('Unsafe live route collisions:', (string)count($collisions));
    foreach ($collisions as $c) {
        echo "  WARN device={$c['route_sms_device_row_id']} account=****{$c['route_account_last4']} amount={$c['requested_amount']} refs={$c['refs']}\n";
    }

    $unbound=[];
    foreach ($enabledRoutes as $r) {
        if ((int)($r['sms_device_row_id']??0)<=0 || !preg_match('/^\d{4}$/',(string)($r['route_account_last4']??'')) || (int)($r['sms_device_active']??0)!==1 || (int)($r['sms_device_health_ok']??0)!==1) {
            $unbound[]=(string)$r['code'];
        }
    }
    line('Enabled but not-ready routes:', count($unbound) ? implode(', ', $unbound) : 'NONE');

    $ok = count($ready)>0 && !$duplicates && !$collisions && !$unbound;
    echo str_repeat('-',64)."\n";
    echo $ok ? "READY: route mappings are internally consistent.\n" : "NOT READY: fix WARN/not-ready items before enabling live routing.\n";
    exit($ok ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, "HEALTH CHECK ERROR: ".$e->getMessage().PHP_EOL);
    exit(1);
}
