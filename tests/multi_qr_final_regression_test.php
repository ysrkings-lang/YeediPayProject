<?php
declare(strict_types=1);

function ok(bool $v, string $m): void { if (!$v) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } echo "PASS: $m\n"; }

require_once __DIR__.'/../app/PaymentRouteService.php';

ok(class_exists('PaymentRouteBusyException'), 'busy allocation has a typed exception');
ok(is_subclass_of(PaymentRouteBusyException::class, RuntimeException::class), 'busy exception is runtime-safe');

$admin = file_get_contents(__DIR__.'/../admin/views/bank_sms.php');
ok($admin !== false, 'admin bank SMS view readable');
$start = strpos($admin, 'Payment QR → GSM/SMS Route Mapping');
$chunk = $start === false ? '' : substr($admin, $start, 5000);
ok($start !== false, 'route mapping UI exists');
ok(!str_contains($chunk, 'name="sms_device_row_id" required'), 'disabled route can be saved without device selection');
ok(!str_contains($chunk, 'name="route_account_last4" pattern="\\d{4}" maxlength="4" required'), 'disabled route can be saved without last4');

$svc = file_get_contents(__DIR__.'/../app/BankSmsService.php');
ok($svc !== false, 'BankSmsService readable');
$pending = strpos($svc, 'public static function pendingPayments');
$pendingChunk = $pending === false ? '' : substr($svc, $pending, 1000);
ok($pending !== false, 'pendingPayments exists');
ok(!str_contains($pendingChunk, 'customer_paid_ack_at IS NOT NULL'), 'auto-flow review queue does not require I HAVE PAID ack');

$customer = file_get_contents(__DIR__.'/../customer/views/_payment_start.php');
ok($customer !== false, 'payment view readable');
ok(str_contains($customer, 'Preparing the next available payment QR'), 'busy route UI explains automatic allocation');
ok(str_contains($customer, 'requestSubmit()'), 'busy route UI automatically retries allocation');
ok(str_contains($customer, "!PaymentRouteService::enabled()"), 'priority-1 routing prevents Razorpay inline bypass');


$result = file_get_contents(__DIR__.'/../customer/views/result.php');
ok($result !== false, 'payment result view readable');
ok(!str_contains($result, 'I HAVE PAID'), 'result page has no I HAVE PAID button');
ok(!str_contains($result, '/acknowledge'), 'result page does not call acknowledge endpoint');
ok(str_contains($result, 'setInterval(poll,1000)'), 'result page fast-polls automatically');

echo "All multi-QR final regression checks passed.\n";
