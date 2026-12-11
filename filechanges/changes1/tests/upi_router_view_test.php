<?php
declare(strict_types=1);
function okv(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
$view=file_get_contents(__DIR__.'/../customer/views/_payment_start.php');
okv($view!==false,'payment view readable');
okv(str_contains($view,'UpiAppRouter::routes($puUri)'),'view builds routes from the exact scan URI');
okv(str_contains($view,'data-upi-router'),'smart UPI router controls are rendered');
okv(str_contains($view,'data-upi-target'),'app-specific target is rendered');
okv(str_contains($view,'data-upi-generic'),'generic Android fallback is rendered');
okv(str_contains($view,'data-upi-raw'),'raw UPI fallback is rendered');
okv(str_contains($view,"asset_url('upi-router.js')"),'browser router module is loaded');
okv(!str_contains($view,"'phonepe://pay?'") && !str_contains($view,"'tez://upi/pay?'") && !str_contains($view,"'paytmmp://pay?'"),'legacy vendor-scheme URI rebuilding is removed');
echo "upi_router_view_test: PASS\n";
