<?php

declare(strict_types=1);

/*
 * فقط برای وقتی که Document Root روی همین پوشه پروژه است، یا پروژه در
 * زیرپوشه‌ای از public_html است و آدرس برنامه /crm است.
 *
 * حالت توصیه‌شده: Document Root = پوشه public؛ در آن حالت آدرس نصب
 * https://<دامنه>/install.php است و این فایل استفاده نمی‌شود.
 */

// فایل‌های عمومی (CSS، فونت) زیر public هستند؛ asset() با این ثابت
// مسیر درست می‌سازد.
define('ROOT_PUBLIC_SHIM', true);

if (!is_file(__DIR__ . '/public/install.php')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo 'فایل public/install.php نیست؛ نسخه جدید ناقص آپلود شده است. کل پوشه پروژه را دوباره آپلود کنید.';
    exit;
}

require __DIR__ . '/public/install.php';
