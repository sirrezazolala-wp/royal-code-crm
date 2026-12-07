<?php

declare(strict_types=1);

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
