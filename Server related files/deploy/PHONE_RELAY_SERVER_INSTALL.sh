#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo 'YEEDIPAY 5-Phone / 10-SIM server preflight'
[[ -f .env ]] || { echo 'ERROR: live .env is missing. Preserve/configure it before install.'; exit 1; }
command -v php >/dev/null || { echo 'ERROR: php not found'; exit 1; }
php -r 'if(version_compare(PHP_VERSION,"8.1.0","<")){fwrite(STDERR,"PHP 8.1+ required\n");exit(1);} echo "PHP ".PHP_VERSION." OK\n";'
php -r 'foreach(["openssl","PDO"] as $e){if(!extension_loaded($e)){fwrite(STDERR,"Missing PHP extension: $e\n");exit(1);}} echo "Core extensions OK\n";'
if ! php -m | grep -qi '^pdo_mysql$'; then echo 'ERROR: pdo_mysql is required on the live server.'; exit 1; fi

mkdir -p storage/backup
cp -p .env "storage/backup/.env.pre-phone-relay.$(date +%Y%m%d-%H%M%S)"

echo '[1/3] Applying additive schema guards'
php tools/apply_phone_relay_schema.php

echo '[2/3] Running source/regression verification'
bash tools/verify_phone_relay_build.sh

echo '[3/3] Current route health (NOT READY is normal before phones/QRs are configured)'
php tools/phone_relay_health_check.php || true

cat <<'MSG'
PRE-FLIGHT COMPLETE.
Next:
1) Keep MULTI_QR_ROUTING_ENABLED=false.
2) Admin -> Bank SMS -> create PHONE-01..PHONE-05 Dual-SIM pairs.
3) Install/configure Android Relay on each phone and send heartbeat.
4) Map QR-01..QR-10 to exact SIM logical devices/accounts.
5) Run: php tools/phone_relay_health_check.php
6) Run controlled same-amount live tests.
7) Only after READY/tests, set MULTI_QR_ROUTING_ENABLED=true.
MSG
