# Razorpay Audit (read-only)

Scope: live project tree. Skipped `.git`, `node_modules`, `vendor`, `filechanges/`, `_backup_*`, `*.sql` dumps, logs.
Secrets are never printed. Env status is shown as SET / EMPTY / MISSING.

## Stage 1 - Razorpay code (live files)

| File | Lines | Purpose |
|---|---|---|
| app/RazorpayService.php | 1-685 | The whole integration: schema, settings, orders, signatures, capture, webhook, reconciliation, API client |
| app/bootstrap.php | 44 | `require_once` of the service |
| app/Portal.php | ~232 | Adds paid Razorpay rows to the customer statement (display only) |
| app/TransactionService.php | ~580-590 | Adds paid Razorpay rows to the admin transaction list (display only) |
| app/ClientApiService.php | 2 hits | Mentions Razorpay (not traced in detail) |
| admin/public/index.php | 15-17 | `/admin/payment-gateway` GET and POST, `/admin/razorpay` GET |
| admin/views/payment_gateway.php | whole | Settings form, shows the webhook URL |
| admin/views/razorpay_txns.php | whole | Orders, events and stats |
| admin/views/customer_manage.php, _head.php | 2 and 1 hits | Nav link and customer-page link |
| customer/public/index.php | 44, 48-52 | Webhook endpoint and the public `/p/{CODE}/razorpay*` routes |
| customer/public/portal_routes.php | 470-566 | Logged-in `/c/{CODE}/razorpay*` routes |
| customer/views/_payment_start.php | 89-100, 430-479 | Checkout.js on the payment-start page (`$rzpOn` gate) |
| customer/views/razorpay_pay.php, razorpay_public.php, razorpay_result.php | whole | Pay page (logged in), pay page (public), result page |
| customer/views/_dash_head.php, statement.php | 1 hit each | Nav link, statement |
| database/migrate_razorpay.sql | 67 lines | Tables, mirrors `ensureSchema` |
| docs/RAZORPAY_INTEGRATION.md, tests/razorpay_test.php, .env.example | | Docs, tests, config comments |

- `database/schema.sql` has 0 Razorpay hits. Tables are created only by `ensureSchema()` or the migration.
- `admin/public/index.php` lines 29 and 121 have long matching lines I did not open. They are probably nav or customer code.
- `cron/worker.php`, `tools/process_webhooks.php` and the root `index.php` have no Razorpay code. Their "webhook" hits are the merchant-delivery and bank-SMS webhooks (`WebhookService`, `BankSmsService`).
- Super-admin has no Razorpay code. Its "webhook_secret" belongs to the bank (IndusInd) config.
- `.env` has no Razorpay keys. Keys live in the DB (see Stage 4).

## Stage 2 - RazorpayService (all `public static`)

| Method | Does | Razorpay API | DB |
|---|---|---|---|
| ensureSchema(db) | Creates tables and adds `buyer_name`. Runs on every first use. | none | CREATE and ALTER on the 3 tables |
| settings(db) | Reads the settings row | none | R razorpay_settings |
| keySecret(db), webhookSecret(db) | Decrypt secrets with Crypto | none | R `*_encrypted` |
| publicConfig(db) | Frontend-safe config (key_id, min, max, enabled) | none | R |
| isConfigured(db), isLiveReady(db) | Config checks | none | R |
| saveSettings(db, in) | Validates `rzp_(test\|live)_` against live_mode. Live needs a webhook secret and the "configured" tick. Encrypts secrets. | none | W razorpay_settings |
| parseAmount(raw, min, max) | Validates the amount (max 2 decimals, within range) | none | none |
| createOrder(db, customer, rupees, payer) | Creates the order, checks the echoed amount and currency, inserts a CREATED row | POST https://api.razorpay.com/v1/orders (`payment_capture=1`) | W razorpay_orders |
| orderByLocalRef, orderByRzpId, recentForCustomer | Lookups | none | R razorpay_orders |
| verifyCheckoutSignature(order, pay, sig, secret) | HMAC-SHA256 of `order\|pay` with the key secret, `hash_equals` | none | none |
| verifyWebhookSignature(raw, sig, secret) | HMAC-SHA256 of the raw body, `hash_equals` | none | none |
| applyCapture(db, payment, source) | Idempotent state machine. Checks order link, amount, currency. Sets PAID, FAILED, REVIEW or PENDING. On first PAID calls `PaymentConfirmService::activateService` and `TransactionService::assignAccountNumber`. | none | W razorpay_orders (customers via those two calls) |
| refreshFromApi(db, order) | Pulls payments for the order and applies them (source `API_FETCH`) | GET /v1/orders/{id}/payments | W razorpay_orders |
| handleWebhook(db, raw, sigHeader) | Verifies the signature, inserts the event, dedupes, then applies the capture | none | W razorpay_events, razorpay_orders |
| stats, search, recentEvents, rupees | Admin reads | none | R |
| paidAsTxnRows(db, filters) | Maps PAID orders to transaction-row shape | none | R razorpay_orders JOIN customers |
| (private) api() | cURL with Basic auth, TLS verify on, 20s timeout | any | R settings |

Per-method calls into other services: `applyCapture` -> `PaymentConfirmService::activateService` and `TransactionService::assignAccountNumber`. Neither is in the files I read; I did not open them.

## Stage 3 - Entry points

| URL | Method | File:handler | Trigger |
|---|---|---|---|
| /api/razorpay/webhook | POST | customer/public/index.php:44 -> `handleWebhook` | Razorpay server. Reads `X-Razorpay-Signature`. Returns 503 if no secret, 401 if invalid, 200 on duplicate. |
| /p/{CODE}/razorpay | GET | customer/public/index.php:48 | Public pay page. Requires an active customer. No login. |
| /p/{CODE}/razorpay/order | POST | index.php:49 | Pay button. CSRF required. Calls `parseAmount` and `createOrder`. |
| /p/{CODE}/razorpay/verify | POST | index.php:50 | Checkout.js handler callback. Checks the signature, then `refreshFromApi`. |
| /p/{CODE}/razorpay/status/{ref} | GET | index.php:51 | Result-page poll. Calls `refreshFromApi`. |
| /p/{CODE}/razorpay/result/{ref} | GET | index.php:52 | Result page. |
| /c/{CODE}/razorpay (+ /order, /verify, /status/{ref}, /result/{ref}) | GET/POST | portal_routes.php:472-566 | Same flow behind `Portal::guard` (logged-in customer). |
| payment-start page (`/p/{CODE}`) | GET | customer/views/_payment_start.php:89-100 and 430-479 | Shows Razorpay when enabled, no `$pay_qr`, and `PaymentRouteService` is off. Loads checkout.js and posts to the `/p/.../razorpay/order` and `/verify` URLs. |
| /admin/payment-gateway | GET, POST | admin/public/index.php:15-16 | Admin settings. POST needs CSRF and writes an audit entry. |
| /admin/razorpay | GET | admin/public/index.php:17 | Orders, events and stats. |
| Statement and transaction lists | | Portal.php:232, TransactionService.php:580 | Display only. |
| cron/worker.php, tools/process_webhooks.php | | | No Razorpay code. There is no scheduled reconcile job. |

Callback and failure handling: there are no separate success or failure pages. Checkout.js posts to `/verify`, then the browser goes to the result page, which polls `/status`.

## Stage 4 - Config and DB

Config:
- No `RAZORPAY_*` env variables exist. `.env.example` lines 42-46 are comments only.
- Credentials live in `razorpay_settings`, with `key_secret_encrypted` and `webhook_secret_encrypted` encrypted by `Crypto`.
- Status in `.env`: no Razorpay variable, MISSING. The comment lines at 42-46 are present.
- Crypto's own key variable is not checked here. If it is missing, stored secrets cannot be decrypted.
- Webhook URL mismatch:
  - `.env.example`: `https://test.yeedipay.in/api/razorpay/webhook`.
  - `.env` and docs: `https://customer.yeedipay.in/...`.
  - The admin page shows `pay_url('/api/razorpay/webhook')`.

Tables (same in `ensureSchema` and `database/migrate_razorpay.sql`):

- **razorpay_settings**: id, enabled, live_mode, key_id, key_secret_encrypted, webhook_secret_encrypted, currency, button_label, min_amount, max_amount, webhook_configured, updated_at.
- **razorpay_orders**:
  - Identity: id, local_reference (unique), customer_id, customer_code, buyer_name (added by ALTER), rzp_order_id (unique), rzp_payment_id (unique).
  - Money: amount_paise, captured_amount_paise, currency.
  - State: status (CREATED, PENDING, PAID, FAILED, CANCELLED, REVIEW), verified, verification_source, verification_note, live_mode.
  - Payer: method, email, contact, notes_json.
  - Timestamps: created_at, updated_at, paid_at.
- **razorpay_events**: id, event_id (unique), event_type, rzp_order_id, rzp_payment_id, signature_valid, amount_paise, currency, processed, process_note, payload_json, created_at.

Docs versus code:
- Documented and present: Orders API, Checkout.js, HMAC webhook, rollback, tests.
- Documented events are `payment.captured`, `payment.failed` and `order.paid`. Code also accepts `payment.authorized`. Not documented.
- `docs` list only `razorpay_pay.php` and `razorpay_result.php`. Code also has `razorpay_public.php` and the `/p/{CODE}/razorpay*` public routes (and `_payment_start.php`). Not documented.
- The doc says it never touches `transactions` or customers. Code calls `activateService` and `assignAccountNumber` on first PAID. Not documented.
- The doc lists the 3 routing files. The root `index.php` is not involved.
- There is no refund, settlement, invoice or wallet credit for Razorpay. Paid rows are display-only and show settlement "N/A".

## Stage 5 - Flow

1. The customer opens `/p/{CODE}` (`_payment_start.php`) or `/c/{CODE}/razorpay`. The button shows if `publicConfig()['enabled']` is true.
2. The customer enters an amount. The page POSTs `/p|c/{CODE}/razorpay/order` (index.php:49 or portal_routes.php:485). CSRF is checked and `parseAmount` runs.
3. `RazorpayService::createOrder` calls `POST /v1/orders` and inserts a CREATED row in `razorpay_orders`. The response gives the browser key_id, order_id and amount.
4. Checkout.js opens (razorpay_pay.php, razorpay_public.php or _payment_start.php).
5. The customer pays at Razorpay.
6. Browser path: the handler POSTs `/razorpay/verify`. `verifyCheckoutSignature` is computed but only reported back. `refreshFromApi` then does `GET /orders/{id}/payments` and calls `applyCapture('API_FETCH')`.
7. Server path: Razorpay POSTs `/api/razorpay/webhook`. `handleWebhook` checks the signature, inserts the event (unique event_id), then calls `applyCapture('WEBHOOK')`.
8. `applyCapture` compares amount and currency. A match on a captured payment sets PAID. A mismatch sets REVIEW. A failed payment sets FAILED. An authorized payment sets PENDING.
9. On the first PAID only, it calls `PaymentConfirmService::activateService` and `TransactionService::assignAccountNumber`.
10. The result page polls `/razorpay/status`, which calls `refreshFromApi` again.
11. The admin sees the order at `/admin/razorpay`, and as SUCCESS rows via `paidAsTxnRows` in the transaction list and customer statement.
12. Not present: wallet credit, settlement, invoice or refund for Razorpay.

## Stage 6 - Risks

Good (confirmed in code):
- The webhook signature is checked with `hash_equals`. An invalid one returns 401 and the event is stored with `signature_valid=0` (RazorpayService.php:331-335, 455, 484-487).
- Amount and currency are re-checked against the local order before PAID (381-382). Mismatches go to REVIEW.
- PAID is guarded by `WHERE status<>'PAID'` plus the `rowCount` check (398-402).
- The browser callback alone cannot mark an order PAID. Only the webhook or an API fetch can.
- TLS verification is on. Secrets are encrypted at rest.

Risks:
1. **Wrong customer on the payment-start flow.** Public `/p/{CODE}/razorpay/order` creates orders for any active customer code with no login. Anyone can create many orders per customer and call Razorpay, because there is no rate limit in these routes (customer/public/index.php:49). Anyone who can guess a code can also trigger `activateService`/`assignAccountNumber` for that customer by paying any valid amount. Check whether that is intended.
2. **Authorized payments never get captured server-side.** `createOrder` sets `payment_capture=1`, so Razorpay auto-captures. But `applyCapture` treats `authorized` as PENDING (390-395) and `refreshFromApi` only resolves it when a later `captured` arrives. If auto-capture fails the order stays PENDING with no timeout or reconcile job (no cron entry).
3. **Fallback event id is weak when `id` is missing.** `RazorpayService.php:464` derives the dedupe key from the signature plus event type. A genuine retry has the same key and is ignored (correct), but two different events with the same type and signature cannot happen, so this is low. The real gap is that dedupe happens before processing: if `applyCapture` throws after the event insert, the event is already stored and Razorpay's retry is dropped as "Duplicate", so the order may stay unpaid until someone opens the result page (which does call `refreshFromApi`). The event stays `processed=0`.
4. **Invalid-signature events are stored with full payload.** `razorpay_events` accepts unsigned requests from anyone (line 475), so an attacker can fill the table. There is no size limit or rate limit on the webhook route (customer/public/index.php:44).
5. **Duplicate webhook returns "Duplicate event ignored" before any signature check.** The signature is computed first, but the duplicate branch (478) returns 200 without looking at `$valid`. Low impact.
6. **Test and live mixing.** `saveSettings` enforces key prefix against `live_mode`, and live needs the webhook secret plus the confirmation tick. But orders store `live_mode` and nothing blocks switching keys while old test orders exist; `refreshFromApi` would call the new account with old order ids (harmless 4xx, swallowed at 430-432).
7. **Webhook URL mismatch.** `.env.example` says test.yeedipay.in; `.env` and docs say customer.yeedipay.in (see Stage 4). Confirm which host Razorpay actually points at.
8. **`ensureSchema` runs DDL on every request** (cached per process only, line 26, 91). It issues `SHOW COLUMNS` and possibly `ALTER TABLE` from live traffic. The DB user needs DDL rights.
9. **Silent failures.** `applyCapture` swallows errors from `activateService` and `assignAccountNumber` (408, 411). A paid order can exist with no activated service or account number and nothing is logged.
10. **Hardcoded keys.** None found in live PHP, MD or JS files (grep for `rzp_live_`/`rzp_test_` literals returned nothing outside backups).
11. **Duplicate and dead code.**
    - `filechanges/changes1/` and the `_backup_*` folders carry full copies of RazorpayService and views (not served, but they can drift and confuse greps).
    - There is no `customer/app/RazorpayService.php`, so no duplicate there.
    - Three near-identical pay pages with their own JS: razorpay_pay.php, razorpay_public.php and the block in _payment_start.php.
    - `CANCELLED` status exists but nothing sets it.
12. **Not verified by me.** Whether `/admin/razorpay` and `/admin/payment-gateway` are behind admin auth (assumed from the file layout); the two long lines at admin/public/index.php:29 and :121; `Crypto` key handling; `PaymentConfirmService` and `TransactionService::assignAccountNumber` bodies.

## Tests

`tests/razorpay_test.php`: NOT RUN.
- The first part (signature, parsing) is pure and would run offline.
- The second part connects with the DB from `.env` and inserts and updates rows in `razorpay_orders` and `razorpay_events`. I could not tell whether that DB is local or live, and this audit was read-only, so I did not run it.
- Run it yourself against a local or test DB: `php tests/razorpay_test.php` (PHP 8.4 is on PATH).
- It does not need live Razorpay keys or network. The order is seeded directly in the DB.
