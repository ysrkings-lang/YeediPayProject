#!/usr/bin/env bash
set -euo pipefail
ROOT="${1:-$(cd "$(dirname "$0")/.." && pwd)}"
ROOT="$(cd "$ROOT" && pwd)"
cd "$ROOT"
fail(){ echo "FAIL: $*" >&2; exit 1; }
pass(){ echo "PASS: $*"; }

[[ ! -f .env ]] || fail 'release contains live .env'
if find . -type f -name '.env' -print -quit | grep -q .; then fail 'release contains a nested live .env'; fi
pass 'no live .env files'

for forbidden in 'Dual Sim' 'Server related files' 'YEEDIPAY_WITHDRAWAL_REQUEST_PATCH_V1' \
                 '_backup_before_audit_fixes' '_backup_before_ui_redesign' '_backup_before_responsive_fixes' \
                 '_backup_before_withdrawal_patch' '_backup_before_responsive' '_backup_before_withdrawal_workflow' \
                 'customer/app' 'customer/bin' 'customer/cron' 'customer/database' 'customer/deploy' 'customer/docs' 'customer/customer' \
                 'tests/e2e' 'android-dual-sim-relay/.gradle' 'android-dual-sim-relay/app/build'; do
  [[ ! -e "$forbidden" ]] || fail "forbidden release artifact present: $forbidden"
done
pass 'duplicate/back-up/build trees removed'

if find . -type f \( -name '*.apk' -o -name '*.jks' -o -name '*.keystore' \) -print -quit | grep -q .; then
  fail 'release contains stale APK or signing keystore'
fi
pass 'no stale APK/signing material'

for runtime in storage/logs storage/cache storage/backup; do
  if [[ -d "$runtime" ]] && find "$runtime" -type f ! -name '.gitkeep' -print -quit | grep -q .; then
    fail "runtime directory is not clean: $runtime"
  fi
done
pass 'runtime logs/cache/backups clean'

[[ -f .env.example ]] || fail '.env.example missing'
[[ -f .env.production.example ]] || fail '.env.production.example missing'
[[ -f deploy/integration/.env.integration ]] || fail 'safe laptop integration env missing'
[[ -f tools/production_preflight.php ]] || fail 'production preflight missing'
[[ -f tools/go_live_gate.php ]] || fail 'go-live gate missing'
[[ -f android-dual-sim-relay/app/src/main/AndroidManifest.xml ]] || fail 'canonical Android source missing'
grep -q 'android:usesCleartextTraffic="false"' android-dual-sim-relay/app/src/main/AndroidManifest.xml || fail 'canonical Android source is not HTTPS-only'
if grep -R --line-number 'android:usesCleartextTraffic="true"' android-dual-sim-relay >/dev/null 2>&1; then fail 'cleartext-enabled Android config present'; fi
pass 'canonical Android source is HTTPS-only'

php tests/production_release_contract_test.php >/dev/null || fail 'production release contract test failed inside release'
php tests/go_live_gate_test.php >/dev/null || fail 'go-live gate unit test failed inside release'
pass 'production contracts pass inside release'

[[ -f BUILD_MANIFEST_SHA256_PRODUCTION.txt ]] || fail 'production SHA256 manifest missing'
manifest_out="$(mktemp)"; trap 'rm -f "$manifest_out"' EXIT
if ! sha256sum -c BUILD_MANIFEST_SHA256_PRODUCTION.txt >"$manifest_out" 2>&1; then
  tail -40 "$manifest_out" >&2
  fail 'sha256sum -c production manifest failed'
fi
pass 'sha256sum -c production manifest'

echo 'PASS: clean production release verification completed.'
