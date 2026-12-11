#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

echo '[1/3] PHP syntax'
find app admin customer tools tests -name '*.php' -print0 | xargs -0 -n1 php -l >/tmp/yeedipay_multi_qr_lint.log
tail -5 /tmp/yeedipay_multi_qr_lint.log

echo '[2/3] Multi-QR/GSM tests'
for t in \
  tests/multi_qr_route_selector_test.php \
  tests/multi_qr_sms_scope_test.php \
  tests/ejoin_gateway_payload_test.php \
  tests/gsm_gateway_forward_payload_test.php \
  tests/gsm_gateway_auth_header_test.php \
  tests/gsm_gateway_sender_guard_test.php \
  tests/bank_sms_direct_parser_test.php \
  tests/multi_qr_final_regression_test.php
 do php "$t"; done

echo '[3/3] Existing smoke/regression tests'
php tests/final_v2_integration_test.php
php tests/portal_merge_smoke.php
php tests/razorpay_test.php
php tests/bank_sms_qr_match_test.php

echo 'PASS: YEEDIPAY Multi-QR/GSM build verification completed.'
