<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PaymentRouteService.php';

function eq(mixed $actual, mixed $expected, string $label): void {
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: {$label}\nExpected: ".var_export($expected,true)."\nActual: ".var_export($actual,true)."\n");
        exit(1);
    }
}

$routes = [
    ['id'=>1,'enabled'=>1,'route_enabled'=>1,'sms_device_active'=>1,'sms_device_row_id'=>11,'route_account_last4'=>'1111','rotation_order'=>1,'last_assigned_at'=>'2026-10-26 10:10:00'],
    ['id'=>2,'enabled'=>1,'route_enabled'=>1,'sms_device_active'=>1,'sms_device_row_id'=>12,'route_account_last4'=>'2222','rotation_order'=>2,'last_assigned_at'=>'2026-10-26 10:00:00'],
    ['id'=>3,'enabled'=>1,'route_enabled'=>1,'sms_device_active'=>1,'sms_device_row_id'=>13,'route_account_last4'=>'3333','rotation_order'=>3,'last_assigned_at'=>null],
];

$pick = PaymentRouteService::selectCandidate($routes, [1=>true]);
eq((int)$pick['id'], 3, 'same amount busy route is skipped and never-used route wins');

$routes[2]['route_enabled'] = 0;
$pick = PaymentRouteService::selectCandidate($routes, [1=>true]);
eq((int)$pick['id'], 2, 'disabled route is skipped');

$routes[1]['sms_device_active'] = 0;
$pick = PaymentRouteService::selectCandidate($routes, [1=>true]);
eq($pick, null, 'unbound/inactive routes fail safely instead of changing amount');


$partial = [
    ['id'=>10,'enabled'=>1,'route_enabled'=>1,'sms_device_active'=>1,'sms_device_row_id'=>20,'route_account_last4'=>'','sms_device_account_last4'=>'','rotation_order'=>1,'last_assigned_at'=>null],
    ['id'=>11,'enabled'=>1,'route_enabled'=>1,'sms_device_active'=>1,'sms_device_row_id'=>21,'route_account_last4'=>'4444','sms_device_account_last4'=>'4444','rotation_order'=>2,'last_assigned_at'=>'2026-10-26 10:00:00'],
];
$pick = PaymentRouteService::selectCandidate($partial, []);
eq((int)$pick['id'], 11, 'incomplete route mapping is skipped in favor of a ready route');

echo "multi_qr_route_selector_test: PASS\n";
