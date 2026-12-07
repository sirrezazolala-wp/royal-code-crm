<?php

declare(strict_types=1);

/*
 * ورودی نصب‌کننده: https://<دامنه>/install.php
 *
 * اصل کار در app/install-page.php است تا آدرس /install هم، تا وقتی
 * config/config.php ساخته نشده، همین صفحه را نشان دهد.
 *
 * خطاهای فنی در گزارش سرور ثبت می‌شوند و جزئیات محرمانه به مرورگر فرستاده نمی‌شود.
 */

define('ROOT_PATH', dirname(__DIR__));

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>نسخه PHP پشتیبانی نمی‌شود</title><body style="font-family:Tahoma,sans-serif;padding:24px;line-height:2">'
        . '<h1>نسخه PHP پشتیبانی نمی‌شود</h1>'
        . '<p>این برنامه به PHP ۸.۲ یا بالاتر نیاز دارد. نسخه فعال این مسیر: <b>' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</b>.</p>'
        . '<p>در cPanel، نسخه PHP دامنه را روی ۸.۲ یا جدیدتر تنظیم کنید و سپس این صفحه را دوباره باز کنید. در صورت نبودن این گزینه، با پشتیبانی هاست تماس بگیرید.</p>'
        . '</body></html>';
    exit;
}

/** متن خطا را نشان می‌دهد تا صفحه ۵۰۰ خالی نباشد. */
function install_fail(string $message): void
{
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>خطای نصب</title></head>'
        . '<body style="font-family:Tahoma;padding:16px;line-height:1.8;background:#fff">'
        . '<h1 style="font-size:20px">خطای نصب</h1>'
        . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p><a href="check.php">بررسی فایل‌ها و محیط نصب</a></p>'
        . '</body></html>';
    exit;
}

// اگر نسخه ناقص آپلود شده باشد، require فایل نبوده خطای مرگبار می‌دهد که
// قابل گرفتن نیست؛ پس وجود فایل‌های اصلی پیش از require بررسی می‌شود.
$required = [
    'app/autoload.php',
    'app/install-page.php',
    'app/helpers.php',
    'app/Views/install/layout.php',
    'app/Views/install/form.php',
    'app/Views/install/installed.php',
    'app/Views/install/requirements.php',
];
$missing = [];
foreach ($required as $file) {
    if (!is_file(ROOT_PATH . '/' . $file)) {
        $missing[] = $file;
    }
}
if ($missing !== []) {
    install_fail(
        'نسخه نصب ناقص آپلود شده است. این فایل‌ها نیستند: ' . implode('، ', $missing)
        . '. کل پوشه پروژه (از جمله پوشه app) را دوباره آپلود کنید.'
    );
}

try {
    require ROOT_PATH . '/app/install-page.php';
} catch (Throwable $e) {
    error_log((string) $e);
    install_fail('نصب متوقف شد. جزئیات در گزارش خطای سرور ثبت شده است؛ فایل‌ها و پیش‌نیازهای نصب را بررسی کنید.');
}
