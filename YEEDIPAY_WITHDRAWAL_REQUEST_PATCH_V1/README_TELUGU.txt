YEEDIPAY — WITHDRAWAL REQUEST PATCH V1
=====================================

ఈ patch purpose:
Customer wallet balanceలో available amount చూపించి, customer కోరిన amountకు withdrawal request create చేయడం. Request submit అయిన వెంటనే ఆ amount కొత్త withdrawalకి available కాకుండా reserve అవుతుంది. Bank transfer మాత్రం Admin manually చేస్తారు.

Customer form fields:
- Withdrawal Amount
- Company Name
- Account Holder Name
- Bank Account Number + Confirm
- Bank Name
- IFSC
- Branch Name
- Branch Address
- Current/Savings
- Mobile / Email

Admin gets:
- Customer / Company
- Amount + Available Before
- Full Bank A/c
- Bank / IFSC / Branch / Address
- Status controls
- UTR field when marking PAID
- Same details by email through existing SMTP

SAFE PATCH ORDER
1. Full project + DB backup.
2. Copy NEW files only:
   PATCH_FILES/app/WithdrawalRequestValidator.php -> app/
   PATCH_FILES/app/WithdrawalRequestService.php -> app/
   PATCH_FILES/customer/views/withdrawal_request_panel.php -> customer/views/
   PATCH_FILES/super-admin/views/withdrawal_requests.php -> super-admin/views/
   PATCH_FILES/database/migrate_withdrawal_requests_v1.sql -> database/
3. Run SQL migration once.
4. Merge SNIPPETS/customer_public_index_patch.txt into customer/public/index.php.
5. Merge SNIPPETS/super_admin_public_index_patch.txt into super-admin/public/index.php.
6. Add only one menu link from SNIPPETS/super_admin_menu_patch.txt.
7. Add only WITHDRAWAL_ADMIN_EMAIL to live .env; do NOT replace .env.
8. Use current project CSRF/auth/Mailer helper names where snippet comments say to reuse them.
9. Lint:
   php -l app/WithdrawalRequestValidator.php
   php -l app/WithdrawalRequestService.php
   php -l customer/views/withdrawal_request_panel.php
   php -l super-admin/views/withdrawal_requests.php
10. Test: php tests/withdrawal_validation_test.php
11. Controlled withdrawal test before normal use.

IMPORTANT — DO NOT TOUCH
- app/BankSmsService.php
- app/ReconciliationService.php
- Payment SUCCESS logic
- QR/Intent/payment flow
- Existing Settlements page
- Existing Statements/PDF/XLS generation
- Android SMS Relay
- Existing .env secrets

BALANCE RULE
Withdrawable Balance = Existing YEEDIPAY Ledger Balance - (REQUESTED + PROCESSING + PAID withdrawal requests)
REJECTED/CANCELLED releases the amount.
This keeps the new module isolated and avoids changing the existing statement/settlement engine.

WHY PAID IS STILL SUBTRACTED
This V1 intentionally does not write a second settlement into the old statement engine, so it cannot double-debit existing accounting. The withdrawal module permanently tracks the paid withdrawal itself.

NOTE
The two index.php files are integration snippets, not whole-file replacements, because the current live source ZIP was not present in this chat. Merge into the existing route/auth pattern exactly where indicated.
