# cPanel — YEEDIPAY unified production deployment

All YEEDIPAY hosts use the **same document root** because root `index.php` selects Admin / Super Admin / Customer / SMS by hostname.

Example document root:

`public_html/YeediPayment/portals`

That folder contains the clean release (`index.php`, `.htaccess`, `admin/`, `customer/`, `super-admin/`, `app/`, `tools/`, etc.). The completed `.env` exists only on the server and is not shipped in the ZIP.

## 1. Domains / subdomains

Point each host to the exact same document root:

| Host | Document root |
|---|---|
| `admin.yeedipay.in` | `public_html/YeediPayment/portals` |
| `superadmin.yeedipay.in` | `public_html/YeediPayment/portals` |
| `customer.yeedipay.in` | `public_html/YeediPayment/portals` |
| `pay.yeedipay.in` (optional alias) | `public_html/YeediPayment/portals` |
| `sms-demo.yeedipay.in` | `public_html/YeediPayment/portals` |

Enable AutoSSL/HTTPS for every hostname actually used.

## 2. PHP requirements

Use PHP 8.1+ and enable at least: PDO, `pdo_mysql`, OpenSSL and cURL. Apache `mod_rewrite` must be available and `.htaccess` overrides enabled by the host.

## 3. First install

After uploading the clean package, use cPanel Terminal/SSH:

```bash
cd /home/ACCOUNT/public_html/YeediPayment/portals
bash deploy/PHONE_RELAY_SERVER_INSTALL.sh --init-env
nano .env   # or cPanel File Manager editor: replace every CHANGE_ME_* value
bash deploy/PHONE_RELAY_SERVER_INSTALL.sh
```

For an existing live installation, preserve its existing `.env` and uploaded/runtime storage, replace application files with the clean release, then run only the final install command. The installer backs up `.env` again before schema changes.

## 4. MySQL

Create/assign the cPanel MySQL database/user before running the installer. The installer runs `php bin/install.php` to create/verify the base schema idempotently, then applies the relay/Multi-QR additive schema guards. A manual phpMyAdmin import is therefore optional, not required.

## 5. Cron

Run the worker every minute (adjust `/usr/bin/php` and account path to your host):

```cron
* * * * * /usr/bin/php /home/ACCOUNT/public_html/YeediPayment/portals/cron/worker.php >/dev/null 2>&1
```

## 6. Go-live

The install script intentionally leaves `MULTI_QR_ROUTING_ENABLED=false`. Configure all five phones / ten SIMs and ten QR mappings, perform controlled live payments, then run:

```bash
php tools/go_live_gate.php
php tools/go_live_gate.php --enable
```

The second command refuses to enable routing unless the strict 10-SIM/10-QR gate passes.
