<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../app/bootstrap.php';
function row(string $k,string $v):void{echo str_pad($k,38).$v.PHP_EOL;}
try {
 $db=Database::pdo(); BankSmsService::ensureSchema($db); PaymentRouteService::ensureSchema($db);
 $devices=BankSmsService::devices($db); $routes=PaymentRouteService::routes($db); $now=time(); $ttl=PaymentRouteService::heartbeatTimeoutSeconds();
 $android=array_values(array_filter($devices,fn($d)=>strtoupper((string)($d['source_type']??''))==='ANDROID'));
 $readyAndroid=[];
 echo "YEEDIPAY 5-Phone / 10-SIM Relay Health\n".str_repeat('=',68)."\n";
 row('Multi-QR routing enabled:',PaymentRouteService::enabled()?'YES':'NO'); row('Android heartbeat timeout:',(string)$ttl.' sec');
 row('Registered Android SIM routes:',(string)count($android));
 foreach($android as $d){
   $hb=trim((string)($d['last_heartbeat_at']??''));$ts=$hb!==''?(strtotime($hb.' UTC')?:0):0;
   $ok=(int)$d['active']===1 && $ts>0 && ($now-$ts)<=$ttl;
   if($ok)$readyAndroid[]=$d;
   echo sprintf("  %-24s %-8s %-10s ****%s HB=%s\n",(string)$d['name'],$ok?'READY':'OFFLINE',(string)$d['bank_code'],(string)$d['account_last4'],$hb!==''?$hb.' UTC':'NEVER');
 }
 row('Android SIM routes READY:',(string)count($readyAndroid));
 $enabled=array_values(array_filter($routes,fn($r)=>(int)$r['enabled']===1&&(int)$r['route_enabled']===1));
 $readyRoutes=array_values(array_filter($enabled,fn($r)=>(int)($r['sms_device_active']??0)===1&&(int)($r['sms_device_health_ok']??0)===1&&preg_match('/^\d{4}$/',(string)($r['route_account_last4']??''))));
 row('Enabled QR routes:',(string)count($enabled));row('Healthy QR routes:',(string)count($readyRoutes));
 foreach($enabled as $r){echo sprintf("  QR %-16s -> %-24s health=%s\n",(string)$r['code'],(string)($r['sms_device_name']??'UNBOUND'),(int)($r['sms_device_health_ok']??0)===1?'READY':'OFFLINE');}
 $dup=[];foreach($readyRoutes as $r){$k=(int)$r['sms_device_row_id'].'|'.(string)$r['route_account_last4'];$dup[$k][]=(string)$r['code'];}
 $badDup=array_filter($dup,fn($v)=>count($v)>1);row('Duplicate physical endpoints:',(string)count($badDup));
 $ok=count($readyAndroid)>=2 && count($readyRoutes)>=2 && !$badDup;
 echo str_repeat('-',68)."\n";
 echo $ok?"READY: healthy isolated Android routes are available.\n":"NOT READY: provision/heartbeat/map routes before live traffic.\n";
 if(count($android)<10)echo "INFO: Full planned capacity is 10 SIM routes (5 dual-SIM phones); currently registered ".count($android).".\n";
 exit($ok?0:2);
} catch(Throwable $e){fwrite(STDERR,"HEALTH CHECK ERROR: ".$e->getMessage().PHP_EOL);exit(1);}
