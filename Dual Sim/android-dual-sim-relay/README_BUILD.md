# YEEDIPAY Dual-SIM Bank Relay — Android Source v2.0

## Purpose
One Android phone safely represents two independent YEEDIPAY receiving routes:
- SIM-1 -> one Admin-issued Device ID + Secret + bank + account last-4
- SIM-2 -> a different Admin-issued Device ID + Secret + bank + account last-4

Five dual-SIM phones therefore provide up to ten independently identifiable QR/SMS routes.

## Security model
- Configuration screen is protected by a local 6-digit MPIN.
- The MPIN itself is never stored; PBKDF2-HMAC-SHA256 with a random salt is stored encrypted.
- Five wrong attempts trigger a 5-minute local UI lock.
- Screenshots/screen recording of the configuration Activity are blocked with FLAG_SECURE.
- Device secrets/config are AES-GCM encrypted with a key held by Android Keystore.
- Server requests use HTTPS + Device ID + timestamp + nonce + HMAC-SHA256 body signature.
- Raw SMS body is never posted.
- OTP/PIN/debit/refund/non-final messages are rejected by the local parser and never become payment-success events.
- Unknown SIM slot fails closed; the app never guesses SIM-1 vs SIM-2.

## Fast path
Bank CREDIT SMS -> Android SMS broadcast -> local parser -> exact SIM route -> immediate HTTPS POST.
The immediate POST uses short timeouts. A transient network/server failure is persisted as safe metadata in an expedited WorkManager job with exponential retry.

## Background reliability
The app does not depend on the UI or screen being open. It uses:
- Android SMS_RECEIVED system broadcast
- goAsync() fast processing
- WorkManager persistent retry
- periodic 15-minute heartbeat (Android's minimum periodic WorkManager interval)
- immediate heartbeat after Save, app resume, boot and app update
- BOOT_COMPLETED / MY_PACKAGE_REPLACED receiver
- battery-optimization exemption helper

Android cannot promise an app is literally never killed. This design is intentionally restart-safe: SMS system delivery can wake the app and queued WorkManager jobs survive process death/reboot.

## Build
Required:
- Android Studio / Android SDK 35
- JDK 17+
- Internet access for first dependency/Gradle download (unless caches already exist)

From this folder:

```bash
./gradlew clean testDebugUnitTest assembleRelease
```

The unsigned/release output is under:
`app/build/outputs/apk/release/`

Do not embed production Device IDs or secrets at build time. Enter them on the phone after installation using the MPIN-protected screen.

## Phone setup
1. Install a freshly built APK.
2. Open app; create 6-digit MPIN.
3. Enter common HTTPS endpoint and PHONE-01..PHONE-05 label.
4. Paste SIM-1 Device ID/Secret, bank, account last-4.
5. Paste SIM-2 Device ID/Secret, bank, account last-4.
6. Enable both routes and Save.
7. Allow SMS and SIM-slot permission.
8. Tap Battery Unrestricted / Don't Optimize and approve.
9. Enable vendor Auto Start/background permission if the phone exposes it.
10. Tap Send Heartbeat Now.
11. Server Admin must show both routes READY before either QR is enabled.

## Server endpoint
Default intended endpoint:
`https://test.yeedipay.in/api/bank-relay/webhook_bank_sms.php`

For local LAN testing only, `http://192.168.x.x:8080/api/bank-relay/webhook_bank_sms.php` works when the APK allows cleartext to that host.

Use only your own HTTPS YEEDIPAY endpoint in production.
