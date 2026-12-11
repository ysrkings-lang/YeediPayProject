# YEEDIPAY Withdrawal Request Implementation Plan

**Goal:** Add a customer wallet withdrawal-request workflow without changing existing payments, settlements, statements, Bank SMS, QR, or reconciliation behavior.

**Architecture:** Add one new `withdrawal_requests` table and one isolated service. The customer withdrawal page computes withdrawable balance as current YEEDIPAY ledger balance minus non-rejected withdrawal requests. Super Admin receives the bank details, manually transfers funds, then records UTR/status.

**Tech Stack:** PHP 8.1+, PDO MySQL, existing YEEDIPAY `TransactionService`, `Crypto`, `Mailer`, existing CSRF/auth helpers.

**Global Constraints:** No bank password/OTP storage. Existing `.env` is never replaced. Existing payment SUCCESS and settlement logic is untouched. Customer UI never reveals full account number after submission.

### Task 1 — Validation
- Add IFSC/account/amount validation and account masking.
- Verify with `php tests/withdrawal_validation_test.php`.

### Task 2 — Data + Service
- Run additive migration `database/migrate_withdrawal_requests_v1.sql`.
- Add `app/WithdrawalRequestService.php`.
- Reserve requested/processing/paid amounts from withdrawable balance; rejected/cancelled requests release the amount.
- Encrypt stored account number with existing `Crypto` + `APP_KEY`.

### Task 3 — Customer page
- Keep existing `/c/{CODE}/withdrawals` page and settled-collections table.
- Prepend withdrawal balance + bank-details request form + request history.
- Add POST route only.

### Task 4 — Super Admin
- Add one `Withdrawal Requests` menu link and protected screen.
- Allow REQUESTED → PROCESSING → PAID with mandatory UTR, or REJECTED.

### Task 5 — Email + verification
- Send request details using existing Mailer/SMTP to `WITHDRAWAL_ADMIN_EMAIL`.
- PHP lint every added file; run validation test; perform ₹1/low-value controlled request before normal use.
