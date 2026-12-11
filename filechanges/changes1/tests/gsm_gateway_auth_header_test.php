<?php
declare(strict_types=1);
require_once __DIR__.'/../app/GsmGatewayService.php';
function ok(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
[$u,$p]=GsmGatewayService::parseBasicAuthorization('Basic '.base64_encode('gateway_user:secret:with:colon'));
ok($u==='gateway_user','Basic username parsed');
ok($p==='secret:with:colon','Basic password preserves colon');
[$u2,$p2]=GsmGatewayService::parseBasicAuthorization('Bearer x');
ok($u2===''&&$p2==='','non-Basic authorization rejected');
[$u3,$p3]=GsmGatewayService::parseBasicAuthorization('Basic !!!');
ok($u3===''&&$p3==='','invalid Base64 rejected');
echo "GSM gateway auth header checks passed.\n";
