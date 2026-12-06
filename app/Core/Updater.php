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
 * بهروزرسانی برنامه از داخل پنل، مثل بهروزرسانی وردپرس.
 *
 * نسخه تازه در یک بسته ZIP گرفته میشود، فایلها جایگزین میشوند و مهاجرتهای
 * پایگاه داده یک بار و به ترتیب اجرا میشوند. هیچ جدولی پاک نمیشود و برنامه
 * دوباره نصب نمیشود.
 *
 * قواعد ثابت:
 * - پوشه config (تنظیمات و کلیدها) و پوشه storage هرگز جایگزین نمیشوند.
 * - از فایلهای فعلی پیش از جایگزینی پشتیبان گرفته میشود.
 * - پس از نصب کامل، installer دوباره ساخته نمیشود.
 * - مسیرهای ناامن بسته (..، مسیر مطلق) کنار گذاشته میشوند.
 */
final class Updater
{
    public const MAX_BYTES = 20971520;

    public const DEFAULT_REPO = 'https://github.com/sirrezazolala-wp/royal-code-crm';

    public const DEFAULT_MANIFEST = 'https://raw.githubusercontent.com/sirrezazolala-wp/royal-code-crm/main/version.json';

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
     * تنظیمات بهروزرسانی از config/update.php؛ اگر نبود، مقدار پیشفرض.
     *
     * @return array{manifest_url: string, token: string, max_bytes: int}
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
            ? trim($settings['repo_url'])
            : self::DEFAULT_REPO;
        if (!preg_match('#^https://#i', $repo)) {
            $repo = self::DEFAULT_REPO;
        }

        $zip = isset($settings['zip_url']) && is_string($settings['zip_url'])
            ? trim($settings['zip_url'])
            : $repo . '/archive/refs/heads/main.zip';
        if (!preg_match('#^https://#i', $zip)) {
            $zip = $repo . '/archive/refs/heads/main.zip';
        }

        $maxBytes = (int) ($settings['max_bytes'] ?? self::MAX_BYTES);
        return [
            'manifest_url' => $url,
            'repo_url' => $repo,
            'zip_url' => $zip,
            'token' => isset($settings['token']) && is_string($settings['token']) ? trim($settings['token']) : '',
            'max_bytes' => $maxBytes > 0 ? $maxBytes : self::MAX_BYTES,
        ];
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
     * فایل نسخه‌ها را می‌خواند.
     *
     * @return array{version: string, zip: string, notes: string, released: string}
     */
    public static function fetchManifest(string $root): array
    {
        $settings = self::settings($root);
        $json = self::fetch($settings['manifest_url'], $settings['token'], $settings['max_bytes']);
        return self::parseManifest($json);
    }

    /**
     * @return array{version: string, zip: string, notes: string, released: string}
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
        if ($zip !== '' && preg_match('#^https://#i', $zip) !== 1) {
            throw new RuntimeException('نشانی بسته نسخه جدید معتبر نیست.');
        }
        return [
            'version' => $version,
            'zip' => $zip,
            'notes' => isset($data['notes']) && is_string($data['notes']) ? trim($data['notes']) : '',
            'released' => isset($data['released']) && is_string($data['released']) ? trim($data['released']) : '',
        ];
    }

    /** @param array{version: string, zip: string, notes: string, released: string} $manifest */
    public static function saveManifest(string $root, array $manifest): void
    {
        self::ensureDir(self::updateDir($root));
        $data = $manifest + ['checked_at' => gmdate('Y-m-d H:i:s')];
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || @file_put_contents(self::manifestPath($root), $json) === false) {
            throw new RuntimeException('ذخیره فایل نسخه‌ها ممکن نشد.');
        }
    }

    /**
     * آخرین نتیجه بررسی به‌روزرسانی؛ اگر بررسی نشده باشد null.
     *
     * @return array{version: string, zip: string, notes: string, released: string, checked_at: string}|null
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
        $version = isset($data['version']) && is_string($data['version']) ? $data['version'] : '';
        if (preg_match('/^\d+(?:\.\d+){1,3}$/', $version) !== 1) {
            return null;
        }
        return [
            'version' => $version,
            'zip' => isset($data['zip']) && is_string($data['zip']) ? $data['zip'] : '',
            'notes' => isset($data['notes']) && is_string($data['notes']) ? $data['notes'] : '',
            'released' => isset($data['released']) && is_string($data['released']) ? $data['released'] : '',
            'checked_at' => isset($data['checked_at']) && is_string($data['checked_at']) ? $data['checked_at'] : '',
        ];
    }

    /**
     * بسته نسخه جدید را دانلود می‌کند و مسیر فایل را برمی‌گرداند.
     * اگر نشانی بسته در فایل نسخه‌ها نباشد، از تنظیمات به‌روزرسانی خوانده می‌شود.
     *
     * @param array{version: string, zip: string} $manifest
     */
    public static function downloadPackage(string $root, array $manifest): string
    {
        $settings = self::settings($root);
        $url = $manifest['zip'] === '' ? $settings['zip_url'] : $manifest['zip'];
        $body = self::fetch($url, $settings['token'], $settings['max_bytes']);
        if (!str_starts_with($body, 'PK')) {
            throw new RuntimeException(
                'فایل دانلودی ZIP نیست. اگر مخزن خصوصی است، فایل ZIP را از گیت‌هاب بگیرید و آپلود کنید.'
            );
        }
        $path = self::packagePath($root);
        if (!self::ensureDir(dirname($path)) || @file_put_contents($path, $body) === false) {
            throw new RuntimeException('ذخیره بسته در storage/updates ممکن نشد.');
        }
        return $path;
    }

    /** بسته ZIP را در storage/updates/stage باز می‌کند و شماره نسخه‌اش را برمی‌گرداند. */
    public static function stage(string $root, string $zipPath): string
    {
        if (!is_file($zipPath)) {
            throw new RuntimeException('فایل بسته پیدا نشد.');
        }
        $stage = self::stageDir($root);
        self::removeDir($stage);
        if (!self::ensureDir($stage)) {
            throw new RuntimeException('پوشه storage/updates ساخته نشد. دسترسی نوشتن را بررسی کنید.');
        }

        $entries = self::entries($zipPath);
        $prefix = self::packagePrefix(array_keys($entries));
        $written = 0;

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
            $written++;
        }

        if ($written === 0 || !is_file($stage . '/app/bootstrap.php')) {
            self::removeDir($stage);
            throw new RuntimeException('این بسته برنامه نیست: app/bootstrap.php در آن پیدا نشد.');
        }

        $version = self::stagedVersion($root);
        if ($version === null) {
            self::removeDir($stage);
            throw new RuntimeException('فایل VERSION در بسته نیست یا معتبر نیست.');
        }
        return $version;
    }

    /**
     * فایل‌های بسته آماده را جایگزین می‌کند و از فایل‌های فعلی پشتیبان می‌گیرد.
     *
     * @return array{version: string, backup: string, files: int}
     */
    public static function apply(string $root): array
    {
        $version = self::stagedVersion($root);
        if ($version === null) {
            throw new RuntimeException('بسته‌ای برای نصب آماده نیست.');
        }
        $backup = self::newBackupDir($root);
        $files = self::copyTree(
            $root,
            self::stageDir($root),
            $backup,
            is_file(rtrim($root, '/') . '/config/installed.lock'),
            true
        );
        self::removeDir(self::stageDir($root));
        return ['version' => $version, 'backup' => $backup, 'files' => $files];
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
        @unlink(self::packagePath($root));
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
        if (in_array($relative, self::FILES, true)) {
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
     * خواندن محتوای فایل‌های بسته. افزونه zip ترجیح دارد و در نبود آن Phar.
     *
     * @return array<string, string>
     */
    private static function entries(string $zipPath): array
    {
        $entries = [];

        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException('فایل ZIP خوانده نشد.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if (is_string($content)) {
                    $entries[$name] = $content;
                }
            }
            $zip->close();
            return $entries;
        }

        try {
            $phar = new PharData($zipPath);
            $base = 'phar://' . $zipPath . '/';
            foreach (new RecursiveIteratorIterator($phar) as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $path = (string) $file->getPathname();
                $name = str_starts_with($path, $base) ? substr($path, strlen($base)) : '';
                $content = @file_get_contents($path);
                if ($name !== '' && is_string($content)) {
                    $entries[$name] = $content;
                }
            }
        } catch (Throwable $e) {
            throw new RuntimeException('فایل ZIP خوانده نشد. افزونه zip روی هاست فعال نیست.');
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
        $dir = rtrim($root, '/') . '/storage/backups/files-' . gmdate('Ymd-His');
        if (!self::ensureDir($dir)) {
            throw new RuntimeException('ساخت پوشه پشتیبان ممکن نشد.');
        }
        return $dir;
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

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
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

            $target = rtrim($root, '/') . '/' . $relative;
            if (!self::ensureDir(dirname($target))) {
                throw new RuntimeException('ساخت پوشه ' . $relative . ' ممکن نشد.');
            }
            if (is_file($target)) {
                $saved = rtrim($backup, '/') . '/' . $relative;
                if (self::ensureDir(dirname($saved))) {
                    @copy($target, $saved);
                }
            }
            if (!@copy($path, $target)) {
                throw new RuntimeException('نوشتن فایل ' . $relative . ' ممکن نشد.');
            }
            $copied++;
        }

        if ($required && $copied === 0) {
            throw new RuntimeException('فایلی برای جایگزینی پیدا نشد.');
        }
        return $copied;
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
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
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'RoyalCrmUpdater/1.0',
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_MAXFILESIZE => $maxBytes,
            ]);
            $body = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $error = curl_error($handle);
            curl_close($handle);

            if (!is_string($body)) {
                throw new RuntimeException('دانلود انجام نشد: ' . $error);
            }
            if ($status !== 200) {
                throw new RuntimeException('سرور دانلود با کد ' . $status . ' پاسخ داد.');
            }
            if (strlen($body) > $maxBytes) {
                throw new RuntimeException('حجم فایل دانلودی بیش از حد مجاز است.');
            }
            return $body;
        }

        $header = "User-Agent: RoyalCrmUpdater/1.0\r\n" . $accept . "\r\n" . ($auth === '' ? '' : $auth . "\r\n");
        $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 60, 'header' => $header]]);
        $body = @file_get_contents($url, false, $context, 0, $maxBytes);
        if (!is_string($body)) {
            throw new RuntimeException('دانلود انجام نشد. curl یا allow_url_fopen لازم است.');
        }
        return $body;
    }
}
