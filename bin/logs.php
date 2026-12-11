<?php
declare(strict_types=1);
// Log helper.
//   php bin/logs.php init             create every category folder under storage/logs/
//   php bin/logs.php list             categories with today's line count and total size
//   php bin/logs.php tail auth [N]    last N lines (default 20) of today's file for a category
//   php bin/logs.php grep <text> [category]   search every day's files (all categories by default)
//   php bin/logs.php prune [days]     delete files older than LOG_RETENTION_DAYS (or [days])
require_once __DIR__.'/../app/bootstrap.php';
if (PHP_SAPI !== 'cli') exit("CLI only\n");

$cmd = $argv[1] ?? 'list';
$root = YEEDIPAY_ROOT.'/storage/logs';

switch ($cmd) {
    case 'init':
        $made = Log::ensureFolders();
        echo $made ? 'Created: '.implode(', ', $made)."\n" : "All category folders already exist.\n";
        break;

    case 'list':
        printf("%-10s %-8s %-10s %s\n", 'CATEGORY', 'TODAY', 'SIZE', 'WHAT IT RECORDS');
        foreach (Log::CATEGORIES as $cat => $what) {
            $today = $root.'/'.$cat.'/'.$cat.'-'.date('Y-m-d').'.log';
            $lines = is_file($today) ? count(file($today, FILE_SKIP_EMPTY_LINES)) : 0;
            $size = 0;
            foreach (glob($root.'/'.$cat.'/*.log') ?: [] as $f) $size += (int)filesize($f);
            printf("%-10s %-8d %-10s %s\n", $cat, $lines, number_format($size / 1024, 1).' KB', $what);
        }
        break;

    case 'tail':
        $cat = preg_replace('/[^a-z0-9_-]/', '', strtolower($argv[2] ?? ''));
        if (!isset(Log::CATEGORIES[$cat])) exit("Usage: php bin/logs.php tail <".implode('|', array_keys(Log::CATEGORIES)).'> [N]'."\n");
        $n = max(1, (int)($argv[3] ?? 20));
        $files = glob($root.'/'.$cat.'/'.$cat.'-*.log') ?: [];
        sort($files);
        $file = end($files);
        if (!$file) exit("No {$cat} log yet.\n");
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        echo '# '.basename($file)."\n".implode("\n", array_slice($lines, -$n))."\n";
        break;

    case 'grep':
        $needle = (string)($argv[2] ?? '');
        if ($needle === '') exit("Usage: php bin/logs.php grep <text> [category]\n");
        $cats = isset($argv[3]) ? [preg_replace('/[^a-z0-9_-]/', '', strtolower($argv[3]))] : array_keys(Log::CATEGORIES);
        foreach ($cats as $cat) {
            foreach (glob($root.'/'.$cat.'/'.$cat.'-*.log') ?: [] as $f) {
                foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    if (stripos($line, $needle) !== false) echo $line."\n";
                }
            }
        }
        break;

    case 'trace':
        $ref = strtoupper(trim((string)($argv[2] ?? '')));
        if ($ref === '') exit("Usage: php bin/logs.php trace <payment_reference>\nExample: php bin/logs.php trace YDPT0001ICI1031100334C3675C\n");
        echo "Tracing {$ref} across all log categories...\n\n";
        $found = 0;
        foreach (array_keys(Log::CATEGORIES) as $cat) {
            foreach (glob($root.'/'.$cat.'/'.$cat.'-*.log') ?: [] as $f) {
                foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    if (stripos($line, $ref) !== false) {
                        echo $line."\n";
                        $found++;
                    }
                }
            }
        }
        if ($found === 0) {
            echo "No lines found. Check payment/ for payment created and http/ for POST /p/.../start.\n";
            echo "If no relay/ lines: phone webhook never reached the server (wrong URL or GET in browser).\n";
        }
        break;

    case 'prune':
        $n = Log::prune(isset($argv[2]) ? max(1, (int)$argv[2]) : null);
        echo "Removed {$n} old log file(s).\n";
        break;

    default:
        echo "Commands: init | list | tail <category> [N] | grep <text> [category] | trace <reference> | prune [days]\n";
}
