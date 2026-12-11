# YEEDIPAY Priority-1 Multi-QR + GSM Auto-Success — Go-Live Guide

## What this build does

- Keeps the customer-entered amount exactly the same.
- If the same amount is already active on one receiving route, the server allocates another available QR/receiving route.
- Treats one real route as `GSM/SMS device (port) + receiving account last-4`; two QR profiles pointing to the same endpoint do **not** count as two collision-safe routes.
- Removes the customer `I HAVE PAID` step. The payment page starts status checking automatically as soon as the QR is displayed.
- Accepts verified CREDIT SMS either from the existing signed Android relay or directly from a Skyline/Ejoin GSM gateway.
- Uses trusted bank sender ID + exact amount + mapped receiving route/account + unique UTR/RRN + time window before automatic SUCCESS.
- Never uses OTP as payment proof. Debit/OTP/other SMS are ignored by the direct GSM receiver.
- Ambiguous or unmatched events do not create SUCCESS.

## 1. Back up before deployment

Back up the current application files and MySQL database. Do not overwrite the server `.env` with the package example file.

## 2. Upload application files

Upload/merge this build over the current YEEDIPAY code. Keep the live `.env` file and existing uploaded QR images/storage.

## 3. Database migration

Preferred server-safe command:

```bash
php tools/apply_multi_qr_schema.php
```

It uses the application schema guards and is safer across MySQL/MariaDB versions. The SQL file `database/migrations/20261026_multi_qr_auto_success.sql` is also included for DB-admin review/manual deployment.

## 4. Add environment settings

Add these to the live `.env` while routing is still OFF:

```dotenv
MULTI_QR_ROUTING_ENABLED=false
PAYMENT_ROUTE_HOLD_SECONDS=900
PAYMENT_ROUTE_REUSE_GUARD_SECONDS=300

GSM_GATEWAY_BASIC_USER=change_this_gateway_user
GSM_GATEWAY_BASIC_PASS=use_a_long_random_password
GSM_GATEWAY_ALLOWED_IPS=
```

Use HTTPS for the customer domain. If the gateway's public/NAT IP is fixed, put it in `GSM_GATEWAY_ALLOWED_IPS`; otherwise leave it blank and rely on strong HTTP Basic credentials + HTTPS.

## 5. Register logical SMS devices

Open **Admin → Bank SMS**.

Create one logical SMS device for every independently identifiable GSM receive port/SIM route that will receive bank credit alerts. Register the correct bank/account last-4 for that logical device. A direct GSM-port mapping does not need the one-time Android HMAC secret, but the secret remains available if the Android relay is also used.

## 6. Map Skyline/Ejoin ports

On **Admin → Bank SMS → Skyline / Ejoin GSM Port Mapping**, map the hardware receive identifier to its logical SMS device. Examples are `1.01`, `2.01`, or `1A`, depending on firmware/slot notation.

The direct endpoint is:

```text
https://customer.yeedipay.in/api/gsm/ejoin/receive
```

For Skyline/Ejoin-compatible firmware, configure incoming SMS forwarding as **HTTP POST**. In the gateway's **User Name / Password** fields use the values from `GSM_GATEWAY_BASIC_USER` and `GSM_GATEWAY_BASIC_PASS`, and choose UTF-8 where the firmware exposes a Charset field.

The receiver supports both common firmware styles:

- Ejoin `recv-sms` JSON, where each SMS item carries delivery-report flag, receive port/slot, receive timestamp, sender, receiver, and Base64 UTF-8 content.
- Generic SMS-to-HTTP form POST using aliases for Device Port, Sender, Receiver and Content; UTF-8 and explicit BASE64 content are supported.

Keep the exact gateway port identifier visible in the forwarding payload because that port is what separates same-amount routes safely.

## 7. Bind every payment QR to the correct receive route

On **Admin → Bank SMS → Payment QR → GSM/SMS Route Mapping**:

1. Select the QR/bank profile.
2. Select its exact logical GSM/SMS device.
3. Enter the receiving account last-4.
4. Tick **Enabled** and save.

Do not enable two routes expecting extra capacity if they point to the same SMS device/account. The health check will warn about that.

## 8. Run the health check

From the server project root:

```bash
php tools/multi_qr_health_check.php
```

Do not turn live routing on until it reports no unsafe collisions, duplicate receiving endpoints, or enabled-but-unready routes.

## 9. Turn on Priority-1 routing

When this mode is enabled, the customer page gives Priority-1 Multi-QR routing precedence over the optional inline Razorpay checkout so the payment cannot bypass the route reservation/matching rules.

Change:

```dotenv
MULTI_QR_ROUTING_ENABLED=true
```

Reload PHP-FPM/Apache only if your hosting platform caches environment values.

## 10. Customer flow after go-live

```text
Customer enters ₹1,000
        ↓
Server locks an available receiving route
        ↓
QR shown for exactly ₹1,000
        ↓
Customer scans and pays
        ↓
GSM port receives bank CREDIT SMS
        ↓
Gateway HTTP POST reaches YEEDIPAY immediately
        ↓
Port → logical device → QR route is resolved
        ↓
Bank sender + exact amount + account + unique UTR/RRN + time checked
        ↓
SUCCESS
        ↓
Customer screen sees SUCCESS on its automatic 1-second status check
        ↓
Existing service activation / wallet / receipt / merchant status hooks run
```

If Customer B asks for ₹1,000 while Customer A still owns Route 1 for ₹1,000, Customer B is allocated Route 2. The amount stays ₹1,000.

## 11. When every route for the same amount is busy

The server does **not** silently change ₹1,000 into ₹995/₹999. The customer page shows **Preparing the next available payment QR…** and automatically retries with the same exact amount until a genuinely separate receiving route becomes available. No transaction is created during a busy retry, so there is no duplicate pending payment. This is safer than attaching a later bank SMS to the wrong customer.

## 12. Session and late-SMS protection

Default route hold is 15 minutes (`900` seconds). After timeout the transaction closes as `EXPIRED`. A further reuse guard (default 5 minutes) prevents immediate same-amount reuse on that receiving route. A bank credit that cannot be unambiguously attached remains unmatched/review rather than producing a false SUCCESS.

Increase the hold window only if real customers routinely take longer. Never reduce it aggressively just to increase throughput; add more genuinely distinct receiving routes instead.

## 13. Fast server-response settings

- GSM device pushes SMS; YEEDIPAY does not wait for a slow inbox scan.
- Customer payment and result pages poll status every 1 second while waiting.
- Customer status polling no longer tries to deliver external merchant webhooks in the request path.
- Database indexes are added for route/amount/status matching.
- Duplicate UTR and duplicate relay events remain locked.
- Merchant webhooks should be delivered by the existing background/cron processor, not by the customer's 1-second polling request.

If merchant callbacks are used, schedule the existing webhook processor according to the current hosting setup (for example once per minute).

## 14. First live test

Use two controlled customers and the same small amount:

1. Customer A generates the amount and note the assigned QR/route.
2. Before A completes, Customer B generates the same amount.
3. Confirm B receives a different real receiving endpoint.
4. Pay A and verify the correct GSM port shows a CREDIT SMS and A alone becomes SUCCESS.
5. Pay B and verify B alone becomes SUCCESS.
6. Repeat one test with a duplicate/replayed UTR; the second attempt must not create another SUCCESS.
7. Repeat with a non-credit/OTP SMS; it must not change payment status.
8. Repeat with a normal mobile-number sender containing fake credit text; it must be rejected by the bank-sender guard.

## 15. Rollback

Set:

```dotenv
MULTI_QR_ROUTING_ENABLED=false
```

This returns payment creation to the previous active-bank routing behavior. The added schema columns/tables can remain; they are backward-compatible. Keep the GSM receiver credentials private even while disabled.

## Important operational rule

A bank CREDIT SMS is a fast confirmation signal, not a substitute for final accounting reconciliation. Keep periodic bank statement reconciliation for settlement/accounting and for rare delayed/missing-SMS cases.
