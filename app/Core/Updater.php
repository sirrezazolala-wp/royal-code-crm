<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use FilesystemIterator;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * دریافت و جایگزینی فایل‌های نسخه تازه و اجرای مهاجرت‌ها.
 * هر بسته باید با کلید ناشر تأییدشده امضا و با SHA-256 manifest تطبیق داده شود.
 *
 * قواعد ثابت:
 * - config/config.php و config/update.php و پوشه storage هرگز جایگزین نمی‌شوند؛ فقط کاتالوگ نسخه‌دار پکیج مجاز است.
 * - از فایلهای فعلی پیش از جایگزینی پشتیبان گرفته میشود.
 * - پس از نصب کامل، installer دوباره ساخته نمیشود.
 * - مسیرهای ناامن بسته (..، مسیر مطلق) کنار گذاشته میشوند.
 */
final class Updater
{
    public const MAX_BYTES = 20971520;
    private const AUTO_UPDATES_ALLOWED = false; // 0.4.0 manual preview; re-enable only in a reviewed production release.
    private const MAX_UNPACKED_BYTES = 104857600;
    private const MAX_ARCHIVE_ENTRIES = 5000;

    public const DEFAULT_REPO = 'https://github.com/sirrezazolala-wp/royal-code-crm';

    public const DEFAULT_MANIFEST = 'https://github.com/sirrezazolala-wp/royal-code-crm/releases/latest/download/version.json';

    /** پوشههایی که با بهروزرسانی جایگزین میشوند. */
    private const DIRS = ['app', 'bin', 'database', 'docs', 'public', 'tests', '.github'];

    /** فایلهای ریشه که با بهروزرسانی جایگزین میشوند. */
    private const FILES = [
        'VERSION',
        'version.json',
        'README.md',
        '.htaccess',
        '.gitignore',
        'index.php',
        'install.php',
        'server.php',
    ];

    /** فایلهای نصبکننده؛ پس از نصب کامل دوباره ساخته نمیشوند. */
    private const INSTALLER_FILES = ['install.php', 'public/install.php'];

    public static function currentVersion(string $root): string
    {
        $file = rtrim($root, '/') . '/VERSION';
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';
        return preg_match('/^\d+(?:\.\d+){1,3}$/', $version) === 1 ? $version : '0.0.0';
    }

    public static function isNewer(string $candidate, string $current): bool
    {
        return version_compare($candidate, $current, '>');
    }

    /**
     * تنظیمات به‌روزرسانی از config/update.php؛ اگر نبود، مقدار پیش‌فرض.
     *
     * @return array{manifest_url: string, repo_url: string, release_url: string, token: string, public_key: string, auto_updates_enabled: bool, max_bytes: int}
     */
    public static function settings(string $root): array
    {
        $file = rtrim($root, '/') . '/config/update.php';
        try {
            $settings = is_file($file) ? include $file : [];
        } catch (Throwable $e) {
            $settings = [];
        }
        if (!is_array($settings)) {
            $settings = [];
        }
        $url = isset($settings['manifest_url']) && is_string($settings['manifest_url'])
            ? trim($settings['manifest_url'])
            : self::DEFAULT_MANIFEST;
        if (!preg_match('#^https://#i', $url)) {
            $url = self::DEFAULT_MANIFEST;
        }

        $repo = isset($settings['repo_url']) && is_string($settings['repo_url'])
            ? rtrim(trim($settings['repo_url']), '/')
            : self::DEFAULT_REPO;
        if (!preg_match('#^https://#i', $repo)) {
            $repo = self::DEFAULT_REPO;
        }

        $maxBytes = (int) ($settings['max_bytes'] ?? self::MAX_BYTES);
        if ($maxBytes <= 0 || $maxBytes > self::MAX_BYTES) {
            $maxBytes = self::MAX_BYTES;
        }
        $publicKey = isset($settings['public_key']) && is_string($settings['public_key'])
            ? trim($settings['public_key'])
            : '';
        return [
            'manifest_url' => $url,
            'repo_url' => $repo,
            'release_url' => $repo . '/releases/latest',
            'token' => isset($settings['token']) && is_string($settings['token']) ? trim($settings['token']) : '',
            'public_key' => $publicKey,
            'auto_updates_enabled' => self::AUTO_UPDATES_ALLOWED
                && ($settings['auto_updates_enabled'] ?? false) === true
                && $publicKey !== '',
            'max_bytes' => $maxBytes,
        ];
    }

    public static function assertAutoUpdatesEnabled(string $root): void
    {
        if (!self::settings($root)['auto_updates_enabled']) {
            throw new RuntimeException('به‌روزرسانی خودکار غیرفعال است؛ این نسخه را فقط به‌صورت دستی روی محیط آزمایشی نصب کنید.');
        }
    }

    public static function updateDir(string $root): string
    {
        return rtrim($root, '/') . '/storage/updates';
    }

    public static function stageDir(string $root): string
    {
        return self::updateDir($root) . '/stage';
    }

    public static function manifestPath(string $root): string
    {
        return self::updateDir($root) . '/manifest.json';
    }

    public static function packagePath(string $root): string
    {
        return self::updateDir($root) . '/package.zip';
    }

    private static function verifiedPackagePath(string $root): string
    {
        return self::updateDir($root) . '/verified-package.zip';
    }

    private static function stagedManifestPath(string $root): string
    {
        return self::updateDir($root) . '/staged-manifest.json';
    }

    public static function ensureDir(string $dir): bool
    {
        return is_dir($dir) || @mkdir($dir, 0755, true) || is_dir($dir);
    }

    /** نسخه بسته آماده نصب؛ اگر بسته‌ای آماده نباشد null. */
    public static function stagedVersion(string $root): ?string
    {
        $file = self::stageDir($root) . '/VERSION';
        if (!is_file($file)) {
            return null;
        }
        $version = trim((string) file_get_contents($file));
        return preg_match('/^\d+(?:\.\d+){1,3}$/', $version) === 1 ? $version : null;
    }

    /** فهرست پشتیبان‌های فایل، تازه‌ترین اول. */
    public static function backups(string $root): array
    {
        $dirs = glob(rtrim($root, '/') . '/storage/backups/files-*', GLOB_ONLYDIR) ?: [];
        rsort($dirs, SORT_STRING);
        return array_map(static fn (string $dir): string => 'storage/backups/' . basename($dir), $dirs);
    }

    /**
     * فایل نسخه‌ها را می‌خواند و امضای ناشر را بررسی می‌کند.
     *
     * @return array{version: string, zip: string, notes: string, released: string, sha256: string, signature: string}
     */
    public static function fetchManifest(string $root): array
    {
        $settings = self::settings($root);
        $json = self::fetch($settings['manifest_url'], $settings['token'], $settings['max_bytes']);
        $manifest = self::parseManifest($json);
        self::verifyManifest($manifest, $settings['public_key']);
        return $manifest;
    }

    /**
     * @return array{version: string, zip: string, notes: string, released: string, sha256: string, signature: string}
     */
    public static function parseManifest(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new RuntimeException('فایل نسخه‌ها خوانا نیست.');
        }
        $version = isset($data['version']) && is_string($data['version']) ? trim($data['version']) : '';
        if (preg_match('/^\d+(?:\.\d+){1,3}$/', $version) !== 1) {
            throw new RuntimeException('شماره نسخه در فایل نسخه‌ها معتبر نیست.');
        }
        $zip = isset($data['zip']) && is_string($data['zip']) ? trim($data['zip']) : '';
        $url = parse_url($zip);
        if ($zip === '' || preg_match('/[\x00-\x20\x7f]/', $zip) === 1
            || !is_array($url) || strtolower((string) ($url['scheme'] ?? '')) !== 'https'
            || empty($url['host']) || isset($url['user']) || isset($url['pass'])
        ) {
            throw new RuntimeException('نشانی بسته نسخه جدید معتبر نیست.');
        }
        $released = isset($data['released']) && is_string($data['released']) ? trim($data['released']) : '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $released, $dateParts) !== 1
            || !checkdate((int) $dateParts[2], (int) $dateParts[3], (int) $dateParts[1])
        ) {
            throw new RuntimeException('تاریخ انتشار در فایل نسخه‌ها معتبر نیست.');
        }
        $sha256 = isset($data['sha256']) && is_string($data['sha256']) ? strtolower(trim($data['sha256'])) : '';
        $signature = isset($data['signature']) && is_string($data['signature']) ? trim($data['signature']) : '';
        $notes = isset($data['notes']) && is_string($data['notes']) ? trim($data['notes']) : '';
        if (preg_match('/^[a-f0-9]{64}$/', $sha256) !== 1
            || preg_match('/[\r\n]/', $notes) === 1
            || ($signatureBytes = base64_decode($signature, true)) === false || $signatureBytes === ''
        ) {
            throw new RuntimeException('اثر انگشت یا امضای بسته در فایل نسخه‌ها معتبر نیست.');
        }
        return [
            'version' => $version,
            'zip' => $zip,
            'notes' => $notes,
            'released' => $released,
            'sha256' => $sha256,
            'signature' => $signature,
        ];
    }

    /** @param array<string, mixed> $manifest
     *  @return array{version: string, zip: string, notes: string, released: string, sha256: string, signature: string}
     */
    private static function normalizeManifest(array $manifest): array
    {
        $json = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new RuntimeException('فایل نسخه‌ها خوانا نیست.');
        }
        return self::parseManifest($json);
    }

    /** @param array{version: string, zip: string, notes: string, released: string, sha256: string, signature: string} $manifest */
    public static function signaturePayload(array $manifest): string
    {
        return implode("\n", [
            'RoyalCrm-Release-v1',
            $manifest['version'],
            $manifest['released'],
            $manifest['zip'],
            strtolower($manifest['sha256']),
            $manifest['notes'],
        ]);
    }

    /** @param array<string, mixed> $manifest */
    public static function verifyManifest(array $manifest, string $publicKey): void
    {
        $manifest = self::normalizeManifest($manifest);
        if ($publicKey === '' || !function_exists('openssl_verify')) {
            throw new RuntimeException('کلید عمومی امضای نسخه تنظیم نشده یا OpenSSL روی این PHP فعال نیست.');
        }
        $signature = base64_decode($manifest['signature'], true);
        $key = @openssl_pkey_get_public($publicKey);
        $keyDetails = $key === false ? false : openssl_pkey_get_details($key);
        if ($signature === false || $key === false || !is_array($keyDetails)
            || ($keyDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || (int) ($keyDetails['bits'] ?? 0) < 3072
            || @openssl_verify(self::signaturePayload($manifest), $signature, $key, OPENSSL_ALGO_SHA256) !== 1
        ) {
            throw new RuntimeException('امضای دیجیتال فایل نسخه معتبر نیست.');
        }
    }

    /** @param array<string, mixed> $manifest */
    public static function saveManifest(string $root, array $manifest): void
    {
        $manifest = self::normalizeManifest($manifest);
        self::verifyManifest($manifest, self::settings($root)['public_key']);
        if (!self::ensureDir(self::updateDir($root))) {
            throw new RuntimeException('ساخت پوشه به‌روزرسانی ممکن نشد.');
        }
        $data = $manifest + ['checked_at' => gmdate('Y-m-d H:i:s')];
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || @file_put_contents(self::manifestPath($root), $json, LOCK_EX) === false) {
            throw new RuntimeException('ذخیره فایل نسخه‌ها ممکن نشد.');
        }
    }

    /**
     * آخرین manifest فقط وقتی قابل استفاده است که امضای آن هنوز معتبر باشد.
     *
     * @return array{version: string, zip: string, notes: string, released: string, sha256: string, signature: string, checked_at: string}|null
     */
    public static function cachedManifest(string $root): ?array
    {
        $path = self::manifestPath($root);
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return null;
        }
        try {
            $manifest = self::normalizeManifest($data);
            self::verifyManifest($manifest, self::settings($root)['public_key']);
        } catch (Throwable $e) {
            return null;
        }
        return $manifest + [
            'checked_at' => isset($data['checked_at']) && is_string($data['checked_at']) ? $data['checked_at'] : '',
        ];
    }

    /**
     * بسته نسخه جدید را دانلود می‌کند، امضا و SHA-256 آن را بررسی می‌کند و مسیرش را برمی‌گرداند.
     *
     * @param array<string, mixed> $manifest
     */
    public static function downloadPackage(string $root, array $manifest): string
    {
        $settings = self::settings($root);
        $manifest = self::normalizeManifest($manifest);
        self::verifyManifest($manifest, $settings['public_key']);
        $body = self::fetch($manifest['zip'], $settings['token'], $settings['max_bytes']);
        if (!str_starts_with($body, 'PK')) {
            throw new RuntimeException('فایل دانلودی ZIP نیست.');
        }
        if (!hash_equals($manifest['sha256'], hash('sha256', $body))) {
            throw new RuntimeException('اثر انگشت بسته با manifest امضاشده مطابقت ندارد.');
        }
        $path = self::packagePath($root);
        $temporary = $path . '.tmp-' . bin2hex(random_bytes(6));
        if (!self::ensureDir(dirname($path)) || @file_put_contents($temporary, $body, LOCK_EX) === false
            || !@rename($temporary, $path)
        ) {
            @unlink($temporary);
            throw new RuntimeException('ذخیره بسته در storage/updates ممکن نشد.');
        }
        return $path;
    }

    /** بسته ZIP را فقط با manifest امضاشده و اثر انگشت مطابق آماده می‌کند. */
    public static function stage(string $root, string $zipPath, ?array $manifest = null): string
    {
        if (!is_file($zipPath) || is_link($zipPath)) {
            throw new RuntimeException('فایل بسته پیدا نشد یا امن نیست.');
        }
        $manifest ??= self::cachedManifest($root);
        if (!is_array($manifest)) {
            throw new RuntimeException('manifest امضاشده‌ای برای بررسی بسته در دسترس نیست.');
        }
        $manifest = self::normalizeManifest($manifest);
        self::verifyManifest($manifest, self::settings($root)['public_key']);

        $zipSize = @filesize($zipPath);
        if (!is_int($zipSize) || $zipSize <= 0 || $zipSize > self::MAX_BYTES) {
            throw new RuntimeException('حجم فایل بسته مجاز نیست.');
        }
        $packageHash = @hash_file('sha256', $zipPath);
        if (!is_string($packageHash) || !hash_equals($manifest['sha256'], $packageHash)) {
            throw new RuntimeException('اثر انگشت فایل ZIP با manifest امضاشده مطابقت ندارد.');
        }

        $stage = self::stageDir($root);
        self::removeDir($stage);
        @unlink(self::stagedManifestPath($root));
        if (file_exists($stage) || is_link($stage)) {
            throw new RuntimeException('پاک‌سازی پوشه موقت به‌روزرسانی ممکن نشد.');
        }
        if (!self::ensureDir($stage)) {
            throw new RuntimeException('پوشه storage/updates ساخته نشد. دسترسی نوشتن را بررسی کنید.');
        }

        try {
            $entries = self::entries($zipPath);
            $hashAfterRead = @hash_file('sha256', $zipPath);
            if (!is_string($hashAfterRead) || !hash_equals($manifest['sha256'], $hashAfterRead)) {
                throw new RuntimeException('فایل ZIP هنگام خواندن تغییر کرد.');
            }
        } catch (Throwable $e) {
            self::removeDir($stage);
            throw $e;
        }
        $prefix = self::packagePrefix(array_keys($entries));
        $written = 0;
        $stagedFiles = [];

        foreach ($entries as $name => $content) {
            $relative = self::normalizeEntry($name, $prefix);
            if ($relative === null || !self::shouldReplace($relative)) {
                continue;
            }
            $target = $stage . '/' . $relative;
            if (!self::ensureDir(dirname($target)) || @file_put_contents($target, $content) === false) {
                self::removeDir($stage);
                throw new RuntimeException('نوشتن فایل‌های بسته ممکن نشد.');
            }
            $stagedFiles[$relative] = hash('sha256', $content);
            $written++;
        }

        if ($written === 0 || !is_file($stage . '/app/bootstrap.php')) {
            self::removeDir($stage);
            throw new RuntimeException('این بسته برنامه نیست: app/bootstrap.php در آن پیدا نشد.');
        }

        $version = self::stagedVersion($root);
        if ($version === null || $version !== $manifest['version']) {
            self::removeDir($stage);
            throw new RuntimeException('نسخه داخل بسته با manifest امضاشده مطابقت ندارد.');
        }
        if (version_compare($version, self::currentVersion($root), '<')) {
            self::removeDir($stage);
            throw new RuntimeException('نصب نسخه قدیمی‌تر از فایل‌های فعلی مجاز نیست.');
        }
        $verifiedPath = self::verifiedPackagePath($root);
        $verifiedTemporary = $verifiedPath . '.tmp-' . bin2hex(random_bytes(6));
        if (!@copy($zipPath, $verifiedTemporary)
            || !hash_equals($manifest['sha256'], (string) @hash_file('sha256', $verifiedTemporary))
        ) {
            @unlink($verifiedTemporary);
            self::removeDir($stage);
            throw new RuntimeException('ذخیره نسخهٔ تأییدشدهٔ بسته ممکن نشد.');
        }
        @unlink($verifiedPath);
        if (!@rename($verifiedTemporary, $verifiedPath)) {
            @unlink($verifiedTemporary);
            self::removeDir($stage);
            throw new RuntimeException('ذخیره نسخهٔ تأییدشدهٔ بسته ممکن نشد.');
        }
        @chmod($verifiedPath, 0600);

        $staged = json_encode(
            ['manifest' => $manifest, 'files' => $stagedFiles],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        $metadataPath = self::stagedManifestPath($root);
        if (!is_string($staged) || @file_put_contents($metadataPath, $staged, LOCK_EX) === false) {
            self::removeDir($stage);
            throw new RuntimeException('ذخیره وضعیت بسته تأییدشده ممکن نشد.');
        }
        @chmod($metadataPath, 0600);
        return $version;
    }

    /**
     * فایل‌های بسته آماده را جایگزین می‌کند و از فایل‌های فعلی پشتیبان می‌گیرد.
     *
     * @return array{version: string, backup: string, files: int}
     */
    public static function apply(string $root): array
    {
        $metadataPath = self::stagedManifestPath($root);
        $metadata = is_file($metadataPath) ? json_decode((string) file_get_contents($metadataPath), true) : null;
        if (!is_array($metadata) || !is_array($metadata['manifest'] ?? null)) {
            throw new RuntimeException('بسته امضاشده‌ای برای نصب آماده نیست.');
        }
        $manifest = self::normalizeManifest($metadata['manifest']);
        self::verifyManifest($manifest, self::settings($root)['public_key']);

        $verifiedPackage = self::verifiedPackagePath($root);
        $packageHash = is_file($verifiedPackage) ? @hash_file('sha256', $verifiedPackage) : false;
        if (!is_string($packageHash) || !hash_equals($manifest['sha256'], $packageHash)) {
            throw new RuntimeException('بستهٔ ZIP تأییدشده پیدا نشد یا پس از بررسی تغییر کرده است.');
        }
        $version = self::stage($root, $verifiedPackage, $manifest);
        $metadata = json_decode((string) @file_get_contents($metadataPath), true);
        if (!is_array($metadata) || !is_array($metadata['files'] ?? null)) {
            throw new RuntimeException('فهرست فایل‌های بستهٔ تأییدشده معتبر نیست.');
        }
        self::verifyStagedFiles(self::stageDir($root), $metadata['files']);

        $backup = self::newBackupDir($root);
        $files = self::copyTree(
            $root,
            self::stageDir($root),
            $backup,
            is_file(rtrim($root, '/') . '/config/config.php') || is_file(rtrim($root, '/') . '/config/installed.lock'),
            true
        );
        self::discard($root);
        return ['version' => $version, 'backup' => $backup, 'files' => $files];
    }

    /** @param array<string, mixed> $expected */
    private static function verifyStagedFiles(string $stage, array $expected): void
    {
        if (!is_dir($stage)) {
            throw new RuntimeException('پوشه بسته آماده پیدا نشد.');
        }
        $expectedHashes = [];
        foreach ($expected as $relative => $hash) {
            if (!is_string($relative) || !self::shouldReplace($relative) || !is_string($hash)
                || preg_match('/^[a-f0-9]{64}$/', $hash) !== 1
            ) {
                throw new RuntimeException('فهرست فایل‌های بسته آماده معتبر نیست.');
            }
            $expectedHashes[$relative] = $hash;
        }
        $actualHashes = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isLink()) {
                throw new RuntimeException('بسته آماده شامل پیوند نمادین است.');
            }
            if (!$file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = substr($path, strlen(rtrim($stage, '/')) + 1);
            $hash = @hash_file('sha256', $path);
            if (!is_string($hash)) {
                throw new RuntimeException('بررسی فایل‌های بسته آماده ممکن نشد.');
            }
            $actualHashes[$relative] = $hash;
        }
        ksort($expectedHashes);
        ksort($actualHashes);
        if ($actualHashes !== $expectedHashes) {
            throw new RuntimeException('فایل‌های بسته پس از بررسی امضا تغییر کرده‌اند.');
        }
    }

    /**
     * بازگردانی فایل‌ها از یک پوشه پشتیبان.
     *
     * @return array{backup: string, files: int}
     */
    public static function restore(string $root, string $from): array
    {
        $source = str_starts_with($from, '/') ? $from : rtrim($root, '/') . '/' . trim($from, '/');
        $source = realpath($source) ?: '';
        if ($source === '' || !is_dir($source)) {
            throw new RuntimeException('پوشه پشتیبان پیدا نشد.');
        }
        $backup = self::newBackupDir($root);
        $files = self::copyTree($root, $source, $backup, false, false);
        return ['backup' => $backup, 'files' => $files];
    }

    /** بسته آماده نصب و فایل‌های موقت را پاک می‌کند. */
    public static function discard(string $root): void
    {
        self::removeDir(self::stageDir($root));
        @unlink(self::stagedManifestPath($root));
        @unlink(self::packagePath($root));
        @unlink(self::verifiedPackagePath($root));
        @unlink(self::updateDir($root) . '/upload.zip');
    }

    /** آیا این مسیر نسبی با به‌روزرسانی جایگزین می‌شود؟ */
    public static function shouldReplace(string $relative): bool
    {
        $relative = trim(str_replace('\\', '/', $relative), '/');
        if ($relative === '' || str_contains($relative, "\0")) {
            return false;
        }
        if (preg_match('#(^|/)\.\.(/|$)#', $relative) === 1) {
            return false;
        }
        if ($relative === 'config/packages.php' || in_array($relative, self::FILES, true)) {
            return true;
        }
        return in_array(explode('/', $relative, 2)[0], self::DIRS, true);
    }

    /** نام فایل داخل بسته را به مسیر نسبی پروژه تبدیل می‌کند؛ اگر ناامن باشد null. */
    public static function normalizeEntry(string $entry, string $prefix): ?string
    {
        $name = str_replace('\\', '/', $entry);
        if (str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name) === 1) {
            return null;
        }
        if ($prefix !== '' && str_starts_with($name, $prefix)) {
            $name = substr($name, strlen($prefix));
        }
        $name = ltrim($name, '/');
        if ($name === '' || str_contains($name, "\0")) {
            return null;
        }
        if (preg_match('#(^|/)\.\.(/|$)#', $name) === 1) {
            return null;
        }
        if (str_starts_with($name, '__MACOSX/') || str_ends_with($name, '.DS_Store')) {
            return null;
        }
        return $name;
    }

    /**
     * خواندن محتوای فایل‌های بسته با محدودیت حجم بازشده و تعداد ورودی‌ها.
     *
     * @return array<string, string>
     */
    private static function entries(string $zipPath): array
    {
        $entries = [];
        $totalBytes = 0;
        $fileCount = 0;

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException('فایل ZIP خوانده نشد.');
            }
            if ($zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
                $zip->close();
                throw new RuntimeException('تعداد ورودی‌های بسته از حد مجاز بیشتر است.');
            }
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if ($name === '' || str_ends_with($name, '/')) {
                        continue;
                    }
                    $stat = $zip->statIndex($i);
                    if (!is_array($stat)) {
                        throw new RuntimeException('ساختار فایل ZIP معتبر نیست.');
                    }
                    $size = (int) ($stat['size'] ?? 0);
                    $fileCount++;
                    $totalBytes += $size;
                    if ($fileCount > self::MAX_ARCHIVE_ENTRIES || $totalBytes > self::MAX_UNPACKED_BYTES) {
                        throw new RuntimeException('محتوای بازشده بسته از حد مجاز بیشتر است.');
                    }
                    $content = $zip->getFromIndex($i);
                    if (!is_string($content) || strlen($content) !== $size) {
                        throw new RuntimeException('خواندن یکی از فایل‌های بسته ممکن نشد.');
                    }
                    $entries[$name] = $content;
                }
            } finally {
                $zip->close();
            }
            return $entries;
        }

        try {
            $phar = new PharData($zipPath);
            $base = 'phar://' . $zipPath . '/';
            foreach (new RecursiveIteratorIterator($phar) as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $fileCount++;
                $totalBytes += $file->getSize();
                if ($fileCount > self::MAX_ARCHIVE_ENTRIES || $totalBytes > self::MAX_UNPACKED_BYTES) {
                    throw new RuntimeException('محتوای بازشده بسته از حد مجاز بیشتر است.');
                }
                $path = (string) $file->getPathname();
                $name = str_starts_with($path, $base) ? substr($path, strlen($base)) : '';
                $content = @file_get_contents($path);
                if ($name === '' || !is_string($content) || strlen($content) !== $file->getSize()) {
                    throw new RuntimeException('خواندن یکی از فایل‌های بسته ممکن نشد.');
                }
                $entries[$name] = $content;
            }
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('فایل ZIP خوانده نشد. افزونه zip روی هاست فعال نیست.', 0, $e);
        }
        return $entries;
    }

    /**
     * نام پوشه بالای بسته (مثل royal-code-crm-main/) تا مسیرها نسبت به ریشه پروژه شوند.
     *
     * @param list<string> $names
     */
    private static function packagePrefix(array $names): string
    {
        if (in_array('app/bootstrap.php', $names, true)) {
            return '';
        }
        foreach ($names as $name) {
            $parts = explode('/', $name, 2);
            if (count($parts) === 2 && $parts[1] === 'app/bootstrap.php') {
                return $parts[0] . '/';
            }
        }
        return '';
    }

    private static function newBackupDir(string $root): string
    {
        $parent = rtrim($root, '/') . '/storage/backups';
        if (!self::ensureDir($parent)) {
            throw new RuntimeException('ساخت پوشه پشتیبان ممکن نشد.');
        }
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $dir = $parent . '/files-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(8));
            if (@mkdir($dir, 0755)) {
                return $dir;
            }
        }
        throw new RuntimeException('ساخت پوشه پشتیبان یکتا ممکن نشد.');
    }

    /** بررسی مقصد فایل و رد کردن symlinkها در مسیر پروژه. */
    private static function safeTarget(string $root, string $relative): string
    {
        $rootReal = realpath($root);
        if ($rootReal === false) {
            throw new RuntimeException('مسیر ریشه پروژه پیدا نشد.');
        }
        $parts = explode('/', $relative);
        $target = rtrim($rootReal, '/') . '/' . $relative;
        $cursor = rtrim($rootReal, '/');
        foreach ($parts as $index => $part) {
            $cursor .= '/' . $part;
            if (is_link($cursor)) {
                throw new RuntimeException('مسیر مقصد شامل پیوند نمادین است: ' . $relative);
            }
            if ($index < count($parts) - 1 && file_exists($cursor) && !is_dir($cursor)) {
                throw new RuntimeException('مسیر مقصد با فایل موجود تداخل دارد: ' . $relative);
            }
            if ($index === count($parts) - 1 && is_dir($cursor)) {
                throw new RuntimeException('مقصد فایل، پوشه است: ' . $relative);
            }
            if ($index === count($parts) - 1 && file_exists($cursor) && !is_file($cursor)) {
                throw new RuntimeException('مقصد موجود فایل عادی نیست: ' . $relative);
            }
        }
        return $target;
    }

    /** کپی فایل‌های منبع روی پروژه، با پشتیبان از فایل‌های فعلی. */
    private static function copyTree(
        string $root,
        string $source,
        string $backup,
        bool $skipInstaller,
        bool $required
    ): int {
        $source = rtrim($source, '/');
        if (!is_dir($source)) {
            throw new RuntimeException('پوشه منبع پیدا نشد.');
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)
        );
        $copied = 0;
        $changed = [];

        try {
            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isLink()) {
                    throw new RuntimeException('منبع جایگزینی شامل پیوند نمادین است.');
                }
                if (!$file->isFile()) {
                    continue;
                }
                $path = str_replace('\\', '/', $file->getPathname());
                $relative = substr($path, strlen($source) + 1);
                if (!self::shouldReplace($relative)) {
                    continue;
                }
                if ($skipInstaller && in_array($relative, self::INSTALLER_FILES, true)) {
                    continue;
                }

                $target = self::safeTarget($root, $relative);
                if (!self::ensureDir(dirname($target))) {
                    throw new RuntimeException('ساخت پوشه مقصد ممکن نشد: ' . $relative);
                }
                $existed = is_file($target);
                if ($existed) {
                    $saved = rtrim($backup, '/') . '/' . $relative;
                    if (!self::ensureDir(dirname($saved)) || !@copy($target, $saved)) {
                        throw new RuntimeException('پشتیبان‌گیری از فایل موجود ممکن نشد: ' . $relative);
                    }
                }
                $changed[] = ['relative' => $relative, 'existed' => $existed];
                if (!@copy($path, $target)) {
                    throw new RuntimeException('نوشتن فایل مقصد ممکن نشد: ' . $relative);
                }
                $copied++;
            }

            if ($required && $copied === 0) {
                throw new RuntimeException('فایلی برای جایگزینی پیدا نشد.');
            }
        } catch (Throwable $e) {
            foreach (array_reverse($changed) as $change) {
                try {
                    $target = self::safeTarget($root, $change['relative']);
                    if ($change['existed']) {
                        $saved = rtrim($backup, '/') . '/' . $change['relative'];
                        if (!is_file($saved) || !@copy($saved, $target)) {
                            error_log('Royal CRM updater could not roll back ' . $change['relative']);
                        }
                    } else {
                        @unlink($target);
                    }
                } catch (Throwable $rollbackError) {
                    error_log('Royal CRM updater rollback failed: ' . $rollbackError->getMessage());
                }
            }
            throw new RuntimeException('جایگزینی فایل‌ها انجام نشد؛ تغییرهای اعمال‌شده بازگردانی شدند.', 0, $e);
        }
        return $copied;
    }

    private static function removeDir(string $dir): void
    {
        if (is_link($dir)) {
            @unlink($dir);
            return;
        }
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isLink()) {
                @unlink($item->getPathname());
            } elseif ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    /** GET ساده با curl یا file_get_contents؛ فقط https. */
    private static function fetch(string $url, string $token, int $maxBytes): string
    {
        if (preg_match('#^https://#i', $url) !== 1) {
            throw new RuntimeException('نشانی دانلود باید https باشد.');
        }
        $accept = 'Accept: application/vnd.github.raw, application/json';
        $auth = $token === '' ? '' : 'Authorization: Bearer ' . $token;

        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            $headers = [$accept];
            if ($auth !== '') {
                $headers[] = $auth;
            }
            $body = '';
            $tooLarge = false;
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'RoyalCrmUpdater/1.0',
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                    if (strlen($body) + strlen($chunk) > $maxBytes) {
                        $tooLarge = true;
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $effectiveUrl = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
            $error = curl_error($handle);
            curl_close($handle);

            if ($tooLarge) {
                throw new RuntimeException('حجم فایل دانلودی بیش از حد مجاز است.');
            }
            if ($ok !== true) {
                throw new RuntimeException('دانلود انجام نشد: ' . $error);
            }
            if ($status !== 200 || strtolower((string) parse_url($effectiveUrl, PHP_URL_SCHEME)) !== 'https') {
                throw new RuntimeException('سرور دانلود پاسخ معتبر و امن نداد.');
            }
            return $body;
        }

        $header = "User-Agent: RoyalCrmUpdater/1.0\r\n" . $accept . "\r\n" . ($auth === '' ? '' : $auth . "\r\n");
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => 60,
            'header' => $header,
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $context, 0, $maxBytes + 1);
        if (!is_string($body)) {
            throw new RuntimeException('دانلود انجام نشد. curl یا allow_url_fopen لازم است.');
        }
        if (strlen($body) > $maxBytes) {
            throw new RuntimeException('حجم فایل دانلودی بیش از حد مجاز است.');
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $responseHeader) {
            $parts = preg_split('/\\s+/', trim($responseHeader));
            if (is_array($parts) && isset($parts[1]) && ctype_digit($parts[1])) {
                $status = (int) $parts[1];
            }
        }
        if ($status !== 200) {
            throw new RuntimeException('سرور دانلود پاسخ مستقیم نداد؛ برای دریافت خودکار، افزونه curl لازم است.');
        }
        return $body;
    }
}
