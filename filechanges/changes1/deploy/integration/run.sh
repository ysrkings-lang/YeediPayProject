#!/usr/bin/env bash
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
cd "$HERE"
command -v docker >/dev/null || { echo 'ERROR: Docker Desktop/Engine is required for this laptop MySQL integration test.'; exit 1; }
docker compose version >/dev/null 2>&1 || { echo 'ERROR: Docker Compose v2 is required.'; exit 1; }

cleanup() { docker compose down -v --remove-orphans >/dev/null 2>&1 || true; }
trap cleanup EXIT
cleanup

echo '[1/4] Starting disposable MariaDB integration database'
docker compose up -d db

echo '[2/4] Building PHP test image with pdo_mysql + curl'
docker compose build php

echo '[3/4] Applying relay/multi-QR schema and running DB-dependent tests'
docker compose run --rm php bash -lc '
  set -e
  php tools/apply_phone_relay_schema.php
  php tests/bank_sms_relay_matching_test.php
  php tests/final_v2_integration_test.php
  php tests/bank_sms_db_check.php
'

echo '[4/4] PASS: real MySQL/MariaDB integration tests completed in disposable database'
