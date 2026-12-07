<?php

declare(strict_types=1);

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>نسخه PHP پشتیبانی نمی‌شود</title><body style="font-family:Tahoma,sans-serif;padding:24px;line-height:2">'
        . '<h1>نسخه PHP پشتیبانی نمی‌شود</h1>'
        . '<p>این برنامه به PHP ۸.۲ یا بالاتر نیاز دارد. نسخه فعال این مسیر: <b>' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</b>.</p>'
        . '<p>در cPanel، نسخه PHP دامنه را روی ۸.۲ یا جدیدتر تنظیم کنید. در صورت نبودن این گزینه، با پشتیبانی هاست تماس بگیرید.</p>'
        . '</body></html>';
    exit;
}

// تنها نقطه ورود. دامنه یا زیردامنه باید به پوشه public اشاره کند.
$bootstrap = __DIR__ . '/../app/bootstrap.php';

if (!is_file($bootstrap)) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo 'فایل app/bootstrap.php نیست؛ نسخه جدید ناقص آپلود شده است. کل پوشه پروژه را دوباره آپلود کنید.';
    exit;
}

try {
    require $bootstrap;
} catch (Throwable $e) {
    if (PHP_SAPI !== 'cli-server') {
        throw $e; // در هاست، bootstrap خودش صفحه خطا را نشان می‌دهد
    }
    // روی سرور داخلی PHP، متن خطا نمایش داده می‌شود تا صفحه سفید نباشد.
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<pre style="direction:ltr;white-space:pre-wrap;padding:16px">'
        . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>';
    exit;
}

RoyalCrm\Core\Session::start();

require __DIR__ . '/../app/routes.php';
