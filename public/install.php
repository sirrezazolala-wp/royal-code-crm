<?php

declare(strict_types=1);

/*
 * ورودی نصب‌کننده: https://<دامنه>/install.php
 *
 * اصل کار در app/install-page.php است تا آدرس /install هم، تا وقتی
 * config/config.php ساخته نشده، همین صفحه را نشان دهد.
 *
 * اگر خطایی رخ دهد، متن آن همین‌جا نمایش داده می‌شود تا روی لوکال‌هاست
 * صفحه خالی ۵۰۰ گمراه‌کننده نباشد.
 */

define('ROOT_PATH', dirname(__DIR__));

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

try {
    require __DIR__ . '/../app/install-page.php';
} catch (Throwable $e) {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>خطای نصب</title></head>'
        . '<body style="font-family:Tahoma;padding:16px;line-height:1.8;background:#fff">'
        . '<h1 style="font-size:20px">خطای نصب</h1>'
        . '<p>نصب متوقف شد. این متن را برای توسعه‌دهنده بفرست:</p>'
        . '<pre style="direction:ltr;white-space:pre-wrap;background:#f3f4f6;padding:12px;'
        . 'border-radius:8px;font-size:13px">' . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>'
        . '</body></html>';
}
