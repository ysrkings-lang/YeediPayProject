<?php
declare(strict_types=1);
require_once __DIR__.'/../app/BankService.php';
function okq(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}

$raw='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&tr=BANKREF123&mc=1520&mode=02&orgid=999&am=100.00&cu=INR';
$bank=['qr_payload'=>$raw,'vpa'=>'merchant@bank','payee_name'=>'MERCHANT STORE','bank_name'=>'Demo','mcc'=>'1520'];
$got=BankService::customerAmountIntent($bank,250.75,'YPLOCAL999');
$want='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&tr=BANKREF123&mc=1520&mode=02&orgid=999&am=250.75&cu=INR';
okq($got===$want,'raw payload is preserved byte-for-byte except amount');
okq(str_contains($got,'tr=BANKREF123'),'bank-issued tr is preserved');
okq(!str_contains($got,'YPLOCAL999'),'local reference is not injected into raw bank payload');
okq(str_contains($got,'mode=02&orgid=999'),'unknown/acquirer parameters survive');

$noAmount='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&tr=BANKREF123&mc=1520&x-custom=A%2FB&cu=INR';
$got2=BankService::customerAmountIntent(array_merge($bank,['qr_payload'=>$noAmount]),500.0,'LOCALREF');
$want2='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&tr=BANKREF123&mc=1520&x-custom=A%2FB&am=500.00&cu=INR';
okq($got2===$want2,'amount is inserted without rebuilding raw query');

$noTr='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&mc=1520&mode=02&orgid=999&cu=INR';
$gotNoTr=BankService::customerAmountIntent(array_merge($bank,['qr_payload'=>$noTr]),321.0,'LOCALREF');
$wantNoTr='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&mc=1520&mode=02&orgid=999&am=321.00&cu=INR';
okq($gotNoTr===$wantNoTr,'raw payload without tr still preserves all original fields and does not inject local reference');

$signed='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&tr=BANKREF123&am=100.00&cu=INR&signature=ABC123';
$got3=BankService::customerAmountIntent(array_merge($bank,['qr_payload'=>$signed]),999.0,'LOCALREF');
okq($got3===$signed,'signed QR payload is immutable');

echo "qr_clone_payload_test: PASS\n";
