<?php

declare(strict_types=1);

/*
 * بررسی محیط نصب: https://<دامنه>/check.php
 *
 * فقط تا نصب نشدن برنامه کار می‌کند؛ پس از نصب، ۴۰۴ می‌دهد.
 * هیچ رمز یا اطلاعات محرمانه‌ای نشان نمی‌دهد.
 */

define('ROOT_PATH', dirname(__DIR__));

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

if (is_file(ROOT_PATH . '/config/config.php') || is_file(ROOT_PATH . '/config/installed.lock')) {
    http_response_code(404);
    exit;
}

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>نسخه PHP پشتیبانی نمی‌شود</title><body style="font-family:Tahoma,sans-serif;padding:24px;line-height:2">'
        . '<h1>نسخه PHP پشتیبانی نمی‌شود</h1>'
        . '<p>این برنامه به PHP ۸.۲ یا بالاتر نیاز دارد. نسخه فعال این مسیر: <b>' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</b>.</p>'
        . '<p>در cPanel، نسخه PHP دامنه را روی ۸.۲ یا جدیدتر تنظیم کنید و سپس بررسی را دوباره باز کنید. در صورت نبودن این گزینه، با پشتیبانی هاست تماس بگیرید.</p>'
        . '</body></html>';
    exit;
}

if (!is_file(ROOT_PATH . '/app/autoload.php')) {
    http_response_code(500);
    exit('فایل app/autoload.php نیست؛ نسخه جدید ناقص آپلود شده است.');
}

require_once ROOT_PATH . '/app/autoload.php';

header('Content-Type: text/html; charset=utf-8');

function chk($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @var list<array{label: string, ok: bool, detail: string}> $rows */
$rows = [];
$row = static function (string $label, bool $ok, string $detail = '') use (&$rows): void {
    $rows[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
};

$files = [
    'app/autoload.php',
    'app/bootstrap.php',
    'app/install-page.php',
    'app/helpers.php',
    'app/routes.php',
    'app/Views/install/layout.php',
    'app/Views/install/form.php',
    'app/Views/install/requirements.php',
    'app/Views/install/installed.php',
    'public/index.php',
    'public/install.php',
    'database/migrations/001_initial_schema.sql',
    'database/migrations/002_production_integrity.sql',
];
$missing = [];
foreach ($files as $file) {
    if (!is_file(ROOT_PATH . '/' . $file)) {
        $missing[] = $file;
    }
}
$row(
    'فایل‌های برنامه',
    $missing === [],
    $missing === [] ? 'کامل' : 'این فایل‌ها نیستند: ' . implode('، ', $missing)
);

$versionFile = ROOT_PATH . '/VERSION';
$version = is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : '';
$row('نسخه فایل‌ها', $version !== '', $version === '' ? 'فایل VERSION نیست' : $version);

$row('نسخه PHP', version_compare(PHP_VERSION, '8.2.0', '>='), PHP_VERSION);
$installKeyPath = \RoyalCrm\Core\Installer::installKeyPath(ROOT_PATH);
$hasInstallKey = is_file($installKeyPath) && !is_link($installKeyPath)
    && \RoyalCrm\Core\Installer::isValidInstallKey((string) @file_get_contents($installKeyPath));
$row('کلید یک‌بارمصرف نصب', $hasInstallKey, $hasInstallKey ? 'آماده' : 'باید در config/install.key ساخته شود');

$autoBase = \RoyalCrm\Core\Installer::basePathFromScript((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$row('مسیر پایه خودکار', true, $autoBase === '' ? '/' : $autoBase);
$row(
    'قفل نصب',
    is_file(ROOT_PATH . '/config/installed.lock'),
    is_file(ROOT_PATH . '/config/installed.lock') ? 'نصب کامل شده' : 'هنوز نصب نشده'
);
$row('افزونه pdo_mysql', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'فعال' : 'خاموش');
$row('افزونه mbstring', extension_loaded('mbstring'), extension_loaded('mbstring') ? 'فعال' : 'خاموش');
$row('افزونه session', extension_loaded('session'), extension_loaded('session') ? 'فعال' : 'خاموش');
$row('افزونه zip', class_exists(ZipArchive::class), class_exists(ZipArchive::class) ? 'فعال' : 'خاموش (به‌روزرسانی از پنل لازم دارد)');
$row('تابع curl', function_exists('curl_init'), function_exists('curl_init') ? 'فعال' : 'خاموش (دانلود به‌روزرسانی)');
$row('پوشه config', is_dir(ROOT_PATH . '/config'), is_dir(ROOT_PATH . '/config') ? 'موجود' : 'وجود ندارد');
$row(
    'دسترسی نوشتن config',
    is_dir(ROOT_PATH . '/config') && is_writable(ROOT_PATH . '/config'),
    is_dir(ROOT_PATH . '/config') && is_writable(ROOT_PATH . '/config') ? 'آماده' : 'پوشه باید اجازه نوشتن برای PHP داشته باشد'
);
$row(
    'فونت IRANSansX',
    is_file(ROOT_PATH . '/public/assets/fonts/IRANSansXFaNum-Regular.woff2'),
    'public/assets/fonts'
);
$row('سرور داخلی PHP', PHP_SAPI === 'cli-server', PHP_SAPI);


?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>بررسی محیط — CRM رویال‌کد</title>
    <style>
        body {
            font-family: Tahoma, "Segoe UI", system-ui, sans-serif;
            margin: 0;
            padding: 20px 16px 48px;
            line-height: 1.8;
            background: #f5f6f8;
            color: #1f2328;
        }
        main { max-width: 760px; margin: 0 auto; }
        h1 { font-size: 22px; margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; background: #fff; font-size: 14px; }
        th, td { text-align: start; padding: 9px 10px; border-bottom: 1px solid #eef0f3; vertical-align: top; }
        th { color: #6b7280; font-weight: 600; }
        .ok { color: #047857; }
        .no { color: #b91c1c; }
        tr.bad td { background: #fef2f2; }
        code { direction: ltr; display: inline-block; background: #eef0f3; padding: 0 4px; border-radius: 4px; }
        .hint { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 8px; padding: 10px 14px; margin-top: 14px; }
    </style>
</head>
<body>
<main>
    <h1>بررسی محیط نصب</h1>
    <p>
        نسخه PHP: <code><?= chk(PHP_VERSION) ?></code> —
        مسیر پایه خودکار: <code><?= chk(\RoyalCrm\Core\Installer::basePathFromScript((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))) ?></code>
    </p>
    <table>
        <thead>
        <tr><th>بررسی</th><th>وضعیت</th><th>توضیح</th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $item): ?>
            <tr class="<?= $item['ok'] ? '' : 'bad' ?>">
                <td><?= chk($item['label']) ?></td>
                <td class="<?= $item['ok'] ? 'ok' : 'no' ?>"><?= $item['ok'] ? 'برقرار' : 'برقرار نیست' ?></td>
                <td><?= chk($item['detail']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="hint">
        اگر همه «برقرار» بودند و صفحه نصب باز نشد، آدرس <code>/install</code> (بدون <code>.php</code>) را هم امتحان کنید
        و متن خطا را برای توسعه‌دهنده بفرستید. روی سرور داخلی PHP، برنامه را با
        <code>php -S localhost:8000 server.php</code> اجرا کنید.
    </p>
    <p><a href="install.php">رفتن به صفحه نصب</a></p>
</main>
</body>
</html>
