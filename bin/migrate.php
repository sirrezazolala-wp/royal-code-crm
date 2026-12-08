<?php

declare(strict_types=1);

/*
 * اجرای مهاجرت‌های جدید از خط فرمان:  php bin/migrate.php
 * روی هاست بدون SSH می‌توانید همین فایل را یک‌بار از بخش Cron Jobs سی‌پنل اجرا کنید.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این فایل فقط از خط فرمان اجرا می‌شود.');
}

require __DIR__ . '/../app/bootstrap.php';

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Migrator;

$applied = Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
echo $applied === []
    ? "هیچ مهاجرت جدیدی وجود نداشت.\n"
    : 'مهاجرت‌های اعمال‌شده: ' . implode(', ', $applied) . "\n";
if (($backup = Migrator::lastBackup()) !== null) {
    echo 'پشتیبان پایگاه داده: ' . $backup . "\n";
}
