<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$path = dirname(__DIR__) . '/config/install.key';
if (is_file($path) || is_link($path)) {
    fwrite(STDERR, "کلید نصب از قبل وجود دارد؛ برای جلوگیری از جایگزینی ناخواسته متوقف شد.\n");
    exit(1);
}
if (!is_dir(dirname($path)) || !is_writable(dirname($path))) {
    fwrite(STDERR, "پوشه config موجود یا قابل نوشتن نیست.\n");
    exit(1);
}

$key = bin2hex(random_bytes(32));
$written = @file_put_contents($path, $key, LOCK_EX);
if ($written !== strlen($key)) {
    @unlink($path);
    fwrite(STDERR, "ساخت کلید نصب ممکن نشد.\n");
    exit(1);
}
@chmod($path, 0600);
fwrite(STDOUT, "کلید یک‌بارمصرف نصب (فقط همین‌جا نمایش داده می‌شود):\n" . $key . "\n");
