#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

INIT_ENV=0
if [[ "${1:-}" == "--init-env" ]]; then INIT_ENV=1; fi

echo 'YEEDIPAY production install / upgrade'
echo '======================================'
command -v php >/dev/null || { echo 'ERROR: php not found'; exit 1; }

if [[ ! -f .env ]]; then
  if [[ "$INIT_ENV" -eq 1 ]]; then
    cp .env.production.example .env
    chmod 600 .env
    echo 'CREATED: .env from .env.production.example'
    echo 'STOP: edit every CHANGE_ME_* value, then rerun this script without --init-env.'
    exit 2
  fi
  echo 'ERROR: live .env is missing.'
  echo 'Run: bash deploy/PHONE_RELAY_SERVER_INSTALL.sh --init-env'
  echo 'Then fill real DB/APP values and rerun.'
  exit 1
fi

chmod 600 .env
mkdir -p storage/backup storage/logs storage/cache
chmod 700 storage/backup || true
chmod 750 storage storage/logs storage/cache || true

# Fresh/upgrade rollout must not start traffic before provisioning is verified.
php tools/production_preflight.php --skip-db --require-routing-off

stamp="$(date -u +%Y%m%d-%H%M%S)"
cp -p .env "storage/backup/.env.pre-install.${stamp}"
chmod 600 "storage/backup/.env.pre-install.${stamp}" || true

echo '[1/6] Database connectivity preflight'
php tools/production_preflight.php --require-routing-off

echo '[2/6] Installing/verifying base application schema (idempotent)'
php bin/install.php

echo '[3/6] Applying idempotent relay + Multi-QR schema guards'
php tools/apply_phone_relay_schema.php

echo '[4/6] Running server + Android source regression verification'
bash tools/verify_phone_relay_build.sh

echo '[5/6] Re-running production preflight after schema'
php tools/production_preflight.php --require-routing-off

echo '[6/6] Reporting current relay/QR health'
php tools/phone_relay_health_check.php || health_rc=$?
health_rc="${health_rc:-0}"
if [[ "$health_rc" -ne 0 && "$health_rc" -ne 2 ]]; then
  echo "ERROR: relay health check failed with code $health_rc"
  exit "$health_rc"
fi

cat <<'MSG'
SERVER INSTALL/UPGRADE PASSED.
MULTI-QR is intentionally still OFF.

Next live steps:
1) Admin -> Bank SMS: provision PHONE-01..PHONE-05, two unique SIM credentials per phone.
2) Install a freshly signed APK built from android-dual-sim-relay/ (do not use an old debug APK).
3) Heartbeat all 10 logical SIM routes and map QR-01..QR-10 to the exact receiving account last-4.
4) Run controlled small live payment tests on all 10 routes, including same-amount collision/reverse-order tests.
5) Run: php tools/go_live_gate.php
6) Only after it says READY, run: php tools/go_live_gate.php --enable
7) Reload PHP-FPM/Apache if your host caches environment values.
MSG
