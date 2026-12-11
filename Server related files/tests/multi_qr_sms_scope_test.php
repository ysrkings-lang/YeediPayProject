<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PaymentRouteService.php';

function same(mixed $a, mixed $b, string $label): void {
    if ($a !== $b) {
        fwrite(STDERR, "FAIL {$label}: ".var_export($a,true)." != ".var_export($b,true)."\n");
        exit(1);
    }
}
$routes = [
    ['id'=>1,'enabled'=>1,'route_enabled'=>1,'sms_device_row_id'=>11,'route_account_last4'=>'1234'],
    ['id'=>2,'enabled'=>1,'route_enabled'=>1,'sms_device_row_id'=>12,'route_account_last4'=>'1234'],
    ['id'=>3,'enabled'=>1,'route_enabled'=>1,'sms_device_row_id'=>11,'route_account_last4'=>'9999'],
    ['id'=>4,'enabled'=>1,'route_enabled'=>0,'sms_device_row_id'=>11,'route_account_last4'=>'1234'],
];
same(PaymentRouteService::deviceScopedRouteIds($routes, 11, '1234'), [1], 'only exact device/account route is eligible');
same(PaymentRouteService::deviceScopedRouteIds($routes, 12, '1234'), [2], 'second device cannot match first device route');
same(PaymentRouteService::deviceScopedRouteIds($routes, 11, '0000'), [], 'wrong receiving account yields no route');
echo "multi_qr_sms_scope_test: PASS\n";
