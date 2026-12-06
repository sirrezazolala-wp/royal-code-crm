<?php

declare(strict_types=1);

/*
 * نصب از خط فرمان (SSH یا ترمینال لوکال):
 *   php bin/install.php
 *
 * روی هاست بدون SSH از public/install.php استفاده کنید.
 * این فایل هم مثل نصب‌کننده وب مستقل از bootstrap کار می‌کند.
 */

use RoyalCrm\Core\Installer;
use RoyalCrm\Support\ConfigFile;
use RoyalCrm\Support\ValidationException;

define('ROOT_PATH', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'RoyalCrm\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = ROOT_PATH . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این فایل فقط از خط فرمان اجرا می‌شود.');
}

function ask(string $question, string $default = ''): string
{
    echo $question . ($default === '' ? ': ' : ' [' . $default . ']: ');
    $line = fgets(STDIN);
    $value = $line === false ? '' : trim($line);
    return $value === '' ? $default : $value;
}

function ask_required(string $question): string
{
    while (true) {
        $value = ask($question);
        if ($value !== '') {
            return $value;
        }
        echo 'این مقدار الزامی است.' . PHP_EOL;
    }
}

echo 'نصب CRM رویال‌کد' . PHP_EOL . PHP_EOL;

if (Installer::isInstalled(ROOT_PATH)) {
    exit('این برنامه قبلاً نصب شده است. برای نصب دوباره، فایل config/installed.lock را پاک کنید.' . PHP_EOL);
}

$configPath = Installer::configPath(ROOT_PATH);
$existing = ConfigFile::read($configPath);
if ($existing !== null) {
    echo 'فایل config/config.php از قبل وجود دارد و تنظیمات پایگاه داده آن بازنویسی می‌شود.' . PHP_EOL;
    if (strtolower(ask('ادامه می‌دهید؟ (y/N)', 'n')) !== 'y') {
        exit('نصب لغو شد.' . PHP_EOL);
    }
}

echo PHP_EOL . 'تنظیمات پایگاه داده:' . PHP_EOL;
$db = [
    'host' => ask('میزبان', 'localhost'),
    'port' => (int) ask('پورت', '3306'),
    'name' => ask_required('نام کامل پایگاه داده'),
    'user' => ask_required('کاربر پایگاه داده'),
    'password' => ask('رمز پایگاه داده (دیده می‌شود؛ اگر ندارد خالی بگذارید)', ''),
];
$createDatabase = strtolower(ask('پایگاه داده ساخته شود اگر وجود ندارد؟ (y/N)', 'n')) === 'y';

try {
    Installer::connect($db, $createDatabase);
} catch (Throwable $e) {
    exit('اتصال به پایگاه داده برقرار نشد: ' . $e->getMessage() . PHP_EOL);
}
echo 'اتصال به پایگاه داده برقرار شد.' . PHP_EOL;

$oldApp = is_array($existing['app'] ?? null) ? $existing['app'] : [];
$basePath = ask('آدرس پایه (برای دامنه اصلی خالی)', (string) ($oldApp['base_path'] ?? ''));

echo PHP_EOL . 'اولین حساب مدیر:' . PHP_EOL;
$username = ask_required('نام کاربری (انگلیسی)');
$displayName = ask_required('نام نمایشی');
$password = ask('رمز عبور (حداقل ۱۰ نویسه)');
if ($password !== ask('تکرار رمز عبور')) {
    exit('تکرار رمز عبور یکسان نیست. دوباره اجرا کنید.' . PHP_EOL);
}

$config = $existing ?? Installer::defaultConfig($db, $basePath);
$config['db'] = $db;
if (!is_array($config['app'] ?? null)) {
    $config['app'] = [];
}
$config['app']['base_path'] = $basePath === '/' ? '' : rtrim($basePath, '/');

try {
    $adminId = Installer::install(ROOT_PATH, $config, [
        'username' => $username,
        'display_name' => $displayName,
        'password' => $password,
    ]);
} catch (ValidationException $e) {
    foreach ($e->errors as $message) {
        echo 'خطا: ' . $message . PHP_EOL;
    }
    exit(1);
} catch (Throwable $e) {
    exit('نصب انجام نشد: ' . $e->getMessage() . PHP_EOL);
}

echo PHP_EOL . 'نصب کامل شد. شناسه مدیر: ' . $adminId . PHP_EOL;
echo PHP_EOL . 'گام‌های بعدی:' . PHP_EOL;
echo '  ۱. فایل public/install.php را پاک کنید.' . PHP_EOL;
echo '  ۲. وارد برنامه شوید و از صفحه کاربران یک کارشناس بسازید.' . PHP_EOL;
echo '  ۳. پشتیبان اولیه بگیرید (docs/backup-restore.md).' . PHP_EOL;
