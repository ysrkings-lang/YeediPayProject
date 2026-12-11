# YEEDIPAY logging

Every event is one line, in this format:

```
2026-10-29 13:39:35 IST | info | auth | 9c5725a6-0305-4dd7-90e9-669367062a29 | sign-in success | {"role":"customer","method":"password","customer_id":2344,"outcome":"success"}
time (APP_TIMEZONE)      | level | category | request id                           | message         | JSON context
```

* **request id** – one UUID per HTTP request. Every line written while handling that request
  (in any category) carries the same id, so you can follow one request across folders.
  It is also returned to the caller in the `X-Request-Id` response header and in relay JSON as `request_id`.
* Relay rejections log **`error_code`**, **`reason`**, and **`fix`** (what to do). The phone app shows `error` + `hint` from the same response.
* **level** – `debug`, `info`, `warning`, `error`. Set the minimum with `LOG_LEVEL` in `.env` (default `info`).
* Secrets are never written: any key containing `password`, `secret`, `token`, `signature`, `api_key`,
  `otp`, `csrf`, `authorization`, `cookie`, `pin`, `cvv`, `card` is replaced by `[redacted]`.
  Phone numbers are logged as the last 4 digits only; bank UTRs as the last 4 digits.
* Logging can never break a request: every logging call swallows its own errors.

## Folders

Each category has its own folder, one file per day: `storage/logs/<category>/<category>-YYYY-MM-DD.log`

| Folder | What you can track there |
|---|---|
| `auth/` | Admin / super-admin / customer sign-in success and failure, rate-limit blocks, sign-out, and the customer session the app creates **automatically after a successful payment** (`method: payment_auto`) |
| `payment/` | Payment created, customer pressed "I paid", cancelled, expired, **confirmed (PAID)** with reference, amount, UTR last 4 |
| `relay/` | Bank SMS from the Android phones / GSM gateway: heartbeats, credits received, match result, rejected credits |
| `admin/` | Every admin action with the actor (bank added/removed, customer created/updated, routing, settings...) |
| `api/` | Merchant / client API requests: created, status checked, rejected, failed |
| `webhook/` | Outbound webhook deliveries (delivered / failed / blocked) and incoming Razorpay webhooks |
| `sms/` | Outbound SMS (OTP, payment notices): sent or failed |
| `support/` | Support tickets created and replied to |
| `security/` | CSRF failures, bad HMAC signature, stale or replayed relay requests, unknown devices, bad merchant-API credentials, invalid Razorpay signature |
| `http/` | Access log: method, path, status, milliseconds (static files and the 1-second payment status poll are `debug` only) |
| `error/` | Uncaught exceptions and swallowed internal failures (type, message, file:line) |
| `system/` | Housekeeping (log pruning) |

## Reading the logs

```
php bin/logs.php list                 # categories, today's line count, size
php bin/logs.php tail payment 30      # last 30 lines of today's payment log
php bin/logs.php grep YDPT0001ICI...  # find one payment reference across every category
php bin/logs.php trace YDPT0001ICI...   # same, with hints if nothing found
php bin/logs.php grep bad_signature     # relay auth failures (also search error_code in JSON)
php bin/logs.php grep 9c5725a6-0305   # follow one request id across every category
php bin/logs.php init                 # create all folders up front
php bin/logs.php prune                # delete files older than LOG_RETENTION_DAYS
```

Handy examples on a server: `tail -f storage/logs/security/security-$(date +%F).log`,
`grep '"outcome":"failure"' storage/logs/auth/*.log`.

## Settings (`.env`)

| Key | Default | Meaning |
|---|---|---|
| `LOG_LEVEL` | `info` | Minimum level written (`debug` also logs static files and the payment poll) |
| `LOG_RETENTION_DAYS` | `90` | Files older than this are deleted automatically once a day |
| `LOG_DIR` | `storage/logs` | Change the log root (make sure the web user can write to it) |

`storage/logs/*` is git-ignored. On a Linux server give the web user write access:
`chown -R www-data storage/logs` (or `chmod -R 775`).

## Adding a log line in code

```php
Log::info('payment', 'payment created', ['reference' => $ref, 'customer_id' => $id, 'amount' => $amt]);
Log::warning('security', 'something suspicious', ['ip' => client_ip()]);
Log::error('error', 'could not do X', ['error' => $e->getMessage()]);
```
Categories are listed in `Log::CATEGORIES` (`app/Log.php`); add a new one there to get a new folder.
The older `Log::write($channel, $event, $context)` still works.
