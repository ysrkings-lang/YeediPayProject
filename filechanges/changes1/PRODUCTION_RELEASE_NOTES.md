# YEEDIPAY 5-Phone / 10-SIM — Production Hardened Release Notes

Build date: 2026-10-31

## What was corrected
- Added complete production environment template with secure defaults and missing Bank-SMS timing/mail/mobile settings.
- Added fail-closed `tools/production_preflight.php` for PHP version/extensions, HTTPS/security flags, storage and MySQL connectivity.
- Added strict `tools/go_live_gate.php`: requires at least 10 READY Android SIM identities, exactly 10 enabled/healthy QR routes, 10 distinct SIM device rows and no duplicate physical endpoints before `--enable` can switch Multi-QR on.
- Go-live `--enable` backs up `.env` and atomically changes only `MULTI_QR_ROUTING_ENABLED`.
- Corrected Apache/Nginx examples to the actual unified root-router architecture; Nginx executes only root `index.php` as PHP.
- Hardened server install/upgrade script: secure `.env`, storage creation, production preflight, base schema install, relay/Multi-QR schema guards, regressions and health report.
- Added disposable Docker/MariaDB laptop integration harness for DB-dependent tests.
- Added deterministic clean-release builder and verifier. Release ZIP excludes live `.env`, runtime logs/backups, duplicate/old source trees, stale APK/keystores, Android build cache and heavy E2E artifacts.
- Canonical Android source is only `android-dual-sim-relay/`, HTTPS-only (`usesCleartextTraffic=false`). No APK is shipped; build/sign a fresh release APK.

## Fresh server deployment
```bash
bash deploy/PHONE_RELAY_SERVER_INSTALL.sh --init-env
# edit .env and replace every CHANGE_ME_* value
bash deploy/PHONE_RELAY_SERVER_INSTALL.sh
```

Then configure PHONE-01..PHONE-05 (two unique SIM identities each), heartbeat all 10 routes, map QR-01..QR-10, run controlled live payments, and execute:

```bash
php tools/go_live_gate.php
php tools/go_live_gate.php --enable
```

## Existing server upgrade
Preserve the live server `.env` and runtime/uploads. Replace application files with the clean release, then run:

```bash
bash deploy/PHONE_RELAY_SERVER_INSTALL.sh
```

The script backs up `.env` before schema work and requires routing to remain OFF during this provisioning/install pass.

## Laptop real-MySQL integration test
With Docker Desktop/Engine + Compose v2:

```bash
bash deploy/integration/run.sh
```

This starts a disposable `yeedipay_integration` MariaDB database, imports `database/schema.sql`, applies relay schema guards and runs DB-dependent tests. It does not use the production database.

## Verification boundary
Static/source/regression and clean-release integrity checks are run by the release build. This build environment does not have Docker, `pdo_mysql`, cURL PHP extension, Android SDK, or the physical 5-phone/10-SIM hardware, so real MySQL container execution, signed APK compilation and live bank/SIM UAT must be performed on the developer laptop/server/phones before traffic is enabled. The included preflight and strict go-live gate are designed to block unsafe promotion.

## Smart UPI Router patch — 2026-10-31
- Working merchant QR payload is now canonical: original merchant/acquirer fields, parameter order and encoding are preserved.
- For unsigned QR payloads, only `am` is changed for the current payment amount; server local references are not injected into the bank QR payload.
- Signed/tamper-protected QR payloads are never modified.
- Added `UpiAppRouter` with Android package-specific intents for PhonePe, Google Pay, Paytm and BHIM plus generic UPI fallback.
- Payment page now uses one exact UPI payload for both the rendered QR and app launch routes.
- Launch cascade: selected app intent -> generic Android UPI intent -> raw `upi://` -> same visible QR. The cascade stops when the external UPI app actually takes focus.
- Browser/app return does not mark payment paid; existing server polling and verified bank-credit SMS matching remain the only SUCCESS authority.
