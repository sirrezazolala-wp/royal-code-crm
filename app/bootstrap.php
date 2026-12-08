<?php

declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));

require __DIR__ . '/autoload.php';

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);

// تا نصب کامل نشده (تنظیمات ساخته نشده یا قفل نصب وجود ندارد) هر آدرسی
// صفحه نصب را نشان می‌دهد؛ مثل وردپرس. تنها استثنا /setup است که برای
// نصب دستی (بدون installer) باز می‌ماند.
$requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (!is_file(ROOT_PATH . '/config/config.php')
    || (!is_file(ROOT_PATH . '/config/installed.lock') && !str_ends_with(rtrim($requestPath, '/'), '/setup'))
) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'برنامه نصب نشده است. php bin/install.php را اجرا کنید.' . PHP_EOL);
        exit(1);
    }
    require __DIR__ . '/install-page.php';
    exit;
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');

require __DIR__ . '/helpers.php';

// آدرس پایه از همان آدرسی که صفحه با آن باز شده حساب می‌شود، نه از فایل
// تنظیمات؛ پس نیازی به عوض کردن app.base_path در config نیست.
// اگر برنامه روی /crm/public باشد، آدرس پایه /crm/public می‌شود و لینک‌ها و
// فایل‌های CSS درست می‌مانند. برای ابزار خط فرمان، همان مقدار config می‌ماند.
if (PHP_SAPI !== 'cli') {
    define(
        'APP_BASE_PATH',
        RoyalCrm\Core\Installer::basePathFromScript((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))
    );
}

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
