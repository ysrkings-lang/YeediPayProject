<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Env.php';
require_once __DIR__.'/../app/BankSmsService.php';
function eq(mixed $a,mixed $e,string $m):void{if($a!==$e){fwrite(STDERR,"FAIL: $m expected=".var_export($e,true)." actual=".var_export($a,true)."\n");exit(1);}echo "PASS: $m\n";}
$cases=[
 ['A/c XX0270 credited with INR 1,000.00. UPI Ref No 123456789012. ICICI Bank','1000.00','123456789012','0270'],
 ['A/c XX270 credited with INR 125.00. UPI Ref No 123456789013. ICICI Bank','125.00','123456789013','270'],
 ['INR 500.00 credited to A/c XX1234 via UPI. UPI Ref 998877665544','500.00','998877665544','1234'],
 ['A/c XX3456 credited with INR 700.00 via UPI. UTR 627032899715.','700.00','627032899715','3456'],
 ['INR 250 credited to A/c XX5678. RRN: 887766554433','250.00','887766554433','5678'],
 ['INR 300 credited to A/c XX9876. REF.NO. 112233445566','300.00','112233445566','9876'],
];
foreach($cases as $i=>$c){$p=BankSmsService::parseCreditSms($c[0]);eq($p['amount'],$c[1],"case $i amount");eq($p['utr'],$c[2],"case $i UTR");eq($p['account_last4'],$c[3],"case $i account mask");}
echo "Direct bank SMS parser cases passed.\n";
