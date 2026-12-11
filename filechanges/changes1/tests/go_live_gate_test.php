<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/GoLiveGate.php';

function assertTrue(bool $v, string $m): void { if (!$v) { fwrite(STDERR, "FAIL: {$m}\n"); exit(1); } }
function fixtures(int $count = 10): array {
    $devices=[]; $routes=[]; $now=time();
    for($i=1;$i<=$count;$i++){
        $devices[]=[
            'id'=>$i,'device_id'=>sprintf('DEVICE-%02d',$i),'name'=>sprintf('PHONE-%02d-SIM-%d',(int)ceil($i/2), (($i-1)%2)+1),
            'active'=>1,'source_type'=>'ANDROID','last_heartbeat_at'=>gmdate('Y-m-d H:i:s',$now-60),
        ];
        $routes[]=[
            'id'=>$i,'code'=>sprintf('QR-%02d',$i),'enabled'=>1,'route_enabled'=>1,'sms_device_row_id'=>$i,
            'route_account_last4'=>sprintf('%04d',1000+$i),'sms_device_active'=>1,'sms_device_health_ok'=>1,
            'sms_device_source_type'=>'ANDROID','sms_device_name'=>sprintf('DEVICE-%02d',$i),
        ];
    }
    return [$devices,$routes,$now];
}

[$devices,$routes,$now]=fixtures();
$r=GoLiveGate::evaluate($devices,$routes,$now,1500,10);
assertTrue($r['ready']===true,'10 unique healthy routes should be ready');
assertTrue($r['ready_android_count']===10,'ready Android count');
assertTrue($r['healthy_route_count']===10,'healthy route count');

[$devices,$routes,$now]=fixtures(9);
$r=GoLiveGate::evaluate($devices,$routes,$now,1500,10);
assertTrue($r['ready']===false,'9 routes must not pass strict gate');

[$devices,$routes,$now]=fixtures();
$routes[9]['sms_device_row_id']=$routes[0]['sms_device_row_id'];
$routes[9]['route_account_last4']=$routes[0]['route_account_last4'];
$r=GoLiveGate::evaluate($devices,$routes,$now,1500,10);
assertTrue($r['ready']===false,'duplicate physical endpoint must fail');
assertTrue(count($r['duplicate_endpoints'])===1,'duplicate endpoint must be reported');

[$devices,$routes,$now]=fixtures();
$devices[0]['source_type']='GSM';
$r=GoLiveGate::evaluate($devices,$routes,$now,1500,10);
assertTrue($r['ready']===false,'non-Android device must not satisfy Android capacity');

[$devices,$routes,$now]=fixtures();
$routes[9]['sms_device_row_id']=$routes[0]['sms_device_row_id'];
$routes[9]['route_account_last4']='9999';
$r=GoLiveGate::evaluate($devices,$routes,$now,1500,10);
assertTrue($r['ready']===false,'10 QR routes must use 10 distinct Android SIM device rows');

echo "PASS go_live_gate_test\n";
