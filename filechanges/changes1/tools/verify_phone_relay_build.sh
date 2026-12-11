#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo '[1/7] PHP syntax'
for f in app/BankSmsService.php app/PaymentRouteService.php admin/public/index.php admin/views/bank_sms.php customer/views/_payment_start.php tools/apply_phone_relay_schema.php tools/phone_relay_health_check.php; do php -l "$f" >/dev/null; done
echo 'PASS: PHP syntax'

echo '[2/7] Android/server source contracts'
php tests/android_route_health_test.php
php tests/android_relay_schema_contract_test.php
php tests/auto_qr_customer_test.php
php tests/android_dual_sim_source_contract_test.php
php tests/production_release_contract_test.php
php tests/go_live_gate_test.php

echo '[3/7] CREDIT parser pure-Java regression'
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
javac -d "$TMP" \
  android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/BankTransaction.java \
  android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/BankRules.java \
  android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/AccountMaskResolver.java \
  android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/BankSmsParser.java \
  tests/AndroidParserHarness.java
java -cp "$TMP" AndroidParserHarness

echo '[4/7] Existing Multi-QR/GSM regression suite'
bash tools/verify_multi_qr_build.sh

echo '[5/7] Security/static checks'
! grep -R --line-number -E 'raw_sms|otp_digits|upi_pin|cvv' android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/{FastRelaySender.java,RelayEvent.java,SmsReceiver.java}
grep -q 'android:usesCleartextTraffic="false"' android-dual-sim-relay/app/src/main/AndroidManifest.xml
grep -q 'FLAG_SECURE' android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/MainActivity.java
grep -q 'PBKDF2WithHmacSHA256' android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/MpinManager.java
grep -q 'setExpedited' android-dual-sim-relay/app/src/main/java/in/yeedipay/dualrelay/WorkScheduler.java

echo '[6/7] Release-source credential check'
if find android-dual-sim-relay -type f \( -name '.env' -o -name '*.jks' -o -name '*.keystore' \) | grep -q .; then echo 'FAIL: Android source contains local secret/keystore file'; exit 1; fi
if grep -R --line-number -E 'API_SECRET[[:space:]]*=[[:space:]]*[A-Za-z0-9]{24,}|RELAY_SECRET[[:space:]]*=[[:space:]]*[A-Za-z0-9]{24,}' android-dual-sim-relay --exclude='*.md'; then echo 'FAIL: possible embedded production credential'; exit 1; fi

echo '[7/7] Android build environment note'
if [[ -n "${ANDROID_HOME:-}${ANDROID_SDK_ROOT:-}" ]] || command -v sdkmanager >/dev/null 2>&1; then
  echo 'Android SDK detected. Run android-dual-sim-relay/gradlew testDebugUnitTest assembleRelease separately for binary verification.'
else
  echo 'INFO: Android SDK not installed in this verification environment; source contracts/parser verified, APK binary not claimed.'
fi

echo 'PASS: YEEDIPAY 5-phone / 10-SIM server + Android source verification completed.'
