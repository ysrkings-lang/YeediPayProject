<?php
declare(strict_types=1);
function oku(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
require_once __DIR__.'/../app/BankService.php';
$router=__DIR__.'/../app/UpiAppRouter.php';
oku(is_file($router),'UpiAppRouter service exists');
require_once $router;
$raw='upi://pay?pa=merchant%40bank&pn=MERCHANT%20STORE&tr=BANKREF123&mc=1520&mode=02&orgid=999&am=250.75&cu=INR';
$routes=UpiAppRouter::routes($raw);
oku(($routes['upi_uri']??'')===$raw,'router keeps exact canonical UPI URI');
$rawQuery=substr($raw,strpos($raw,'?')+1);
oku(($routes['generic_android']??'')==='intent://pay?'.$rawQuery.'#Intent;scheme=upi;end','generic Android intent preserves exact raw query');
$byKey=[]; foreach(($routes['apps']??[]) as $app){$byKey[$app['key']]=$app;}
$expected=[
 'phonepe'=>'com.phonepe.app',
 'gpay'=>'com.google.android.apps.nbu.paisa.user',
 'paytm'=>'net.one97.paytm',
 'bhim'=>'in.org.npci.upiapp',
];
foreach($expected as $key=>$pkg){
 oku(isset($byKey[$key]),$key.' route exists');
 oku(($byKey[$key]['package']??'')===$pkg,$key.' package is correct');
 oku(($byKey[$key]['android_intent']??'')==='intent://pay?'.$rawQuery.'#Intent;scheme=upi;package='.$pkg.';end',$key.' intent preserves exact raw query');
}
$boot=file_get_contents(__DIR__.'/../app/bootstrap.php');
oku($boot!==false && str_contains($boot,"require_once __DIR__ . '/UpiAppRouter.php';"),'bootstrap loads UpiAppRouter');
echo "upi_app_router_test: PASS\n";
