<?php

declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'RoyalCrm\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

if (!is_file(ROOT_PATH . '/config/config.php')) {
    $message = 'فایل config/config.php ساخته نشده است. از config/config.example.php یک کپی بسازید و مقادیر را تنظیم کنید.';
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    exit($message);
}

require __DIR__ . '/helpers.php';

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', config('app.debug', false) ? '1' : '0');

set_exception_handler(static function (Throwable $e): void {
    error_log((string) $e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'خطا: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    if (config('app.debug', false)) {
        echo '<pre>' . e((string) $e) . '</pre>';
        exit;
    }
    RoyalCrm\Core\View::abort(500);
});
