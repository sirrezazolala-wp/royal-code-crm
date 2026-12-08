<?php

declare(strict_types=1);

use RoyalCrm\Core\Updater;

$root = dirname(__DIR__);
require $root . '/app/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این فایل فقط از خط فرمان اجرا می‌شود.');
}

$manifestPath = $argv[1] ?? '';
$archivePath = $argv[2] ?? '';
$publicKeyPath = $argv[3] ?? '';
if ($manifestPath === '' || $archivePath === '' || $publicKeyPath === '') {
    exit('استفاده: php bin/verify-release.php <version.json> <package.zip> <public-key.pem>' . PHP_EOL);
}

$temporaryRoot = sys_get_temp_dir() . '/royal-crm-verify-' . bin2hex(random_bytes(8));
$remove = static function (string $dir) use (&$remove): void {
    if (!is_dir($dir) || is_link($dir)) {
        @unlink($dir);
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path) && !is_link($path)) {
            $remove($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
};

$exitCode = 0;
try {
    $manifestJson = @file_get_contents($manifestPath);
    $publicKey = @file_get_contents($publicKeyPath);
    if (!is_string($manifestJson) || !is_string($publicKey) || !is_file($archivePath)) {
        throw new RuntimeException('manifest، ZIP یا فایل کلید عمومی پیدا نشد.');
    }
    $manifest = Updater::parseManifest($manifestJson);
    Updater::verifyManifest($manifest, $publicKey);

    if (!@mkdir($temporaryRoot, 0700) || !@mkdir($temporaryRoot . '/config', 0700)
        || @file_put_contents($temporaryRoot . '/VERSION', "0.0.0\n") === false
        || @file_put_contents(
            $temporaryRoot . '/config/update.php',
            "<?php return " . var_export(['public_key' => $publicKey], true) . ";\n"
        ) === false
    ) {
        throw new RuntimeException('ساخت پوشهٔ موقت verifier ممکن نشد.');
    }
    $version = Updater::stage($temporaryRoot, $archivePath, $manifest);
    echo 'تأیید شد: نسخه ' . $version . '؛ امضا، SHA-256 و ساختار بسته معتبر است.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'تأیید ناموفق بود: ' . $e->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    $remove($temporaryRoot);
}
exit($exitCode);
