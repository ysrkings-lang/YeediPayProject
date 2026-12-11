# YEEDIPAY 5-Phone / 10-SIM / 10-QR — Final Server + Android Source

This release combines Priority-1 exact-amount Multi-QR routing with a Dual-SIM Android bank-credit relay.

Customer flow:
`Amount typed -> automatic QR -> exact-amount payment -> bank CREDIT SMS -> correct phone/SIM relay -> HMAC server match -> automatic SUCCESS`.

Key rules:
- 5 Android phones x 2 SIM slots = up to 10 independently identifiable receiving routes.
- Same amount collision changes the receiving QR/route, never the customer's amount.
- No Generate QR button.
- No I Have Paid button.
- Android route must be heartbeat-healthy before the allocator gives it to a new customer.
- Raw SMS/OTP/PIN data never goes to the server; payment engine receives CREDIT metadata only.
- App configuration is protected by 6-digit MPIN; five wrong attempts cause a temporary lock.
- Android secrets are stored using Android Keystore-backed AES-GCM.
- Fast path posts immediately from SMS_RECEIVED; WorkManager retries transient network/server failures.

Deploy in this order:
1. Back up server files + MySQL.
2. Merge server patch while preserving live `.env` and storage.
3. `php tools/apply_phone_relay_schema.php`
4. Keep `MULTI_QR_ROUTING_ENABLED=false`.
5. Admin -> Bank SMS -> create PHONE-01..PHONE-05 dual-SIM pairs.
6. Build/install the Android app from `android-dual-sim-relay/` and configure both SIM credentials on each phone.
7. Set battery/background permissions; send heartbeats.
8. Map all 10 QRs to their exact logical SIM devices/accounts.
9. `php tools/phone_relay_health_check.php`
10. `bash tools/verify_phone_relay_build.sh`
11. Run controlled route and same-amount live tests.
12. Only then set `MULTI_QR_ROUTING_ENABLED=true`.

Full instructions: `docs/FINAL_5_PHONE_10_SIM_DEPLOYMENT.md`.
Android build/setup: `android-dual-sim-relay/README_BUILD.md`.

## Production-hardened deployment addendum

For a new server, start with `bash deploy/PHONE_RELAY_SERVER_INSTALL.sh --init-env`, fill the generated `.env`, then rerun the installer. For an upgrade, preserve the server's existing `.env` and storage and run the installer directly. The final traffic switch is guarded by `php tools/go_live_gate.php` / `php tools/go_live_gate.php --enable` and requires the full 10-SIM/10-QR healthy mapping.
