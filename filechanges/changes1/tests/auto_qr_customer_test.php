<?php
declare(strict_types=1);
function oka(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
$s=file_get_contents(__DIR__.'/../customer/views/_payment_start.php');
oka($s!==false,'payment view readable');
oka(!str_contains($s,'>Generate QR<'),'Generate QR button removed');
oka(str_contains($s,'650'),'amount debounce is 650ms');
oka(str_contains($s,'autoQrTimer'),'auto QR debounce timer exists');
oka(str_contains($s,'requestSubmit()'),'amount input auto submits payment form');
oka(str_contains($s,'readonly'),'amount is locked once a QR is assigned');
echo "auto_qr_customer_test: PASS\n";
