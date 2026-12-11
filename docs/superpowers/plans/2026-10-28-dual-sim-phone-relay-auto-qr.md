# Dual-SIM Phone Relay + Auto-QR Implementation Plan

**Goal:** Add 5-phone/10-SIM Android relay support, heartbeat-aware multi-QR allocation, automatic QR creation on amount entry, MPIN app lock, and server-ready deployment tooling.

**Architecture:** Preserve current PHP/MySQL YEEDIPAY matcher. Model each Android SIM as one existing logical bank_sms_device with its own HMAC secret, and make the Android app choose credentials by physical SIM slot. Add heartbeat health to route selection and fast immediate upload with WorkManager fallback.

**Tech Stack:** PHP 8.2+/MySQL 8+, Java Android minSdk 26/target 36, AndroidX WorkManager, Android Keystore, HMAC-SHA256.

**Spec:** docs/superpowers/specs/2026-10-28-dual-sim-phone-relay-auto-qr.md

## Tasks
1. Add heartbeat/source columns and health-aware allocator tests + server implementation.
2. Add Android-phone route provisioning/admin health UI.
3. Remove Generate QR and add 650ms auto-submit customer flow + regression test.
4. Build Dual-SIM Android Relay source with SIM routing, immediate upload, retry, heartbeat, boot restore, MPIN lock, battery-settings helper and tests/static contracts.
5. Add server deployment scripts, environment template entries, 5-phone/10-route setup guide and end-to-end acceptance checklist.
6. Run PHP/static/package verification, build clean ZIPs, scan for secrets and produce SHA256.
