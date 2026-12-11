#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-/tmp/YEEDIPAY_5PHONE_10SIM_PRODUCTION_$(date -u +%Y%m%d-%H%M%S)}"
ZIP_OUT="${2:-}"
OUT="${OUT%/}"
[[ "$OUT" != "$ROOT" ]] || { echo 'ERROR: output directory cannot be the source root' >&2; exit 1; }
rm -rf "$OUT"
mkdir -p "$OUT"

echo '[1/5] Source contracts'
cd "$ROOT"
php tests/production_release_contract_test.php
php tests/go_live_gate_test.php

echo '[2/5] Copying clean runtime/source set'
tar \
  --exclude='./.git' \
  --exclude='./.superpowers' \
  --exclude='./.worktrees' \
  --exclude='./.env' \
  --exclude='./_backup_before_*' \
  --exclude='./Dual Sim' \
  --exclude='./Server related files' \
  --exclude='./YEEDIPAY_WITHDRAWAL_REQUEST_PATCH_V1' \
  --exclude='./WhatsApp Video 2026-10-29 at 15.21.41.mp4' \
  --exclude='./storage/logs/*' \
  --exclude='./storage/cache/*' \
  --exclude='./storage/backup/*' \
  --exclude='./android-dual-sim-relay/.gradle' \
  --exclude='./android-dual-sim-relay/app/build' \
  --exclude='./android-dual-sim-relay/local.properties' \
  --exclude='*.apk' --exclude='*.jks' --exclude='*.keystore' --exclude='*.log' \
  --exclude='./tests/e2e' \
  --exclude='./customer/app' --exclude='./customer/bin' --exclude='./customer/cron' \
  --exclude='./customer/database' --exclude='./customer/deploy' --exclude='./customer/docs' --exclude='./customer/customer' \
  --exclude='./customer/.env.example' --exclude='./customer/BUILD_MANIFEST_SHA256.txt' --exclude='./customer/README.md' \
  --exclude='./BUILD_MANIFEST_SHA256.txt' --exclude='./BUILD_MANIFEST_SHA256_FINAL.txt' \
  --exclude='./PATCH_FILE_LIST.txt' --exclude='./RELEASE_BUILD.txt' \
  -cf - . | tar -xf - -C "$OUT"

mkdir -p "$OUT/storage/logs" "$OUT/storage/cache" "$OUT/storage/backup"
: > "$OUT/storage/logs/.gitkeep"
: > "$OUT/storage/cache/.gitkeep"
: > "$OUT/storage/backup/.gitkeep"

cat > "$OUT/RELEASE_BUILD.txt" <<META
Release: YEEDIPAY 5-Phone / 10-SIM Production Hardened
Built UTC: $(date -u +%Y-%m-%dT%H:%M:%SZ)
Source commit: $(git -C "$ROOT" rev-parse HEAD 2>/dev/null || echo source-zip)
Routing default: MULTI_QR_ROUTING_ENABLED=false
Android binary: NOT INCLUDED — build/sign fresh from android-dual-sim-relay/
META
cat > "$OUT/ANDROID_BUILD_STATUS.txt" <<'STATUS'
Canonical Android Dual-SIM Relay source: android-dual-sim-relay/
Production policy: HTTPS only (usesCleartextTraffic=false).
No APK is shipped in this release. Build and sign a fresh release APK from this canonical source with Android SDK 35; never reuse an older/debug APK.
STATUS

echo '[3/5] Creating SHA-256 manifest'
cd "$OUT"
find . -type f ! -name 'BUILD_MANIFEST_SHA256_PRODUCTION.txt' -print0 \
  | LC_ALL=C sort -z \
  | xargs -0 sha256sum > BUILD_MANIFEST_SHA256_PRODUCTION.txt

echo '[4/5] Verifying clean release'
bash tools/verify_clean_release.sh "$OUT"

echo '[5/5] Optional ZIP'
if [[ -n "$ZIP_OUT" ]]; then
  command -v zip >/dev/null || { echo 'ERROR: zip command not installed' >&2; exit 1; }
  mkdir -p "$(dirname "$ZIP_OUT")"
  rm -f "$ZIP_OUT"
  parent="$(dirname "$OUT")"; base="$(basename "$OUT")"
  (cd "$parent" && zip -qr "$ZIP_OUT" "$base")
  echo "ZIP: $ZIP_OUT"
fi
echo "RELEASE_DIR: $OUT"
