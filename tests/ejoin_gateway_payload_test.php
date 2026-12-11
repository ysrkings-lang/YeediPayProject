<?php
declare(strict_types=1);
require_once __DIR__.'/../app/GsmGatewayService.php';

function expectEq(mixed $a, mixed $b, string $label): void {
    if ($a !== $b) {
        fwrite(STDERR, "FAIL {$label}\nExpected: ".var_export($b,true)."\nActual: ".var_export($a,true)."\n");
        exit(1);
    }
}
$sms = 'ICICI Bank: A/c XX4270 credited with INR 1000.00 UPI 612345678901 26-Oct-26 21:40:10';
$payload = [
    'type' => 'recv-sms',
    'sms_num' => 2,
    'sms' => [
        [0, '1.01', 1793031010, 'ICICIB', 'SIM1', base64_encode($sms)],
        [1, '1.01', 1793031011, 'SMSC', 'SIM1', base64_encode('delivery report')],
    ],
];
$rows = GsmGatewayService::decodeEjoinMessages($payload);
expectEq(count($rows), 1, 'delivery reports are ignored');
expectEq($rows[0]['port'], '1.01', 'port/slot is preserved');
expectEq($rows[0]['sender'], 'ICICIB', 'sender is preserved');
expectEq($rows[0]['body'], $sms, 'base64 UTF-8 SMS is decoded');
expectEq($rows[0]['received_epoch'], 1793031010, 'gateway timestamp is preserved');
echo "ejoin_gateway_payload_test: PASS\n";
