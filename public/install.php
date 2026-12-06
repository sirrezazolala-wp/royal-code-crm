<?php

declare(strict_types=1);

/*
 * نصب‌کننده CRM رویال‌کد — مثل نصب وردپرس: یک فرم، یک دکمه.
 *
 * آدرس: https://<دامنه>/install.php   یا   http://localhost:8000/install.php
 *
 * اطلاعات پایگاه داده و حساب مدیر را وارد کنید؛ تنظیمات، جداول و اولین مدیر
 * خودکار ساخته می‌شوند. پس از پایان نصب، این فایل را از هاست پاک کنید.
 *
 * این فایل مستقل از app/bootstrap.php کار می‌کند، چون در نصب تازه هنوز
 * config/config.php وجود ندارد و bootstrap بدون آن متوقف می‌شود.
 */

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Installer;
use RoyalCrm\Support\ConfigFile;
use RoyalCrm\Support\ValidationException;
use RoyalCrm\Support\Validator;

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

/** بازگشت به همین صفحه؛ پس از هر POST تا Refresh دوباره فرم را نفرستد. */
function ins_redirect(): never
{
    header('Location: ' . (string) ($_SERVER['SCRIPT_NAME'] ?? '/install.php'));
    exit;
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
    echo ins_partial('layout', ['title' => $title, 'content' => $content]);
}

/* ---------- وضعیت نصب ---------- */

$configPath = Installer::configPath(ROOT_PATH);
$requirements = Installer::requirements(ROOT_PATH);
$requirementsOk = Installer::allOk($requirements);
$existing = ConfigFile::read($configPath);
$oldApp = is_array($existing['app'] ?? null) ? $existing['app'] : [];
$oldDb = is_array($existing['db'] ?? null) ? $existing['db'] : [];

$pdo = null;
$dbError = null;
if (is_array($existing['db'] ?? null)) {
    try {
        $pdo = Database::connect($oldDb);
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
}

$hasUsers = $pdo !== null && Installer::usersCount($pdo) > 0;
if ($hasUsers) {
    Installer::lock(ROOT_PATH);
}
$installed = Installer::isInstalled(ROOT_PATH) || $hasUsers;

$errors = [];
$fatal = null;
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

/* ---------- پردازش فرم ---------- */

if ($isPost && !$installed) {
    $token = ins_post('_token');
    if ($token === '' || !hash_equals(INSTALL_CSRF, $token)) {
        http_response_code(403);
        ins_page('درخواست نامعتبر', '<div class="alert alert-danger">توکن امنیتی معتبر نیست. صفحه را دوباره باز کنید.</div>');
        exit;
    }

    if ($requirementsOk) {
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
                $dbError = $e->getMessage();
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
                    $_SESSION['_install_done'] = true;
                    ins_redirect();
                } catch (ValidationException $e) {
                    $errors = $e->errors;
                } catch (Throwable $e) {
                    $fatal = $e->getMessage();
                }
            }
        }
    }
}

/* ---------- نمایش ---------- */

if ($installed) {
    $base = rtrim((string) ($oldApp['base_path'] ?? ''), '/');
    $done = ($_SESSION['_install_done'] ?? false) === true;
    unset($_SESSION['_install_done']);

    ins_page($done ? 'نصب کامل شد' : 'برنامه قبلاً نصب شده است', ins_partial('installed', [
        'done' => $done,
        'login' => $base . '/login',
    ]));
    exit;
}

$values = [
    'db_host' => (string) ($oldDb['host'] ?? 'localhost'),
    'db_port' => (string) ($oldDb['port'] ?? '3306'),
    'db_name' => (string) ($oldDb['name'] ?? ''),
    'db_user' => (string) ($oldDb['user'] ?? ''),
    'base_path' => $existing === null
        ? Installer::basePathFromScript((string) ($_SERVER['SCRIPT_NAME'] ?? '/install.php'))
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
