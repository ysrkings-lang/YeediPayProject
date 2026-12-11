# Release notes — 2026-10-28 — 5 phones / 10 SIM routes

## Added
- Android Dual-SIM provisioning in Admin: one action creates two independent HMAC device identities.
- Android route liveness fields and allocator health filter.
- Exact-amount same-time route rotation across healthy independent receiving routes.
- Customer amount-entry debounce (650 ms) -> automatic QR request; no Generate QR button.
- No I Have Paid dependency for success.
- New Android Dual-SIM Relay source with MPIN lock, Android Keystore AES-GCM config, SIM-slot fail-closed mapping, immediate HMAC upload, expedited WorkManager retry, 15-minute heartbeat, reboot/update recovery and battery-unrestricted helper.
- Server defense-in-depth sender-family validation for Android CREDIT events.
- Android/server source contract tests and pure-Java bank parser regression harness.
- Phone route health CLI, additive schema CLI and server preflight installer.
- 5-phone/10-route deployment guide and mapping template.

## Preserved
- Existing UTR uniqueness/idempotency.
- Exact amount + account last-4 + route + time matching.
- Existing GSM gateway path remains available as optional/hybrid input.
- Existing reconciliation remains the fallback for delayed/missing bank SMS.

## Not claimed in this build environment
- A fresh APK binary was not built here because Android SDK is not installed in the execution environment. The package contains build-ready Android source + Gradle wrapper. Build in Android Studio/SDK 35 and install that fresh APK; do not reuse the old YEEDIPAY relay APK for this Dual-SIM version.
- MySQL-backed integration tests cannot run here because this environment lacks PDO MySQL. On the live server, `pdo_mysql` is required and `deploy/PHONE_RELAY_SERVER_INSTALL.sh` checks for it before applying schema.

## Important Android behavior
Android cannot guarantee that an app is literally never killed. Do not Force Stop the relay app. Configure Unrestricted battery / Don't optimize and OEM Auto Start/background permission. The design is restart-safe through SMS_RECEIVED, WorkManager and BOOT_COMPLETED.
