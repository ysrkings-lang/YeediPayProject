<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PaymentRouteService.php';
function eqh(mixed $actual, mixed $expected, string $label): void {
    if ($actual !== $expected) { fwrite(STDERR,"FAIL: $label\nExpected: ".var_export($expected,true)."\nActual: ".var_export($actual,true)."\n"); exit(1); }
}
$routes = [
 ['id'=>1,'enabled'=>1,'route_enabled'=>1,'sms_device_active'=>1,'sms_device_health_ok'=>0,'sms_device_row_id'=>11,'route_account_last4'=>'1111','rotation_order'=>1,'last_assigned_at'=>null],
 ['id'=>2,'enabled'=>1,'route_enabled'=>1,'sms_device_active'=>1,'sms_device_health_ok'=>1,'sms_device_row_id'=>12,'route_account_last4'=>'2222','rotation_order'=>2,'last_assigned_at'=>'2026-10-28 01:00:00'],
];
$pick=PaymentRouteService::selectCandidate($routes,[]);
eqh((int)($pick['id']??0),2,'stale Android route is skipped');
$routes[1]['sms_device_health_ok']=0;
eqh(PaymentRouteService::selectCandidate($routes,[]),null,'all unhealthy routes fail closed');
echo "android_route_health_test: PASS\n";
