# Multi-QR Auto Success Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add exact-amount multi-QR collision routing and SMS-driven automatic payment success without an I-Have-Paid button.

**Architecture:** Add a PaymentRouteService that atomically chooses an eligible bank/QR route and snapshots its relay-device binding into each transaction. Restrict SMS matching to that device-bound route, and make the customer page poll status immediately after QR generation.

**Tech Stack:** PHP 8.1+, PDO MySQL/MariaDB, existing YEEDIPAY frontend JavaScript, existing Android SMS relay.

**Spec:** `docs/MULTI_QR_AUTO_SUCCESS_SPEC.md`

## Global Constraints
- Preserve exact payment amount.
- No browser/customer claim may create SUCCESS.
- Keep HMAC, nonce, account-mask, UTR uniqueness and existing reconciliation controls.
- No live secrets in the package.

## Review Focus
- Two customers request the same amount at the same time: they receive different eligible routes.
- No second route exists: allocation fails safely without changing the amount.
- SMS from one device cannot satisfy a transaction assigned to another device.
- Duplicate UTR/event cannot create a second SUCCESS.
- Payment page starts auto-status polling without customer acknowledgement.

---

### Task 1: Route allocation core
**Files:** Create `app/PaymentRouteService.php`; create `tests/multi_qr_route_selector_test.php`; modify `app/bootstrap.php`.
- [ ] Write selector tests for same-amount busy route, disabled/unbound route, and least-recently-used choice.
- [ ] Run test and observe RED.
- [ ] Implement route selector and DB allocator.
- [ ] Run test GREEN.

### Task 2: Schema and transaction integration
**Files:** Modify `app/TransactionService.php`, `database/schema.sql`; create `database/migrations/20261026_multi_qr_auto_success.sql`.
- [ ] Add route binding/reservation schema and indexes.
- [ ] Make createAttempt allocate exact-amount route atomically.
- [ ] Add reservation expiry/review-safe lifecycle.
- [ ] Verify PHP syntax/static checks.

### Task 3: Device-scoped SMS match
**Files:** Modify `app/BankSmsService.php`; create `tests/multi_qr_sms_scope_test.php`.
- [ ] Add test proving device-bound bank IDs are narrow.
- [ ] Replace broad relay fan-out for auto matching with explicit device/account route mapping, with legacy safe fallback only when unique.
- [ ] Keep duplicate UTR/event protection.
- [ ] Run tests.

### Task 4: Customer auto-success UX
**Files:** Modify `customer/public/index.php`, `customer/views/_payment_start.php`, `customer/views/payment.php`.
- [ ] Remove acknowledgement requirement/button from QR flow.
- [ ] Start 1-second status polling immediately.
- [ ] Show exact amount, waiting/verification and "do not pay again" copy.
- [ ] Ensure current assigned bank/QR is displayed, not global active bank.
- [ ] Run PHP syntax checks and frontend smoke grep.

### Task 5: Live deployment package
**Files:** Create `docs/GO_LIVE_MULTI_QR_GSM.md`, `tools/multi_qr_health_check.php`, `.env.example` additions if safe.
- [ ] Document SMS relay/device-to-route mapping, migration, rollout, rollback, tests and troubleshooting.
- [ ] Add health checker that reports route bindings and collisions without secrets.
- [ ] Run regression/smoke tests and create a clean ZIP excluding `.env`, `.git`, logs/cache.
