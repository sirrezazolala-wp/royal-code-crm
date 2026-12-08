<?php

declare(strict_types=1);

/*
 * صفحه نصب CRM رویال‌کد — مثل نصب وردپرس: یک فرم، یک دکمه.
 *
 * دو راه رسیدن به این صفحه:
 * - آدرس /install.php (فایل public/install.php یا شبیه آن در ریشه پروژه)
 * - آدرس /install یا هر آدرسی از برنامه، تا وقتی config/config.php ساخته نشده است
 *   (app/bootstrap.php در این حالت همین صفحه را نشان می‌دهد)
 *
 * این صفحه به فایل تنظیمات نیاز ندارد و مستقل از bootstrap کار می‌کند.
 */

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Installer;
use RoyalCrm\Support\ConfigFile;
use RoyalCrm\Support\ValidationException;
use RoyalCrm\Support\Validator;

require_once __DIR__ . '/autoload.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

session_name('royalcrm_install');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

if (!is_string($_SESSION['_install_csrf'] ?? null) || $_SESSION['_install_csrf'] === '') {
    $_SESSION['_install_csrf'] = bin2hex(random_bytes(32));
}
define('INSTALL_CSRF', (string) $_SESSION['_install_csrf']);

/* ---------- توابع کمکی ---------- */

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ins_post(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** مقدار خام فرم بدون trim؛ برای رمزها که ممکن است فاصله داشته باشند. */
function ins_raw(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

/** @param array<string, string> $errors */
function ins_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<span class="error">' . h($errors[$field]) . '</span>' : '';
}

function ins_csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . h(INSTALL_CSRF) . '">';
}

/**
 * نما را با متغیرهای داده‌شده اجرا می‌کند. نمای نصب‌کننده مستقل از View است،
 * چون View به فایل config نیاز دارد.
 *
 * @param array<string, mixed> $data
 */
function ins_partial(string $name, array $data = []): string
{
    $file = ROOT_PATH . '/app/Views/install/' . $name . '.php';
    $include = static function (string $file, array $data): void {
        extract($data, EXTR_SKIP);
        include $file;
    };
    ob_start();
    $include($file, $data);
    return (string) ob_get_clean();
}

function ins_page(string $title, string $content): void
{
    echo ins_partial('layout', [
        'title' => $title,
        'content' => $content,
        'assets' => (defined('ROOT_PUBLIC_SHIM') ? 'public/' : '') . 'assets/',
    ]);
}

/* ---------- وضعیت نصب ---------- */

$configPath = Installer::configPath(ROOT_PATH);
$requirements = Installer::requirements(ROOT_PATH);
$requirementsOk = Installer::allOk($requirements);
$existing = ConfigFile::read($configPath);
$configFileExists = is_file($configPath);
$oldApp = is_array($existing['app'] ?? null) ? $existing['app'] : [];
$oldDb = is_array($existing['db'] ?? null) ? $existing['db'] : [];

// آدرس پایه از مسیر همین صفحه: /install.php → خالی، /crm/public/install.php → /crm/public.
// وقتی صفحه از index.php بالا می‌آید (آدرس /install)، مسیر /install.php یا /index.php است.
$autoBasePath = Installer::basePathFromScript((string) ($_SERVER['SCRIPT_NAME'] ?? '/install.php'));

$pdo = null;
$dbError = null;
$installKeyPath = Installer::installKeyPath(ROOT_PATH);
$installKey = is_file($installKeyPath) && !is_link($installKeyPath)
    ? trim((string) @file_get_contents($installKeyPath))
    : '';
$authorizationReady = Installer::isValidInstallKey($installKey);
$installBlocked = !$authorizationReady;
$installed = Installer::isInstalled(ROOT_PATH);
$hasUsers = false;
if ($configFileExists && !$installed) {
    if ($existing === null || !is_array($existing['db'] ?? null)) {
        error_log('Royal CRM installer blocked: existing config is invalid or missing database settings.');
        $installBlocked = true;
    } else {
        try {
            $pdo = Database::connect($oldDb);
            $hasUsers = Installer::usersCount($pdo) > 0;
        } catch (Throwable $e) {
            error_log((string) $e);
            $dbError = 'اتصال یا بررسی پایگاه داده ممکن نشد. نصب مجدد برای جلوگیری از تغییر ناخواسته متوقف شد.';
            $installBlocked = true;
        }
    }
}

if ($hasUsers) {
    try {
        Installer::lock(ROOT_PATH);
    } catch (Throwable $e) {
        error_log((string) $e);
    }
}
$installed = $installed || $hasUsers;

$errors = [];
$fatal = null;
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

/* ---------- پردازش فرم ---------- */

if ($isPost && !$installed && !$installBlocked) {
    $token = ins_post('_token');
    if ($token === '' || !hash_equals(INSTALL_CSRF, $token)) {
        http_response_code(403);
        ins_page('درخواست نامعتبر', '<div class="alert alert-danger">توکن امنیتی معتبر نیست. صفحه را دوباره باز کنید.</div>');
        exit;
    }

    if (!$authorizationReady || !hash_equals($installKey, ins_post('install_key'))) {
        http_response_code(403);
        $errors['install_key'] = 'کلید مجوز نصب معتبر نیست؛ آن را از فایل config/install.key وارد کنید.';
    } elseif ($requirementsOk) {
        $v = new Validator();
        $host = $v->line('db_host', ins_post('db_host'), 255, true);
        $port = $v->int('db_port', ins_post('db_port') === '' ? '3306' : ins_post('db_port'), 1, 65535) ?? 3306;
        $name = $v->line('db_name', ins_post('db_name'), 64, true);
        $user = $v->line('db_user', ins_post('db_user'), 64, true);
        $basePath = ins_post('base_path');
        $basePath = $basePath === '/' ? '' : rtrim($basePath, '/');
        $dbPassword = ins_raw('db_password');

        if ($name !== null && !preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
            $v->fail('db_name', 'نام پایگاه داده فقط شامل حروف انگلیسی، عدد، خط تیره و زیرخط باشد.');
        }
        if ($basePath !== '' && (!preg_match('#^/[A-Za-z0-9._/-]*$#', $basePath) || str_contains($basePath, '..'))) {
            $v->fail('base_path', 'آدرس پایه باید با / شروع شود، بدون ..، مثلاً /crm');
        }
        if (ins_raw('password') !== ins_raw('confirm_password')) {
            $v->fail('confirm_password', 'تکرار رمز عبور یکسان نیست.');
        }

        // اگر رمز خالی مانده و همان پایگاه داده قبلی است، رمز ذخیره‌شده حفظ می‌شود.
        if ($dbPassword === '' && $oldDb !== []
            && (string) ($oldDb['host'] ?? '') === (string) $host
            && (string) ($oldDb['name'] ?? '') === (string) $name
            && (string) ($oldDb['user'] ?? '') === (string) $user
        ) {
            $dbPassword = (string) ($oldDb['password'] ?? '');
        }

        $db = [
            'host' => (string) $host,
            'port' => $port,
            'name' => (string) $name,
            'user' => (string) $user,
            'password' => $dbPassword,
        ];

        if ($v->errors() !== []) {
            $errors = $v->errors();
        } else {
            try {
                Installer::connect($db, ins_post('create_database') === '1');
            } catch (Throwable $e) {
                error_log((string) $e);
                $dbError = 'اتصال به پایگاه داده برقرار نشد. میزبان، نام پایگاه داده، کاربر و دسترسی‌ها را بررسی کنید.';
            }

            if ($dbError === null) {
                $config = $existing ?? Installer::defaultConfig($db, $basePath);
                $config['db'] = $db;
                if (is_array($config['app'] ?? null)) {
                    $config['app']['base_path'] = $basePath;
                }

                try {
                    Installer::install(ROOT_PATH, $config, [
                        'username' => ins_post('username'),
                        'display_name' => ins_post('display_name'),
                        'password' => ins_raw('password'),
                    ]);

                    if (!@unlink($installKeyPath)) {
                        error_log('Royal CRM installer could not remove the consumed install key.');
                    }
                    ins_page('نصب کامل شد', ins_partial('installed', [
                        'done' => true,
                        'login' => $basePath . '/login',
                    ]));
                    exit;
                } catch (ValidationException $e) {
                    $errors = $e->errors;
                } catch (Throwable $e) {
                    error_log((string) $e);
                    $fatal = 'نصب کامل نشد. خطا در گزارش سرور ثبت شده است؛ تنظیمات پایگاه داده و دسترسی پوشه config را بررسی کنید.';
                }
            }
        }
    }
}

/* ---------- نمایش ---------- */

if ($installed) {
    $base = rtrim((string) ($oldApp['base_path'] ?? ''), '/');
    ins_page('برنامه قبلاً نصب شده است', ins_partial('installed', [
        'done' => false,
        'login' => $base . '/login',
    ]));
    exit;
}

if ($installBlocked) {
    $message = !$authorizationReady
        ? 'نصب وب تا زمان ایجاد کلید یک‌بارمصرف config/install.key متوقف است. از راهنمای نصب، کلید ۶۴ رقمی تصادفی بسازید و در این پوشه قرار دهید.'
        : ($dbError ?? 'فایل تنظیمات موجود معتبر نیست. برای جلوگیری از بازنویسی تنظیمات یا پایگاه داده، نصب متوقف شد.');
    ins_page(
        'نصب متوقف شد',
        '<div class="alert alert-danger">' . h($message) . '</div>'
        . '<p>خطای اتصال یا ساختار را در <a href="check.php">بررسی فایل‌ها و محیط نصب</a> بررسی کنید. برای نصب دوباره، ابتدا از پایگاه داده و فایل تنظیمات پشتیبان بگیرید.</p>'
    );
    exit;
}

$values = [
    'db_host' => (string) ($oldDb['host'] ?? 'localhost'),
    'db_port' => (string) ($oldDb['port'] ?? '3306'),
    'db_name' => (string) ($oldDb['name'] ?? ''),
    'db_user' => (string) ($oldDb['user'] ?? ''),
    'base_path' => ($existing === null || !$hasUsers)
        ? $autoBasePath
        : (string) ($oldApp['base_path'] ?? ''),
    'create_database' => '0',
    'username' => '',
    'display_name' => '',
];
foreach (array_keys($values) as $field) {
    if (isset($_POST[$field]) && is_string($_POST[$field])) {
        $values[$field] = trim($_POST[$field]);
    }
}

$content = $requirementsOk ? '' : ins_partial('requirements', ['requirements' => $requirements]);
$content .= ins_partial('form', [
    'errors' => $errors,
    'fatal' => $fatal,
    'dbError' => $dbError,
    'values' => $values,
    'canSubmit' => $requirementsOk,
    'resume' => $existing !== null && $pdo !== null,
]);

ins_page('نصب CRM رویال‌کد', $content);
