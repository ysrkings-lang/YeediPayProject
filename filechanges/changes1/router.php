<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (preg_match('#^/storage(?:/|$)#i', $uri)) {
    require __DIR__ . '/index.php';
    return true;
}
$file = __DIR__ . $uri;
// Same rule as .htaccess: only the public asset folders are served as plain files. Everything else
// (source, .env, SQL, tests, backups) goes through index.php, so `php -S ... router.php` cannot leak it.
if ($uri !== '/' && is_file($file) && preg_match('#^/(admin/public|customer/public|super-admin/public|image|video)/#', $uri) && !preg_match('#(^|/)\.#', $uri) && !preg_match('#\.php$#i', $uri)) {
    return false;
}
if ($uri !== '/' && is_dir($file)) {
    $index = rtrim($file, '/\\').DIRECTORY_SEPARATOR.'index.html';
    if (is_file($index)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($index);
        return true;
    }
}

require __DIR__ . '/index.php';