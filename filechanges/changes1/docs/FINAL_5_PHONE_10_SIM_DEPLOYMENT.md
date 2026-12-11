# YEEDIPAY — Final 5 Android Phones / 10 SIM / 10 QR Deployment

## Final architecture

```text
Customer enters amount
        ↓ (650 ms debounce)
YEEDIPAY automatically creates PENDING payment + reserves a free healthy route
        ↓
QR appears automatically — no Generate QR button
        ↓
Customer pays exact amount
        ↓
Bank CREDIT SMS arrives on assigned SIM
        ↓
Android phone identifies SIM-1 or SIM-2
        ↓
Local CREDIT-only parser extracts bank + amount + UTR/RRN + account mask
        ↓
Immediate HTTPS HMAC POST to YEEDIPAY
        ↓
Server verifies Device/route + bank + account last-4 + exact amount + unique UTR + time
        ↓
SUCCESS
        ↓
Customer page changes automatically (1-second status watch)
        ↓
Existing service/receipt/release logic runs
```

There is no customer `I HAVE PAID` button and the requested amount is never changed to avoid collisions.

## Same-amount collision rule

If two customers request ₹1,000 at the same time:
- Customer A can receive QR/Route 1.
- Customer B receives another healthy QR/Route 2.
- Both still pay exactly ₹1,000.
- The allocator will not assign the same `SMS device + receiving account last-4 + amount` to two live pending transactions.
- If all safe routes are busy, the page waits and retries the same amount automatically; it does not invent another amount.

## Planned 5-phone map

| Phone | SIM slot | Logical route | Suggested QR label |
|---|---|---|---|
| PHONE-01 | SIM-1 | Route 01 | QR-01 |
| PHONE-01 | SIM-2 | Route 02 | QR-02 |
| PHONE-02 | SIM-1 | Route 03 | QR-03 |
| PHONE-02 | SIM-2 | Route 04 | QR-04 |
| PHONE-03 | SIM-1 | Route 05 | QR-05 |
| PHONE-03 | SIM-2 | Route 06 | QR-06 |
| PHONE-04 | SIM-1 | Route 07 | QR-07 |
| PHONE-04 | SIM-2 | Route 08 | QR-08 |
| PHONE-05 | SIM-1 | Route 09 | QR-09 |
| PHONE-05 | SIM-2 | Route 10 | QR-10 |

Each SIM slot must have its own Admin-generated Device ID/Secret. Do not reuse a Device ID across two slots.

## A. Server install — exact order

1. Back up current application files and MySQL database.
2. Merge the server patch. Keep the existing production `.env` and uploaded QR/storage files.
3. Run:

```bash
php tools/apply_phone_relay_schema.php
```

4. Add/verify these values in live `.env` while routing remains OFF:

```dotenv
MULTI_QR_ROUTING_ENABLED=false
PAYMENT_ROUTE_HOLD_SECONDS=900
PAYMENT_ROUTE_REUSE_GUARD_SECONDS=300
ANDROID_RELAY_HEARTBEAT_TIMEOUT_SECONDS=1500
```

5. Open **Admin -> Bank SMS -> Android Dual-SIM**.
6. Create PHONE-01 through PHONE-05. For each phone enter SIM-1 bank/account-last4 and SIM-2 bank/account-last4.
7. Copy the two Device IDs and one-time secrets immediately into that phone's Relay app. Do not send the secrets through public chat/email.
8. Install/configure the Android app and send heartbeat.
9. Confirm both logical devices show **READY** before mapping a QR.
10. In **Payment QR -> GSM/SMS Route Mapping**, bind each QR profile to the correct SIM logical device and exact receiving account last-4.
11. Run:

```bash
php tools/phone_relay_health_check.php
bash tools/verify_phone_relay_build.sh
```

12. Fix every OFFLINE/unbound/duplicate warning.
13. Only then set:

```dotenv
MULTI_QR_ROUTING_ENABLED=true
```

14. If PHP/hosting caches environment values, reload PHP-FPM/Apache according to the hosting setup.

## B. Customer page behavior

- Customer types an amount.
- After about 650 ms without another keypress, the server request starts automatically.
- Once a QR is assigned, the amount field is locked for that payment attempt.
- No Generate QR button is required.
- No I Have Paid button is required.
- Customer sees Waiting/Verifying and then Success automatically.
- The customer page checks server status every second while pending.

## C. Android app setup for each phone

1. Install the APK built from `android-dual-sim-relay/`.
2. Create the 6-digit local MPIN.
3. Endpoint: `https://customer.yeedipay.in/api/bank-relay/webhook_bank_sms.php` (or your actual HTTPS host).
4. Phone label: PHONE-01..PHONE-05.
5. Configure SIM-1 Device ID, Secret, Bank, Receiving Account Last-4.
6. Configure SIM-2 with its *different* Device ID/Secret and correct bank/last-4.
7. Enable both SIM routes.
8. Grant SMS permission and SIM-slot/phone-state permission.
9. Set the app to Unrestricted / Don't optimize battery.
10. Enable vendor Auto Start/background activity if offered.
11. Send Heartbeat Now.
12. Admin must show both routes READY.

The app never sends phone number, IMSI or ICCID to identify the route. It uses the incoming SMS slot/subscription metadata and fails closed if the physical slot cannot be proven.

## D. Samsung / OnePlus / Oppo reliability checklist

Menu names vary by OS version; use the nearest equivalent.

### Samsung
- Settings -> Apps -> YEEDIPAY Dual-SIM Relay -> Battery -> **Unrestricted**.
- Settings -> Battery -> Background usage limits -> Never sleeping apps -> add YEEDIPAY Relay when available.
- Keep SMS permission allowed.
- Do not place the app in Sleeping/Deep sleeping apps.

### OnePlus
- Settings -> Apps -> App management -> YEEDIPAY Relay -> Battery usage -> allow background activity / Unrestricted where available.
- Settings -> Battery -> More settings / Optimize battery use -> YEEDIPAY Relay -> Don't optimize where available.
- Enable Auto launch if the installed OxygenOS version exposes it.

### Oppo / ColorOS
- Settings -> Apps -> App management -> YEEDIPAY Relay -> Battery usage -> Allow background activity.
- Settings -> Battery -> More settings -> Optimize battery use -> Don't optimize for YEEDIPAY Relay.
- Enable Auto launch/Startup manager for YEEDIPAY Relay if present.

Also keep both SIMs active and able to receive SMS. Screen may be OFF; it does not need to stay awake.

## E. Fast response design

The server does not scan an SMS inbox on a timer. The phone sends immediately when Android delivers the bank CREDIT SMS.

Fast path:

```text
SMS broadcast -> parser -> immediate HTTPS POST (short timeout) -> DB match -> SUCCESS
```

Fallback path:

```text
Immediate network/server delay -> expedited WorkManager -> connected-network retry -> same event_id -> idempotent server processing
```

The server response can be fast only after the bank/carrier has delivered the SMS to the phone. Software cannot make the bank's SMS arrive earlier.

## F. Heartbeat/offline routing

- WorkManager periodic heartbeat: 15 minutes (Android minimum periodic interval).
- Immediate heartbeat: after Save, app resume, phone reboot/app update.
- Default server stale threshold: 25 minutes.
- An Android route that becomes stale is skipped for **new** customer route allocations.
- A valid signed bank event itself refreshes liveness immediately.
- If all healthy routes are busy/offline, the customer page waits/retries rather than assigning an unsafe route.

## G. Payment-success authority

Automatic SUCCESS requires trusted server-side evidence from the registered SIM route:
- authenticated Device ID + HMAC signature + fresh timestamp + nonce
- active mapped route
- expected bank family/sender
- exact receiving account last-4
- exact customer payable amount
- valid UTR/RRN/reference
- UTR not previously used
- valid payment time window
- exactly one eligible pending transaction

Customer browser state, QR display, customer claim, screenshot and OTP are not enough to create SUCCESS.

## H. Missing/delayed SMS

If the customer's bank debits them but the receiving bank CREDIT SMS is delayed/missing:
- do not mark FAILED immediately based on absence of SMS;
- keep the transaction under verification/reconciliation according to the existing pending/review rules;
- bank statement/CSV/MT940 reconciliation remains the accounting fallback;
- never ask the customer to pay again while the first payment is still under verification.

## I. Go-live test — do not skip

1. Verify all 10 SIM logical devices heartbeat READY.
2. Verify QR-01..QR-10 each maps to exactly one correct SIM device/account.
3. Make one permitted small live payment on each route.
4. Confirm correct SIM receives the CREDIT SMS and only the intended payment becomes SUCCESS.
5. Open two customer pages and enter the same amount before either pays. Confirm two different routes/QRs are assigned.
6. Pay them in reverse order. Confirm each customer still receives only their own success.
7. Switch one phone to airplane mode long enough to exceed liveness threshold; confirm its two routes are skipped for new payments after stale detection.
8. Restore network and Send Heartbeat Now; confirm the two routes return READY.
9. Send/receive an OTP/debit SMS and confirm it does not create a payment event.
10. Replay the same UTR/event and confirm it cannot create a second SUCCESS.
11. Turn mobile data/Wi-Fi off, receive a valid credit, restore network and confirm queued retry uploads the same event once.
12. Reboot a phone and confirm heartbeat/retry scheduling restores.

## J. Security operations

- Never put live Device Secrets in source code, APK resources, screenshots or documentation.
- Admin secrets are shown once; store them in an approved password manager/offline secure record.
- If a phone is lost, disable both logical devices for that phone in Admin immediately and issue new credentials to the replacement phone.
- Use HTTPS only.
- Keep server `.env` outside shared ZIPs/backups when possible.
- Keep server/database backups encrypted and access controlled.

## K. Rollback

Set `MULTI_QR_ROUTING_ENABLED=false`. The additive schema can remain. Android devices can stay registered but no new payments will use Priority-1 route allocation until it is enabled again.

## L. Production package / one-command server verification (2026-10-31 hardening)

Use the clean release ZIP only. It intentionally contains no completed `.env`, runtime logs/backups, duplicate `Dual Sim` source, Android build cache or stale APK.

On the target server:

```bash
# first installation only
bash deploy/PHONE_RELAY_SERVER_INSTALL.sh --init-env
# edit .env and replace every CHANGE_ME_* value

# install/upgrade verification
bash deploy/PHONE_RELAY_SERVER_INSTALL.sh
```

The installer verifies PHP 8.1+, PDO MySQL/OpenSSL/cURL, HTTPS/security flags, writable storage and MySQL connectivity; backs up `.env`; applies additive schema; runs regression verification; and reports relay health. It never auto-enables Multi-QR.

After all 10 SIM identities and 10 QR routes are healthy and controlled live payments pass:

```bash
php tools/go_live_gate.php
php tools/go_live_gate.php --enable
```

`--enable` makes a timestamped `.env` backup and atomically changes only `MULTI_QR_ROUTING_ENABLED` after the strict gate succeeds.
