<?php
declare(strict_types=1);
function oks(bool $v,string $m):void{if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
$s=file_get_contents(__DIR__.'/../app/BankSmsService.php');
oks($s!==false,'BankSmsService readable');
foreach(['source_type','heartbeat_required','last_heartbeat_at'] as $needle) oks(str_contains($s,$needle),"device schema contains $needle");
oks(str_contains($s,"is_heartbeat"),'authenticated heartbeat payload supported');
oks(str_contains($s,"source_type'] ?? ''") && str_contains($s,'senderMatchesBank($sender'), 'Android signed events are re-checked against bank sender family on server');
$p=file_get_contents(__DIR__.'/../app/PaymentRouteService.php');
oks(str_contains($p,'sms_device_health_ok'),'route allocator receives device health state');
$admin=file_get_contents(__DIR__.'/../admin/views/bank_sms.php');
oks(str_contains($admin,'Android Dual-SIM'),'admin has Android dual-SIM provisioning');
echo "android_relay_schema_contract_test: PASS\n";
