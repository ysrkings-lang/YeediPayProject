# YEEDIPAY Dual-SIM Phone Relay + Auto-QR Final Design

Date: 2026-10-28

## Goal
Run YEEDIPAY without requiring a GSM box by using 5 Android dual-SIM phones as 10 independently routable payment-confirmation channels, while retaining GSM gateway compatibility.

## Customer flow
1. Customer types exact amount.
2. After 650 ms debounce, server creates a PENDING payment automatically; there is no Generate QR button.
3. Multi-QR allocator chooses a healthy free receiving route. Same exact amount on another route causes route rotation, not amount mutation.
4. Customer pays exact displayed amount.
5. Bank credit SMS reaches the SIM assigned to that route.
6. Android Relay identifies SIM slot, bank sender, exact receiving-account last-4, amount and UTR/RRN, then posts only safe parsed credit metadata to YEEDIPAY over HTTPS.
7. Server verifies HMAC, timestamp, nonce, route device, account last-4, amount, UTR uniqueness and payment window.
8. Exactly one candidate -> SUCCESS; ambiguous/unmatched -> REVIEW/UNMATCHED, never fake success.
9. Customer page polls every 1 second and changes automatically to SUCCESS; no I Have Paid button.

## Phone architecture
- 5 Android phones, each with SLOT1 and SLOT2 route profiles = 10 logical routes.
- Each SIM slot gets its own YEEDIPAY logical SMS Device ID and secret so existing server-side route matching remains isolated.
- Route credentials are stored encrypted with Android Keystore.
- Incoming SMS broadcast wakes the app; fast sender attempts immediate upload first, then WorkManager persistent retry if network/server is unavailable.
- Periodic heartbeat is 15 minutes (Android WorkManager minimum), plus immediate heartbeat on Save, app resume, boot, and package update.
- Server skips Android routes whose heartbeat is stale.
- Battery-optimization settings helper is included; Android cannot truthfully guarantee that a process will never be killed, so correctness must not depend on a continuously running process.

## Security
- HTTPS only; cleartext traffic disabled in Android.
- HMAC-SHA256 per logical SIM route, with timestamp + nonce + exact body.
- Server replay nonce table and 5-minute timestamp window.
- Raw SMS and OTP digits never leave phone. OTP/debit/request/refund/non-final alerts are ignored by payment relay.
- Secrets are encrypted with Android Keystore and are never displayed after saving.
- App UI requires local MPIN after initial setup; FLAG_SECURE blocks screenshots of configuration screens.
- 5 failed MPIN attempts trigger temporary local lockout.
- No production secrets in ZIP or source.

## Server route health
- bank_sms_devices gains source_type, heartbeat_required and last_heartbeat_at.
- Android SIM routes use source_type=ANDROID and heartbeat_required=1.
- GSM/legacy routes can keep heartbeat_required=0.
- Multi-QR allocator treats stale Android route as unavailable.
- Any authenticated credit event also refreshes device health.

## Go-live constraint
A route becomes eligible only after correct QR -> logical SMS device/account mapping and a fresh Android heartbeat. Live bank SMS/UPI behavior must be verified with controlled payments before normal traffic.
