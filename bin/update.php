<?php

declare(strict_types=1);

/*
 * بهروزرسانی از خط فرمان:
 *   php bin/update.php                 وضعیت نسخه و مهاجرت‌های در انتظار
 *   php bin/update.php apply <zip>     آماده‌سازی بسته و جایگزینی فایل‌ها
 *   php bin/update.php database        اجرای مهاجرت‌های پایگاه داده
 *   php bin/update.php restore <dir>   بازگردانی فایل‌ها از پشتیبان
 *   php bin/update.php restore-db <file> بازگردانی پایگاه داده از پشتیبان
 *
 * روی هاست بدون SSH از صفحه «به‌روزرسانی» در پنل استفاده کنید.
 */

use RoyalCrm\Core\Database;
use RoyalCrm\Core\DatabaseBackup;
use RoyalCrm\Core\Migrator;
use RoyalCrm\Core\Updater;

$root = dirname(__DIR__);
$arguments = array_slice($argv, 1);
$command = $arguments[0] ?? 'status';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این فایل فقط از خط فرمان اجرا می‌شود.');
}

require $root . '/app/autoload.php';

try {
    if ($command === 'apply') {
        Updater::assertAutoUpdatesEnabled($root);
        $zip = $arguments[1] ?? '';
        if ($zip === '' || !is_file($zip)) {
            exit('مسیر فایل ZIP را بدهید: php bin/update.php apply /path/to/package.zip' . PHP_EOL);
        }
        $manifest = Updater::fetchManifest($root);
        Updater::saveManifest($root, $manifest);
        $version = Updater::stage($root, $zip, $manifest);
        $result = Updater::apply($root);
        echo 'فایل‌های نسخه ' . $version . ' جایگزین شد (' . $result['files'] . ' فایل).' . PHP_EOL;
        echo 'پشتیبان فایل‌های قبلی: ' . $result['backup'] . PHP_EOL;
        echo 'گام بعدی: php bin/update.php database' . PHP_EOL;
        exit(0);
    }

    if ($command === 'restore') {
        $from = $arguments[1] ?? '';
        if ($from === '') {
            exit('پوشه پشتیبان را بدهید: php bin/update.php restore storage/backups/files-...' . PHP_EOL);
        }
        $result = Updater::restore($root, $from);
        echo 'فایل‌ها بازگردانی شدند (' . $result['files'] . ' فایل).' . PHP_EOL;
        echo 'از وضعیت فعلی هم پشتیبان گرفته شد: ' . $result['backup'] . PHP_EOL;
        exit(0);
    }

    // status، database و restore-db به تنظیمات و پایگاه داده نیاز دارند
    require $root . '/app/bootstrap.php';

    if ($command === 'restore-db') {
        $backup = $arguments[1] ?? '';
        if ($backup === '') {
            exit('مسیر نسبی پشتیبان را بدهید: php bin/update.php restore-db storage/backups/database-....jsonl.gz' . PHP_EOL);
        }
        DatabaseBackup::restore(Database::pdo(), ROOT_PATH, $backup);
        echo 'پایگاه داده از پشتیبان بازگردانی شد: ' . $backup . PHP_EOL;
        exit(0);
    }

    if ($command === 'database') {
        $applied = Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
        echo $applied === []
            ? 'مهاجرت جدیدی نبود؛ پایگاه داده به‌روز است.' . PHP_EOL
            : 'مهاجرت‌های اجراشده: ' . implode(', ', $applied) . PHP_EOL;
        if (($backup = Migrator::lastBackup()) !== null) {
            echo 'پشتیبان پایگاه داده: ' . $backup . PHP_EOL;
        }
        exit(0);
    }

    echo 'نسخه فایل‌ها: ' . Updater::currentVersion(ROOT_PATH) . PHP_EOL;
    $pending = Migrator::pending(Database::pdo(), ROOT_PATH . '/database/migrations');
    echo $pending === []
        ? 'مهاجرت در انتظار: هیچ' . PHP_EOL
        : 'مهاجرت در انتظار: ' . implode(', ', $pending) . PHP_EOL;
    echo 'بسته آماده نصب: ' . (Updater::stagedVersion(ROOT_PATH) ?? 'هیچ') . PHP_EOL;
    $backups = Updater::backups(ROOT_PATH);
    echo 'آخرین پشتیبان فایل‌ها: ' . ($backups[0] ?? 'هیچ') . PHP_EOL;
    $databaseBackups = DatabaseBackup::backups(ROOT_PATH);
    echo 'آخرین پشتیبان پایگاه داده: ' . ($databaseBackups[0] ?? 'هیچ') . PHP_EOL;
} catch (Throwable $e) {
    exit('خطا: ' . $e->getMessage() . PHP_EOL);
}
