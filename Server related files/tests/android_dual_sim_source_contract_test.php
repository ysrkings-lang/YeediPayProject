<?php
declare(strict_types=1);
function req(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
$root=__DIR__.'/../android-dual-sim-relay';
$files=[
 'app/src/main/java/in/yeedipay/dualrelay/RouteConfig.java',
 'app/src/main/java/in/yeedipay/dualrelay/SecureStore.java',
 'app/src/main/java/in/yeedipay/dualrelay/MpinManager.java',
 'app/src/main/java/in/yeedipay/dualrelay/SimSlotResolver.java',
 'app/src/main/java/in/yeedipay/dualrelay/FastRelaySender.java',
 'app/src/main/java/in/yeedipay/dualrelay/SmsReceiver.java',
 'app/src/main/java/in/yeedipay/dualrelay/UploadWorker.java',
 'app/src/main/java/in/yeedipay/dualrelay/HeartbeatWorker.java',
 'app/src/main/java/in/yeedipay/dualrelay/WorkScheduler.java',
 'app/src/main/java/in/yeedipay/dualrelay/BootReceiver.java',
 'app/src/main/java/in/yeedipay/dualrelay/MainActivity.java',
 'app/src/main/AndroidManifest.xml',
];
foreach($files as $f) req(is_file("$root/$f"),"exists $f");
$manifest=file_get_contents("$root/app/src/main/AndroidManifest.xml");
req(str_contains($manifest,'RECEIVE_SMS'),'manifest receives SMS');
req(str_contains($manifest,'RECEIVE_BOOT_COMPLETED'),'manifest boot recovery');
req(str_contains($manifest,'WAKE_LOCK'),'manifest wake lock for WorkManager');
req(str_contains($manifest,'usesCleartextTraffic="false"'),'cleartext blocked');
$sms=file_get_contents("$root/app/src/main/java/in/yeedipay/dualrelay/SmsReceiver.java");
req(str_contains($sms,'goAsync()'),'SMS receiver uses goAsync fast path');
req(str_contains($sms,'SimSlotResolver'),'SMS receiver resolves SIM slot');
req(str_contains($sms,'FastRelaySender.send'),'SMS receiver attempts immediate upload');
$queue=file_get_contents("$root/app/src/main/java/in/yeedipay/dualrelay/WorkScheduler.java");
req(str_contains($queue,'setExpedited'),'retry work is expedited when quota permits');
req(str_contains($queue,'15, TimeUnit.MINUTES'),'heartbeat uses Android minimum periodic interval');
$mpin=file_get_contents("$root/app/src/main/java/in/yeedipay/dualrelay/MpinManager.java");
req(str_contains($mpin,'PBKDF2WithHmacSHA256'),'MPIN is salted/derived, not plaintext');
req(str_contains($mpin,'MAX_ATTEMPTS = 5'),'five wrong MPIN attempts lock UI');
$main=file_get_contents("$root/app/src/main/java/in/yeedipay/dualrelay/MainActivity.java");
req(str_contains($main,'FLAG_SECURE'),'configuration UI blocks screenshots');
req(str_contains($main,'ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS'),'battery optimization helper included');
$sender=file_get_contents("$root/app/src/main/java/in/yeedipay/dualrelay/FastRelaySender.java");
req(str_contains($sender,'X-Device-Id'),'device signed headers used');
req(str_contains($sender,'X-Signature'),'HMAC signature used');
req(!str_contains($sender,'raw_sms'),'raw SMS is not an upload field');
echo "android_dual_sim_source_contract_test: PASS\n";
