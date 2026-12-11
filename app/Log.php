<?php
declare(strict_types=1);

/**
 * Structured, per-category application logs.
 *
 * One line per event:
 *   2026-10-29 13:39:35 IST | info | auth | 9c5725a6-0305-4dd7-90e9-669367062a29 | sign-in success | {"method":"password","customer_id":2344,"outcome":"success"}
 *   time (APP_TIMEZONE) | level | category | request id | message | JSON context
 *
 * Every category has its own folder with one file per day:
 *   storage/logs/<category>/<category>-YYYY-MM-DD.log
 *
 * Logging must never break a request: every method swallows its own failures.
 * Secrets (passwords, tokens, signatures, OTPs, API keys...) are redacted automatically.
 *
 * Env: LOG_LEVEL (debug|info|warning|error, default info), LOG_RETENTION_DAYS (default 90).
 */
final class Log {
    /** Category => what it records. Each one gets its own folder under storage/logs. */
    public const CATEGORIES = [
        'auth'     => 'Sign-in / sign-out, failed and blocked logins, customer session creation',
        'payment'  => 'Payment created, customer confirmation, cancelled, confirmed (PAID)',
        'relay'    => 'Bank SMS relay: phone/GSM heartbeats, credit SMS received, match result',
        'admin'    => 'Every admin action (banks, customers, routing, settings) with the actor',
        'api'      => 'Merchant / client API requests and outcomes',
        'webhook'  => 'Outbound webhook deliveries and incoming gateway webhooks',
        'sms'      => 'Outbound SMS (OTP / payment notices) send results',
        'support'  => 'Support tickets and replies',
        'security' => 'CSRF failures, bad signatures, stale/replayed requests, rate-limit blocks, rejected input',
        'http'     => 'Access log: method, path, status, duration',
        'error'    => 'Uncaught exceptions and failures',
        'system'   => 'Cron / worker / housekeeping',
    ];

    private const LEVELS = ['debug' => 10, 'info' => 20, 'warning' => 30, 'error' => 40];
    private const SECRET_KEY = '/pass(word)?|secret|token|signature|api[_-]?key|otp|csrf|authorization|cookie|\bpin\b|mpin|cvv|card/i';

    private static ?string $requestId = null;
    private static float $startedAt = 0.0;

    // ---- public API -------------------------------------------------------------------------

    public static function debug(string $category, string $message, array $context = []): void { self::log('debug', $category, $message, $context); }
    public static function info(string $category, string $message, array $context = []): void { self::log('info', $category, $message, $context); }
    public static function warning(string $category, string $message, array $context = []): void { self::log('warning', $category, $message, $context); }
    public static function error(string $category, string $message, array $context = []): void { self::log('error', $category, $message, $context); }

    /** Legacy entry point (kept so existing callers keep working): channel => category. */
    public static function write(string $channel, string $event, array $context = []): void {
        $map = ['request' => ['error', 'error'], 'client_api' => ['api', 'warning']];
        [$category, $level] = $map[$channel] ?? [$channel, 'info'];
        self::log($level, $category, str_replace('_', ' ', $event), $context);
    }

    public static function safeThrowable(Throwable $e): string {
        return $e->getMessage();
    }

    /** One id per request (UUID v4) so every line written while handling it can be correlated. */
    public static function requestId(): string {
        if (self::$requestId === null) {
            $b = random_bytes(16);
            $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
            $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
            self::$requestId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
        }
        return self::$requestId;
    }

    /** Called once from bootstrap: sets the request id header and the access-log shutdown hook. */
    public static function boot(): void {
        self::$startedAt = microtime(true);
        if (PHP_SAPI === 'cli') return;
        if (!headers_sent()) header('X-Request-Id: '.self::requestId());
        register_shutdown_function([self::class, 'accessLog']);
    }

    public static function accessLog(): void {
        try {
            $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            // Noise control: static files at debug, the 1-second payment status poll at debug.
            $quiet = (bool)preg_match('#^/(assets|image|video|favicon)|\.(css|js|png|jpg|ico|svg|woff2?)$#i', $path)
                || (bool)preg_match('#^/pay/[A-Za-z0-9]+/status$#', $path);
            $status = http_response_code() ?: 200;
            $level = $quiet ? 'debug' : ($status >= 500 ? 'error' : ($status >= 400 ? 'warning' : 'info'));
            self::log($level, 'http', ($_SERVER['REQUEST_METHOD'] ?? 'GET').' '.$path, [
                'status' => $status,
                'ms' => (int)round((microtime(true) - self::$startedAt) * 1000),
                'ip' => client_ip(),
            ]);
            self::pruneOncePerDay();
        } catch (Throwable $e) {
            // never break the response
        }
    }

    /** Delete log files older than LOG_RETENTION_DAYS (default 90). */
    public static function prune(?int $days = null): int {
        $days = $days ?? max(1, (int)Env::get('LOG_RETENTION_DAYS', '90'));
        $cutoff = time() - $days * 86400;
        $removed = 0;
        foreach (array_keys(self::CATEGORIES) as $cat) {
            foreach (glob(self::dir().'/'.$cat.'/'.$cat.'-*.log') ?: [] as $file) {
                if (@filemtime($file) !== false && filemtime($file) < $cutoff && @unlink($file)) $removed++;
            }
        }
        return $removed;
    }

    /** Create every category folder (used by bin/init_logs.php so the folders exist up front). */
    public static function ensureFolders(): array {
        $made = [];
        foreach (array_keys(self::CATEGORIES) as $cat) {
            $d = self::dir().'/'.$cat;
            if (!is_dir($d) && @mkdir($d, 0775, true)) $made[] = $cat;
        }
        return $made;
    }

    // ---- internals --------------------------------------------------------------------------

    private static function dir(): string {
        $custom = trim((string)Env::get('LOG_DIR', ''));
        return $custom !== '' ? rtrim($custom, '/\\') : YEEDIPAY_ROOT.'/storage/logs';
    }

    private static function log(string $level, string $category, string $message, array $context): void {
        try {
            $min = self::LEVELS[strtolower((string)Env::get('LOG_LEVEL', 'info'))] ?? self::LEVELS['info'];
            if ((self::LEVELS[$level] ?? 20) < $min) return;
            $category = preg_replace('/[^a-z0-9_-]/', '', strtolower($category)) ?: 'system';
            if (in_array($category, ['auth', 'security'], true) && PHP_SAPI !== 'cli' && !isset($context['ip'])) {
                $context['ip'] = client_ip();
            }
            $dir = self::dir().'/'.$category;
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $json = $context ? json_encode(self::clean($context), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : '{}';
            $line = date('Y-m-d H:i:s T').' | '.$level.' | '.$category.' | '.self::requestId().' | '
                .self::oneLine($message).' | '.($json !== false ? $json : '{}');
            @file_put_contents($dir.'/'.$category.'-'.date('Y-m-d').'.log', $line.PHP_EOL, FILE_APPEND | LOCK_EX);
        } catch (Throwable $e) {
            // logging must never break the request
        }
    }

    private static function oneLine(string $s): string {
        return self::cut(trim((string)preg_replace('/[\x00-\x1f\x7f]+/', ' ', $s)), 300);
    }

    /** Redact secrets by key name and cap long values. */
    private static function clean(mixed $v, string $key = ''): mixed {
        if ($key !== '' && preg_match(self::SECRET_KEY, $key)) return '[redacted]';
        if (is_array($v)) {
            $out = [];
            foreach ($v as $k => $item) $out[$k] = self::clean($item, (string)$k);
            return $out;
        }
        if (is_string($v)) return self::cut($v, 500, true);
        if (is_object($v)) return $v::class;
        return $v;
    }

    /** Truncate to $max characters; works without the optional mbstring extension. */
    private static function cut(string $s, int $max, bool $ellipsis = false): string {
        if (function_exists('mb_strlen')) {
            return mb_strlen($s) > $max ? mb_substr($s, 0, $max).($ellipsis ? '…' : '') : $s;
        }
        return strlen($s) > $max ? rtrim(substr($s, 0, $max), "\x80..\xBF").($ellipsis ? '…' : '') : $s;
    }

    private static function pruneOncePerDay(): void {
        $marker = self::dir().'/.pruned-'.date('Y-m-d');
        if (is_file($marker)) return;
        if (!is_dir(self::dir())) @mkdir(self::dir(), 0775, true);
        @file_put_contents($marker, (string)time());
        foreach (glob(self::dir().'/.pruned-*') ?: [] as $old) if ($old !== $marker) @unlink($old);
        $n = self::prune();
        if ($n > 0) self::info('system', 'log files pruned', ['removed' => $n]);
    }
}
