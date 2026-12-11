<?php
declare(strict_types=1);
require_once __DIR__.'/../app/BankSmsService.php';
function ok(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
ok(BankSmsService::senderMatchesBank('VM-ICICIB','ICICI'),'ICICI DLT sender accepted');
ok(BankSmsService::senderMatchesBank('AX-INDUSB','INDUSIND'),'IndusInd sender accepted');
ok(BankSmsService::senderMatchesBank('AD-RBLBNK','RBL'),'RBL sender accepted');
ok(!BankSmsService::senderMatchesBank('9876543210','ICICI'),'ordinary mobile sender rejected');
ok(!BankSmsService::senderMatchesBank('VM-ICICIB','RBL'),'wrong bank sender rejected');
echo "GSM bank sender guard checks passed.\n";
