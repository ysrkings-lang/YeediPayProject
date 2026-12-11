<?php
declare(strict_types=1);
require_once __DIR__.'/../app/GsmGatewayService.php';
function ok(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
$msgs=GsmGatewayService::decodeForwardForm([
  'device_port'=>'2.01',
  'sender'=>'VM-ICICIB',
  'receiver'=>'919999999999',
  'content'=>'INR 1000.00 credited to A/c XX0270 UPI Ref 123456789012',
  'timestamp'=>'1793030000',
]);
ok(count($msgs)===1,'generic HTTP form yields one SMS');
ok($msgs[0]['port']==='2.01','generic form preserves device port');
ok($msgs[0]['sender']==='VM-ICICIB','generic form preserves sender');
ok(str_contains($msgs[0]['body'],'credited'),'generic form preserves SMS content');
$msgs2=GsmGatewayService::decodeForwardForm([
  'port'=>'3A','from'=>'AX-RBLBNK','to'=>'919888888888','message'=>base64_encode('INR 500 credited A/c XX1234 Ref 998877665544'),'charset'=>'BASE64'
]);
ok($msgs2[0]['port']==='3A','alias port accepted');
ok(str_contains($msgs2[0]['body'],'INR 500 credited'),'BASE64 form content decoded');
echo "Generic GSM forward payload checks passed.\n";
