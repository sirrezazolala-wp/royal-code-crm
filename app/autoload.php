<?php

declare(strict_types=1);

/*
 * بارگذار خودکار کلاس‌های RoyalCrm.
 *
 * عمداً به فایل تنظیمات نیاز ندارد، چون نصب‌کننده و ابزار خط فرمان باید در
 * نصب تازه هم، پیش از ساخته شدن config/config.php، اجرا شوند.
 */

if (defined('ROYALCRM_AUTOLOAD')) {
    return;
}
define('ROYALCRM_AUTOLOAD', true);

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
