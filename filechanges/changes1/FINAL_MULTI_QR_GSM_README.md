# YEEDIPAY Priority-1 Multi-QR + GSM Auto-Success — Final Build

## Final customer flow

`Amount → automatic free QR/receiving-route reservation → QR → bank CREDIT SMS → GSM HTTP push → bank sender + port/account + exact amount + unique UTR/RRN + time match → SUCCESS → service/receipt release`

There is no customer **I HAVE PAID** button in the active payment/result views.

## Same amount at the same time

- Customer A ₹1,000 can own Route 1.
- Customer B ₹1,000 is automatically assigned another genuinely separate receiving route.
- The amount is never changed to ₹995/₹999.
- A real route means a distinct mapped GSM/SMS device/port + receiving account last-4.
- If all safe routes are busy, the page automatically waits/retries the same amount instead of creating a conflicting transaction.

## Incoming SMS paths

1. Existing signed Android relay remains supported.
2. Direct Skyline/Ejoin HTTP forwarding is supported.
   - Ejoin `recv-sms` JSON.
   - Generic SMS-to-HTTP form POST with Device Port/Sender/Receiver/Content aliases.
   - UTF-8 and explicit BASE64 content.

OTP/debit/non-credit SMS are ignored by the direct payment receiver. Direct GSM credit SMS must also have a sender ID matching the mapped bank family (ICICI/INDUSIND/RBL).

## Fast response

- GSM gateway pushes SMS immediately; no slow inbox scan in the customer request path.
- Payment and result pages check status every 1 second while pending.
- Merchant webhook delivery is kept out of the 1-second customer status request.
- Route/amount/status indexes, event idempotency and UTR uniqueness remain enforced.

## Before enabling live routing

1. Back up files and DB.
2. Keep the existing live `.env`; do not upload/replace it.
3. Run `php tools/apply_multi_qr_schema.php`.
4. Keep `MULTI_QR_ROUTING_ENABLED=false` initially.
5. Admin → Bank SMS: create/verify logical SMS devices.
6. Map GSM hardware ports to those devices.
7. Map every payment QR to the correct SMS device and receiving account last-4.
8. Run `php tools/multi_qr_health_check.php` and fix every warning.
9. Run `bash tools/verify_multi_qr_build.sh`.
10. Set `MULTI_QR_ROUTING_ENABLED=true` only after mappings are ready.
11. Run two controlled same-amount live payments on two different routes before public rollout.

Full deployment details: `docs/GO_LIVE_MULTI_QR_GSM.md`.

## Important limitation

A bank CREDIT SMS is used for fast transaction confirmation in this no-bank-API setup. Keep bank statement reconciliation for accounting/settlement and for rare missing/delayed SMS cases. Do not treat OTP as payment proof.
