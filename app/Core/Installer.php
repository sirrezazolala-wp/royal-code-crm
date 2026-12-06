<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use RoyalCrm\Repositories\UserRepository;
use RoyalCrm\Services\UserService;
use RoyalCrm\Support\ConfigFile;

/**
 * نصب برنامه: ساخت config/config.php، ساخت جداول و ساخت اولین حساب مدیر.
 *
 * دو نقطه ورود دارد:
 * - public/install.php برای هاست اشتراکی و لوکال‌هاست، بدون ترمینال
 * - bin/install.php برای SSH یا ترمینال لوکال
 *
 * پس از نصب، فایل config/installed.lock ساخته می‌شود تا نصب دوباره از این
 * نقاط ورود ممکن نباشد. فایل کلید config/install.key فقط اجازه نصب را
 * به کسی می‌دهد که به فایل‌های هاست دسترسی دارد.
 */
final class Installer
{
    public const MIN_PHP = '8.2.0';
    public const MIN_KEY_CHARS = 16;

    public static function configPath(string $root): string
    {
        return rtrim($root, '/') . '/config/config.php';
    }

    public static function lockPath(string $root): string
    {
        return rtrim($root, '/') . '/config/installed.lock';
    }

    public static function keyPath(string $root): string
    {
        return rtrim($root, '/') . '/config/install.key';
    }

    public static function isInstalled(string $root): bool
    {
        return is_file(self::lockPath($root));
    }

    /**
     * آدرس پایه از مسیر اسکریپت. اگر برنامه روی ریشه دامنه باشد خالی است،
     * برای آدرس /crm/public/install.php برابر /crm/public می‌شود.
     */
    public static function basePathFromScript(string $scriptName): string
    {
        $dir = str_replace('\\', '/', dirname($scriptName));
        if ($dir === '/' || $dir === '.' || $dir === '') {
            return '';
        }
        return rtrim($dir, '/');
    }

    /**
     * تنظیمات پیش‌فرض برنامه به همراه تنظیمات پایگاه داده.
     *
     * @param array<string, mixed> $db
     * @return array<string, mixed>
     */
    public static function defaultConfig(array $db, string $basePath = ''): array
    {
        return [
            'app' => [
                'name' => 'CRM رویال‌کد',
                'debug' => false,
                'base_path' => $basePath === '/' ? '' : rtrim($basePath, '/'),
                'session_name' => 'royalcrm_sid',
                'session_idle_minutes' => 120,
                'setup_token' => bin2hex(random_bytes(32)),
            ],
            'db' => [
                'host' => (string) ($db['host'] ?? ''),
                'port' => (int) ($db['port'] ?? 3306),
                'name' => (string) ($db['name'] ?? ''),
                'user' => (string) ($db['user'] ?? ''),
                'password' => (string) ($db['password'] ?? ''),
            ],
        ];
    }

    /**
     * پیش‌نیازهای نصب. هر مورد برچسب، وضعیت و توضیح دارد و همه باید برقرار باشند.
     *
     * @return list<array{label: string, ok: bool, hint: string}>
     */
    public static function requirements(string $root): array
    {
        $root = rtrim($root, '/');
        $configDir = $root . '/config';
        $configFile = self::configPath($root);

        return [
            [
                'label' => 'PHP نسخه ۸.۲ یا بالاتر',
                'ok' => version_compare(PHP_VERSION, self::MIN_PHP, '>='),
                'hint' => 'نسخه فعلی: ' . PHP_VERSION,
            ],
            [
                'label' => 'افزونه pdo_mysql',
                'ok' => extension_loaded('pdo_mysql'),
                'hint' => 'برای اتصال به MySQL یا MariaDB',
            ],
            [
                'label' => 'افزونه mbstring',
                'ok' => extension_loaded('mbstring'),
                'hint' => 'برای متن‌های فارسی',
            ],
            [
                'label' => 'افزونه session',
                'ok' => extension_loaded('session'),
                'hint' => 'برای نصب‌کننده و ورود کاربران',
            ],
            [
                'label' => 'پوشه config',
                'ok' => is_dir($configDir),
                'hint' => $configDir,
            ],
            [
                'label' => 'دسترسی نوشتن به config',
                'ok' => is_dir($configDir) && (
                    is_file($configFile) ? is_writable($configFile) : is_writable($configDir)
                ),
                'hint' => 'دسترسی پوشه و فایل را 755 و 644 کنید',
            ],
        ];
    }

    /** @param list<array{label: string, ok: bool, hint: string}> $requirements */
    public static function allOk(array $requirements): bool
    {
        foreach ($requirements as $requirement) {
            if (!$requirement['ok']) {
                return false;
            }
        }
        return true;
    }

    public static function keyExists(string $root): bool
    {
        $path = self::keyPath($root);
        if (!is_file($path)) {
            return false;
        }
        return strlen(trim((string) file_get_contents($path))) >= self::MIN_KEY_CHARS;
    }

    /** کلید واردشده با فایل config/install.key مقایسه می‌شود. */
    public static function keyMatches(string $root, string $given): bool
    {
        if (!self::keyExists($root)) {
            return false;
        }
        $key = trim((string) file_get_contents(self::keyPath($root)));
        return hash_equals($key, trim($given));
    }

    /**
     * اتصال به پایگاه داده. در صورت نیاز، پایگاه داده ساخته می‌شود.
     *
     * @param array<string, mixed> $db
     */
    public static function connect(array $db, bool $createDatabase = false): PDO
    {
        try {
            return Database::connect($db);
        } catch (PDOException $e) {
            if (!$createDatabase) {
                throw $e;
            }
        }

        $name = (string) ($db['name'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new RuntimeException('برای ساخت خودکار، نام پایگاه داده فقط حروف انگلیسی، عدد و زیرخط باشد.');
        }
        Database::connectServer($db)->exec(
            'CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
        return Database::connect($db);
    }

    /**
     * تعداد کاربران؛ اگر جدول کاربران هنوز ساخته نشده باشد صفر است.
     */
    public static function usersCount(PDO $pdo): int
    {
        try {
            return (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * نوشتن تنظیمات، اجرای مهاجرت‌ها و ساخت اولین مدیر.
     * خطاهای اعتبارسنجی همان ValidationException برنامه است.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $admin
     */
    public static function install(string $root, array $config, array $admin): int
    {
        ConfigFile::write(self::configPath($root), $config);

        $pdo = Database::connect((array) $config['db']);
        Database::setConnection($pdo);
        Migrator::run($pdo, rtrim($root, '/') . '/database/migrations');

        if (UserRepository::countAll() > 0) {
            throw new RuntimeException('این پایگاه داده از قبل کاربر دارد. برای نصب دوباره پایگاه داده تازه بسازید.');
        }

        $admin['role'] = 'admin';
        $adminId = UserService::create($admin);
        self::lock($root);
        return $adminId;
    }

    /** ثبت پایان نصب؛ پس از این، نصب‌کننده کاری انجام نمی‌دهد. */
    public static function lock(string $root): void
    {
        @file_put_contents(
            self::lockPath($root),
            'نصب در ' . gmdate('Y-m-d H:i:s') . " UTC انجام شد.\nفایل public/install.php را پاک کنید.\n"
        );
    }
}
