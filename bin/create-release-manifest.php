<?php

declare(strict_types=1);

use RoyalCrm\Core\Updater;

$root = dirname(__DIR__);
require $root . '/app/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('این فایل فقط از خط فرمان اجرا می‌شود.');
}

try {
    $archivePath = $argv[1] ?? '';
    $zipUrl = $argv[2] ?? '';
    $outputPath = $argv[3] ?? '';
    $tag = $argv[4] ?? '';
    $version = trim((string) @file_get_contents($root . '/VERSION'));
    $privateKeyPath = (string) getenv('ROYAL_CRM_RELEASE_PRIVATE_KEY_FILE');

    if ($archivePath === '' || !is_file($archivePath) || $outputPath === ''
        || preg_match('/^\d+(?:\.\d+){1,3}$/', $version) !== 1 || $tag !== 'v' . $version
    ) {
        throw new RuntimeException('استفاده: php bin/create-release-manifest.php <archive.zip> <https-zip-url> <output.json> <vX.Y.Z>');
    }
    $url = parse_url($zipUrl);
    if (!is_array($url) || strtolower((string) ($url['scheme'] ?? '')) !== 'https' || empty($url['host'])) {
        throw new RuntimeException('نشانی ZIP باید HTTPS معتبر باشد.');
    }
    $archiveSize = @filesize($archivePath);
    $sha256 = @hash_file('sha256', $archivePath);
    if (!is_int($archiveSize) || $archiveSize <= 0 || $archiveSize > Updater::MAX_BYTES || !is_string($sha256)) {
        throw new RuntimeException('حجم ZIP نامعتبر است یا از سقف updater بیشتر است.');
    }
    if ($privateKeyPath === '' || !is_file($privateKeyPath)) {
        throw new RuntimeException('کلید خصوصی انتشار در مسیر موقت تنظیم نشده است.');
    }
    $privateKeyPem = @file_get_contents($privateKeyPath);
    $privateKey = is_string($privateKeyPem) ? @openssl_pkey_get_private($privateKeyPem) : false;
    $keyDetails = $privateKey === false ? false : openssl_pkey_get_details($privateKey);
    if (!is_array($keyDetails) || ($keyDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
        || (int) ($keyDetails['bits'] ?? 0) < 3072 || !is_string($keyDetails['key'] ?? null)
    ) {
        throw new RuntimeException('کلید انتشار باید RSA با اندازه حداقل 3072 بیت باشد.');
    }

    $manifest = [
        'version' => $version,
        'released' => gmdate('Y-m-d'),
        'notes' => 'انتشار رسمی نسخه ' . $version,
        'zip' => $zipUrl,
        'sha256' => $sha256,
    ];
    if (!openssl_sign(Updater::signaturePayload($manifest), $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('امضای manifest با کلید خصوصی انجام نشد.');
    }
    $manifest['signature'] = base64_encode($signature);
    Updater::verifyManifest($manifest, $keyDetails['key']);
    $json = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (!is_string($json)) {
        throw new RuntimeException('ساخت manifest نسخه ممکن نشد.');
    }
    Updater::parseManifest($json);
    if (@file_put_contents($outputPath, $json . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('ذخیره manifest نسخه ممکن نشد.');
    }
    @chmod($outputPath, 0644);
} catch (Throwable $e) {
    fwrite(STDERR, 'خطا: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
