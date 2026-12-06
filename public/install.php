<?php

declare(strict_types=1);

/*
 * نصب‌کننده CRM رویال‌کد.
 *
 * آدرس: https://<دامنه>/install.php   یا   http://localhost:8000/install.php
 *
 * سه گام: پیش‌نیازها، تنظیمات پایگاه داده، ساخت اولین حساب مدیر.
 * پس از پایان نصب، این فایل را از هاست پاک کنید.
 *
 * این فایل مستقل از app/bootstrap.php کار می‌کند، چون در نصب تازه هنوز
 * config/config.php وجود ندارد و bootstrap بدون آن متوقف می‌شود.
 */

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Installer;
use RoyalCrm\Support\ConfigFile;
use RoyalCrm\Support\Persian;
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

function ins_steps(int $active): string
{
    $labels = [1 => 'پیش‌نیازها', 2 => 'پایگاه داده', 3 => 'حساب مدیر'];
    $parts = [];
    foreach ($labels as $number => $label) {
        $class = $number === $active ? 'badge' : 'badge badge-muted';
        $parts[] = '<span class="' . $class . '">'
            . h(Persian::digits((string) $number) . '. ' . $label) . '</span>';
    }
    return '<p class="filters">' . implode('', $parts) . '</p>';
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

$localServer = PHP_SAPI === 'cli-server';
$keyRequired = !$localServer;
$keyOk = !$keyRequired || ($_SESSION['_install_key_ok'] ?? false) === true;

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
$step = $isPost ? ins_post('step') : '';

/* ---------- پردازش فرم‌ها ---------- */

if ($isPost && !$installed) {
    $token = ins_post('_token');
    if ($token === '' || !hash_equals(INSTALL_CSRF, $token)) {
        http_response_code(403);
        ins_page('درخواست نامعتبر', '<div class="alert alert-danger">توکن امنیتی معتبر نیست. صفحه را دوباره باز کنید.</div>');
        exit;
    }

    if (!$requirementsOk) {
        // تا درست شدن پیش‌نیازها هیچ تغییری روی فایل‌ها داده نمی‌شود.
    } elseif ($step === 'key') {
        if (Installer::keyMatches(ROOT_PATH, ins_raw('install_key'))) {
            $_SESSION['_install_key_ok'] = true;
            ins_redirect();
        }
        $errors['install_key'] = 'کلید نصب درست نیست.';
    } elseif ($step === 'db' && $keyOk) {
        $v = new Validator();
        $host = $v->line('db_host', ins_post('db_host'), 255, true);
        $port = $v->int('db_port', ins_post('db_port') === '' ? '3306' : ins_post('db_port'), 1, 65535) ?? 3306;
        $name = $v->line('db_name', ins_post('db_name'), 64, true);
        $user = $v->line('db_user', ins_post('db_user'), 64, true);
        $basePath = ins_post('base_path');
        $basePath = $basePath === '/' ? '' : rtrim($basePath, '/');

        if ($name !== null && !preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
            $v->fail('db_name', 'نام پایگاه داده فقط شامل حروف انگلیسی، عدد، خط تیره و زیرخط باشد.');
        }
        if ($basePath !== '' && (!preg_match('#^/[A-Za-z0-9._/-]*$#', $basePath) || str_contains($basePath, '..'))) {
            $v->fail('base_path', 'آدرس پایه باید با / شروع شود، بدون ..، مثلاً /crm');
        }

        if ($v->errors() !== []) {
            $errors = $v->errors();
        } else {
            $db = [
                'host' => (string) $host,
                'port' => $port,
                'name' => (string) $name,
                'user' => (string) $user,
                'password' => ins_raw('db_password'),
            ];
            try {
                $test = Installer::connect($db, ins_post('create_database') === '1');
                $test->query('SELECT 1');

                $config = $existing ?? Installer::defaultConfig($db, $basePath);
                $config['db'] = $db;
                if (is_array($config['app'] ?? null)) {
                    $config['app']['base_path'] = $basePath;
                }
                ConfigFile::write($configPath, $config);
                ins_redirect();
            } catch (Throwable $e) {
                $dbError = $e->getMessage();
            }
        }
    } elseif ($step === 'admin' && $keyOk && $existing !== null) {
        $password = ins_raw('password');
        if ($password !== ins_raw('confirm_password')) {
            $errors['confirm_password'] = 'تکرار رمز عبور یکسان نیست.';
        }
        if ($errors === []) {
            try {
                Installer::install(ROOT_PATH, $existing, [
                    'username' => ins_post('username'),
                    'display_name' => ins_post('display_name'),
                    'password' => $password,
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

if (!$requirementsOk) {
    ins_page('پیش‌نیازها', ins_steps(1) . ins_partial('requirements', ['requirements' => $requirements]));
    exit;
}

if (!$keyOk) {
    ins_page('کلید نصب', ins_steps(1) . ins_partial('key', [
        'errors' => $errors,
        'keyExists' => Installer::keyExists(ROOT_PATH),
        'exampleKey' => bin2hex(random_bytes(16)),
        'local' => $localServer,
    ]));
    exit;
}

if ($existing !== null && $pdo !== null) {
    ins_page('ساخت حساب مدیر', ins_steps(3) . ins_partial('admin', [
        'errors' => $errors,
        'fatal' => $fatal,
        'values' => [
            'username' => ins_post('username'),
            'display_name' => ins_post('display_name'),
        ],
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
];
foreach (['db_host', 'db_port', 'db_name', 'db_user', 'base_path'] as $field) {
    if (isset($_POST[$field]) && is_string($_POST[$field])) {
        $values[$field] = trim($_POST[$field]);
    }
}
if (ins_post('create_database') === '1') {
    $values['create_database'] = '1';
}

ins_page('پایگاه داده', ins_steps(2) . ins_partial('database', [
    'errors' => $errors,
    'values' => $values,
    'dbError' => $dbError,
    'fatal' => $fatal,
    'repair' => $existing !== null,
]));
