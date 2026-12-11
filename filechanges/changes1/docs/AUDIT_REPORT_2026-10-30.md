# YEEDIPAY - Website Audit Report (2026-10-30)

Scope: the source in this folder, its local database (MySQL 8.0, port 3307) and the site on `localhost:8080`.
Method: read-only inspection first; automated checks; browser tests (Playwright, Chromium/Edge); controlled test data that was deleted afterwards.
No real money, no real payouts, no production access. No existing database record was deleted or edited.

Legend: **PASS** = tested and works. **FAIL** = tested and broken. **FIXED** = broken, changed in this session, re-tested. **NOT VERIFIED** = could not be tested here (reason given). **STATIC** = found by reading code, not exercised.

---------------------------------------------------------------------------------------------------------------

## 1. Project architecture

- Plain PHP (8.4 CLI / Apache on cPanel in production), no framework, no Composer. MySQL InnoDB.
- One shared code base in `app/` (42 classes, 30 services) and one entry file per surface:
  `customer/public/index.php` (+ `portal_routes.php`), `admin/public/index.php` (+ `account_routes.php`, `withdrawal_routes.php`), `super-admin/public/index.php`, `sms/public/*`.
- Root `index.php` dispatches by host/path; `.htaccess` (Apache) and `router.php` (PHP built-in server) decide what is served as a file.
- Money-moving flows: UPI QR + bank-credit SMS auto-match (`BankSmsService`, `ReconciliationService`), Razorpay (`RazorpayService`), merchant API (`MerchantApiService`), wallet (`WalletService`), withdrawal workflow (`WithdrawalRequestService`).
- Background: `cron/worker.php` (pending re-check, outbox), `bin/withdrawal_email_retry.php`. Android relay (`android-dual-sim-relay`) posts bank SMS to `/api/bank-sms`.

## 2-4. Totals found

| Item | Count |
|---|---|
| PHP files in active source (excluding backups, copies, tests, node_modules) | 220 (all pass `php -l`) |
| Page templates (views) | 94 (customer 39, admin 36, super admin 19) |
| Route matches in route files | ~198 (about 82 GET handlers, 88 POST handlers) |
| Machine/API endpoints | 7: `/api/v1/payments`, `/api/client/payment-link`, `/api/bank-sms`, `/api/banks/{CODE}/webhook`, `/api/razorpay/webhook`, `/api/gsm/ejoin/receive`, `/api/health` |
| Services / classes in `app/` | 42 files |
| PHP test scripts | 22 in `tests/`, plus Playwright scripts in `tests/e2e` |
| SQL files | 10 plus `migrations/` |

## 5. Database structure (actual)

45 tables, all InnoDB, 17 foreign keys, every table has a primary key. Largest: `transactions` 926, `qr_payment_orders` 925, `portal_bank_sms_events` 637, `email_outbox` 597, `bank_sms_nonces` 567, `audit_logs` 281, `customers` 38.
Withdrawal workflow tables (added this session): `withdrawal_requests_v1`, `withdrawal_request_history`, `withdrawal_wallet_ledger`, `withdrawal_email_outbox`. The older wallet table `withdrawal_requests` (WalletService) is separate and unchanged.

Integrity checks run on the real data (all read-only): 0 orphan rows (transactions to customers/banks, wallet rows, withdrawals); 0 duplicate transaction references, UTRs, RRNs, customer codes or login IDs; 0 SUCCESS transactions without an amount or a verified UTR/RRN/UPI id; 0 SUCCESS where confirmed amount differs from requested; 0 SETTLED rows that are not SUCCESS; no negative wallet balances; every customer has a password hash; the only admin account uses bcrypt.

## 6. Working features (PASS, tested)

| Area | Evidence |
|---|---|
| Syntax of all 220 PHP files | `php -l`, 0 failures |
| All 22 PHP test scripts | pass (parser, QR matching, multi-QR routing, GSM gateway auth/sender guard, Razorpay 21/21, Android contract) |
| Customer, Admin and Super Admin logins | tested with throwaway accounts in a browser |
| 57 pages across the 3 panels (menu and in-page links, depth 2) | HTTP 2xx/3xx, no PHP errors, none over 2 s |
| 87 page x width combinations (phone 390, tablet 768, laptop 1366) | no sideways scrolling, no JS errors, no blank pages, no tiny tap targets (only a mis-typed URL of mine returned 404) |
| Public pay page, QR creation, QR countdown, cancel | tested; "under verification" shown after a payer-typed UTR, payment stayed PENDING |
| A payer-typed UTR cannot mark a payment SUCCESS | tested live (see PAY-01) |
| Withdrawal flow end to end in a browser | 27/27 checks: customer, Admin approve, Super Admin final approve, UTR, COMPLETED, rejection with refund, masked/reveal, phone layouts |
| Withdrawal service tests (reserve, limits, inactive account, bad bank details, duplicates, approvals, rejection refund once, failed payout refund once, outbox, 6 concurrent requests) | 61/61 |
| Invoice PDF, JPG, printable invoice generation | PDF returns 200 `application/pdf`; print page renders (visual check of JPG done earlier in the session) |
| SQL injection (static) | queries use prepared statements; dynamic LIMIT/ORDER values are clamped or whitelisted |
| CSRF | every state-changing POST in the 3 panels calls `require_csrf()`; exceptions are the API/webhook endpoints, which use their own authentication |
| Output escaping | views escape with `e()`; the only unescaped echoes are constants or internal flags (see SEC-08) |
| Passwords | bcrypt (`password_hash`) |
| Login rate limiting | present for admin, super admin and customer logins (5 failures then 15 min block) |
| File uploads | MIME checked with `finfo`, stored under `storage/`, served through the app, `nosniff` header |
| Session cookies | configurable `Secure`; set via `session_set_cookie_params` |
| Webhook signatures | Razorpay: HMAC-SHA256 + `hash_equals`, duplicate event id ignored; merchant API: HMAC with timestamp skew; bank SMS relay: HMAC + nonce table |

## 7. Broken features

None of the tested pages or flows is broken. The only 404 in the UI audit was a URL I invented.

## 8. Missing features / not found

- No CSP or HSTS header (SEC-06).
- Forgot-password / OTP login exists in the code (`OtpService`, `otp_codes`); it needs an SMS gateway, so it is NOT VERIFIED.
- Admin roles MAKER and CHECKER are stored but have no defined permissions (SEC-02).
- No scheduled job is installed for `bin/withdrawal_email_retry.php`; add a cron line (see fix plan).
- Unknown URLs return an empty page with HTTP 404 or 200 and no body (UI-03).

---------------------------------------------------------------------------------------------------------------

## 9-12. Issues

Severity: Critical = money or full-access impact; High = privilege or integrity impact; Medium; Low.

### FIXED in this session (changed, re-tested)

| ID | Sev | Module | File / function | Description | Reproduction (before) | Fix and test |
|---|---|---|---|---|---|---|
| SEC-01 | Critical | Super Admin auth | `app/Auth.php` `superAdminLogin` | The `role` column (SUPERADMIN / MAKER / CHECKER / VIEWER) was never checked. Any active admin account, even a VIEWER, could sign in at `/super-admin` and approve payouts, reject withdrawals, create admin users. | Create an admin user with role VIEWER, log in at `/super-admin/login`, open `/super-admin/withdrawal-requests`. | Login now requires role SUPERADMIN (legacy DB without a role column keeps working). Tested: VIEWER and CHECKER refused, SUPERADMIN accepted, VIEWER session bounced from every Super Admin page. |
| SEC-02 | High | Admin panel | `app/Auth.php` `enforceAdminRole`, hook in `admin/public/index.php` | A VIEWER account could still perform write actions in `/admin`, including manual payment confirmation and bank edits. | Log in at `/admin/login` as a VIEWER and POST any admin action. | VIEWER is now read-only: every non-GET request returns 403, except changing their own password. Tested: GET 200, POST 403; CHECKER unchanged. MAKER/CHECKER permissions are NOT defined yet (needs your decision). |
| WD-01 | High | Withdrawals | `WithdrawalRequestService::superApprove` | No maker-checker: one person could give the Admin approval and then the final Super Admin approval. | Approve as account X in `/admin`, then final-approve as X in `/super-admin`. | Same user (case-insensitive) is now refused. Tested in `tests/withdrawal_workflow_test.php` (61/61). Consequence: the flow needs two different accounts. |
| SEC-03 | Medium | Dev server | `router.php` | `php -S localhost:8080 router.php` served every existing file: `.env` (41 setting lines), `app/*.php`, `database/*.sql`, `tests/`, backup folders. Apache production was already protected by `.htaccess`. | `curl http://localhost:8080/.env` before the fix returned the file. | Router now serves files only from the same public asset folders as `.htaccess`, never dotfiles or `.php`. Tested: `.env`, source, SQL and tests now return an empty body; CSS/images/pages still load. |

### OPEN (not changed, needs your approval)

| ID | Sev | Module | File / function | Description | Reproduction | Recommended fix |
|---|---|---|---|---|---|---|
| SEC-04 | Medium | Bank webhook | `customer/public/index.php:47`, `admin/public/index.php:121`, route `/api/banks/{CODE}/webhook` | Authenticated by a static shared secret that may be sent in the query string (`?token=`), which ends up in server and proxy logs. No timestamp, nonce or body signature, so a captured request can be replayed. A valid call can mark SUCCESS (source WEBHOOK). The same handler is duplicated in two files. | Read the handler; replay a captured request. | Accept the secret only in a header; add HMAC of the body with a timestamp window and nonce (as the bank-SMS relay already does); keep one copy of the route. |
| LEG-01 | Medium | Legacy duplicate code | `customer/app/*`, `customer/cron/worker.php` | A stale second copy of the core classes. `customer/app/ReconciliationService.php` does NOT contain the rule "SUCCESS requires the bank credit SMS auto-match", and `customer/cron/worker.php` loads this old stack. No current entry point uses `customer/app/`, but the cron script would if someone ran it. | `grep -c "SUCCESS requires" customer/app/ReconciliationService.php` returns 0. | Delete `customer/app/` and `customer/cron/worker.php` after confirming production runs `cron/worker.php`. |
| DEV-01 | Medium | Deployment hygiene | `_backup_before_*`, `YEEDIPAY_WITHDRAWAL_REQUEST_PATCH_V1`, `Server related files` | Backup and patch folders sit inside the web root and hold source copies. `_backup_before_withdrawal_workflow/` (made by me) contains a copy of the real `.env`. Apache blocks any file named `.env*` and rewrites other files to the app, and the dev router now blocks it, but the secrets copy should not exist at all. | `ls _backup_before_withdrawal_workflow/.env`. | After you accept this work, delete the backup folders and the `.env` copy, and exclude them from the deploy zip. |
| SEC-05 | Low | Merchant API | `MerchantApiService::authenticate` | HMAC and timestamp skew are checked, but there is no nonce, so a request can be replayed inside the skew window. Create-payment calls are idempotent per order id (not re-verified). | Capture and resend within the window. | Store a short-lived nonce per merchant. |
| SEC-06 | Low | Headers | `.htaccess` | Has `nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`. No `Content-Security-Policy`, no `Strict-Transport-Security`. | Response headers. | Add HSTS on HTTPS; add a CSP once inline scripts are inventoried. |
| SEC-07 | Low | Auth | Admin and Super Admin share one `admin_users` table and one login rate-limit key per IP. | Failed Admin logins and failed Super Admin logins count against the same IP bucket. Not a vulnerability; can lock a shared office IP. | n/a | Optional: key the limiter by IP and username. |
| SEC-08 | Low | Output | `admin/views/sms.php:15` (`$s['http_method']`) | Value from the database is echoed without `e()`. Only an admin can set it. | n/a | Wrap in `e()`. |
| PAY-01 | Low | Payer UTR | `TransactionService::reportUtr` (~line 513-538) | The comment says "SUCCESS is based on valid unique UTR only", which is false: the reconciliation step refuses it (tested live; the payment stayed PENDING). But the UTR and email are saved to the transaction before that refusal, and the code returns an error to the caller, so the payer sees "under verification". Misleading comment and a code path that looks like it grants SUCCESS. | Submit a UTR on a pending payment. | Fix the comment; return a clear "UTR received, waiting for bank confirmation" result. |
| PERF-01 | Medium | Email | `EmailService::sendNow`, `WithdrawalRequestService::notify` | Mail is sent inside the web request. On this machine one attempt blocks about 2 s; a withdrawal event sends two, so each submit/approve can take about 4 s extra when SMTP is slow or down. | Submit a withdrawal with no mail transport. | Queue only in the request and send from cron (`bin/withdrawal_email_retry.php`). |
| PERF-02 | Medium | Payment status | `/pay/{REF}/status`, polled every 1 s per open pay page | About 0.11-0.17 s each on an idle local machine; every waiting payer costs 1 request per second with a join query. | Open a pay page and watch the network tab. | Poll every 2-3 s, back off after a minute, add a cache or lighter query. |
| DB-01 | Low | Test pollution | `customers`, `merchant_accounts` | 34 test customers ("Support A/B", from `tests/e2e/support-contacts.spec.js`) and 37 merchant accounts left in the dev database by earlier test runs. Not deleted (rule: no deletions). | `SELECT code FROM customers WHERE code LIKE 'SUP%'`. | Clean them in a separate approved step on dev only. |
| DB-02 | Low | Stale pending | `transactions` | 6 PENDING transactions older than 1 day. By design the worker re-checks pending payments for `PENDING_RECHECK_DAYS` (7); the worker is not running locally. | `status='PENDING' AND created_at < now()-1 day`. | None required; confirm the cron is installed in production. |
| DB-03 | Low | Customer code | `TransactionService::newCustomerCode` | Uses `COUNT(*)+1` to pick the next code; two simultaneous inserts can pick the same code. The unique index prevents duplicates but one insert would fail. | Concurrent customer creation. | Use a counter table or retry on duplicate key. |
| UI-03 | Low | Not-found handling | `index.php` | Unknown paths return an empty body (HTTP 200 on the dev router, 404 elsewhere). | `curl -i /does-not-exist`. | Return a branded 404 page. |
| UI-01 | Low | Admin phone view | `admin/views/withdrawal_requests.php` | 8 tab buttons stack as large blocks on a phone and the table scrolls inside its card. Usable, not polished. | Open Wallet Management at 390 px. | Reuse the Super Admin card layout. |

### Data left behind by testing

- 2 cancelled test payments (status FAILED) created from the public pay page of `CUST0001` while testing the UTR rule.
- Existing test pollution in DB-01 predates this audit.
- All throwaway withdrawal data and test accounts were deleted (verified by count queries).

## 13. Security vulnerabilities (summary)

Critical: SEC-01 (fixed). High: SEC-02, WD-01 (fixed). Medium: SEC-03 (fixed), SEC-04, LEG-01, DEV-01 (open). Low: SEC-05 to SEC-08, PAY-01.
No SQL injection, XSS or CSRF gap found in the sampled code. No hardcoded API keys, passwords or tokens found in active source. `.env` is git-ignored. No secret values appear in this report.

## 14. Performance

Page times 0.07-0.22 s (login, pay page, panels). Largest stylesheet 14 KB. Video folder 1.8 MB. Findings: PERF-01 (email in request), PERF-02 (1-second polling). Slow-query log was not available; indexes exist on the hot columns of `transactions`, `customers`, `audit_logs`.

## 15. UI/UX

No overflow, JS error or blank page across 87 page/width checks. Open items: UI-01, UI-03. Super Admin withdrawal page was rebuilt to match your reference screenshot and tested on phone and desktop.

## 16-17. Database and integration

See sections 5 and OPEN list. Integrations NOT VERIFIED (cannot be tested here, no live service, device or credentials): live bank credit SMS from a real phone (parser and routing unit tests pass), Android relay on a device, GSM/eJoin gateway, Razorpay live checkout (21 simulated tests pass), merchant webhook delivery to a real merchant URL, SMS/OTP (forgot password), real email delivery (no mail transport: all 597 `email_outbox` rows are FAILED, all `withdrawal_email_outbox` rows FAILED in tests), UPI intent on a real phone, real bank payout, iPhone Safari and Android Chrome (only Chromium/Edge at phone widths), payment expiry by the cron worker.

## 18. Prioritised fix plan (awaiting your approval)

1. **LEG-01** remove `customer/app/` and `customer/cron/worker.php` (after you confirm the production cron path).
2. **SEC-04** harden the bank webhook (header-only secret, signed body, timestamp, nonce, one route copy).
3. **DEV-01** delete backup/patch folders and the `.env` copy; exclude them from deployment.
4. **PERF-01** move email sending to cron; add the cron line for `bin/withdrawal_email_retry.php`.
5. **SEC-02 (part 2)** decide what MAKER and CHECKER may do in `/admin`, then enforce it.
6. **PERF-02** slower or adaptive status polling.
7. **PAY-01**, **SEC-05**, **SEC-06**, **SEC-08**, **UI-01**, **UI-03**, **DB-03** small hardening and polish.
8. **DB-01** clean the dev database of test customers (dev only).
9. Test on real devices (Android Chrome, iPhone Safari) and with a real SMTP/SMS account, then mark the NOT VERIFIED items.

## Changes made in this session (files)

Fixes: `app/Auth.php`, `admin/public/index.php`, `app/WithdrawalRequestService.php`, `router.php`. Tests added: `tests/withdrawal_workflow_test.php` (maker-checker section), `tests/e2e/manual/ui-audit.js`. Originals are saved in `_backup_before_audit_fixes/`.
