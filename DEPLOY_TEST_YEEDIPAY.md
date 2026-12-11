# Deploy YEEDIPAY on https://test.yeedipay.in

Single HTTPS domain for Admin, Super Admin, customer portal, pay links, APIs, and SMS demo (`/sms`). No `admin.`, `customer.`, `pay.`, or `superadmin.` subdomains.

## 1. DNS and TLS

- Point **test.yeedipay.in** A/AAAA record to the server.
- Install a valid TLS certificate (Let’s Encrypt or provider).
- Apache: use `deploy/apache-vhosts.conf.example` — **DocumentRoot = project root** (folder containing `index.php`).

## 2. Upload files

Upload the project tree **except**:

| Exclude | Reason |
|---------|--------|
| `.env` | Create on server with production secrets |
| `_backup_*` | Dev snapshots |
| `storage/logs/*` | Runtime logs (keep empty `storage/logs/` folders or run `php bin/logs.php init`) |
| `tests/` | Not needed in production |
| `video/*.mp4` | Large demo media (optional) |

Ensure the web user can write **`storage/`** (logs, uploads, sessions if file-based).

## 3. Production `.env`

On the server:

```bash
cp .env.example .env
# Edit .env: DB_*, APP_KEY, mail/SMS keys as needed — do not commit .env
```

Required public URLs (already in `.env.example`):

```ini
APP_ENV=production
SESSION_COOKIE_SECURE=true
ADMIN_PUBLIC_URL=https://test.yeedipay.in
SUPER_ADMIN_PUBLIC_URL=https://test.yeedipay.in
PAY_PUBLIC_URL=https://test.yeedipay.in
SMS_DEMO_PUBLIC_URL=https://test.yeedipay.in/sms
```

## 4. Install database and admin

```bash
cd /path/to/yeedipay
php bin/install.php
php bin/create_admin.php admin 'YourStrongPassword12+'
php tools/apply_phone_relay_schema.php
php bin/health_check.php
```

Create Super Admin users from Admin if your process requires a separate super-admin account.

## 5. Cron worker

Every minute (adjust PHP path):

```cron
* * * * * /usr/bin/php /path/to/yeedipay/cron/worker.php >/dev/null 2>&1
```

Optional nightly DB backup (if `bin/backup_mysql.sh` is configured):

```cron
15 2 * * * /bin/sh /path/to/yeedipay/bin/backup_mysql.sh >/dev/null 2>&1
```

## 6. Smoke-test URLs

| Check | URL |
|-------|-----|
| Health | https://test.yeedipay.in/health |
| Admin login | https://test.yeedipay.in/admin/login |
| Super Admin | https://test.yeedipay.in/super-admin/login |
| Customer login | https://test.yeedipay.in/login |
| Pay link | https://test.yeedipay.in/p/CUST0001 |
| SMS demo | https://test.yeedipay.in/sms |

## 7. Android bank relay (PHONE-01)

1. **Admin** → **Bank credit SMS** → create **Android Dual-SIM** pair or single device (e.g. **PHONE-01**). Copy **Device ID** and **HMAC secret** (shown once).
2. On the phone app: endpoint  
   `https://test.yeedipay.in/api/bank-relay/webhook_bank_sms.php`  
   Paste Device ID, secret, bank, and registered **account last-4** per SIM.
3. Tap **Send Heartbeat Now** (or wait for periodic heartbeat).
4. On the server:

```bash
php bin/logs.php tail relay 10
```

Expect a line like **`heartbeat`** with `"outcome":"ok"`. If rejected, read **`fix`** in `storage/logs/relay/` or `security/` and the app **last status** (wrong secret, wrong URL, or clock skew).

5. End-to-end pay test: open a pending payment on `https://test.yeedipay.in/p/CUSTxxxx`, pay matching UPI amount, confirm credit SMS on the correct SIM → `storage/logs/payment/` should show **payment confirmed (PAID)**.

## 8. Apache `.htaccess`

The root `.htaccess` redirects HTTP→HTTPS (except localhost/LAN), routes all app URLs through `index.php`, and blocks web access to `.env`, `storage/`, `_backup_*/`, `tests/`, `tools/`, and `*.sql`.

## Not verified without live server

- TLS certificate paths in `deploy/apache-vhosts.conf.example`
- MySQL credentials, mail/SMS provider, Razorpay webhooks
- Whether hosting allows `AllowOverride All` and `mod_rewrite`
- Play Store / rebuilt APK with updated endpoint hint (rebuild after Java changes)
