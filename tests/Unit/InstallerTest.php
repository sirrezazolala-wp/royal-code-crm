<?php

declare(strict_types=1);

use RoyalCrm\Core\Installer;
use RoyalCrm\Support\ConfigFile;

final class InstallerTest extends TestCase
{
    public function testConfigFileRoundTripKeepsSecretsAndPersianText(): void
    {
        $config = [
            'app' => [
                'name' => 'CRM رویال‌کد',
                'debug' => false,
                'base_path' => '/crm',
                'session_idle_minutes' => 120,
            ],
            'db' => [
                'host' => 'localhost',
                'port' => 3306,
                'name' => 'royal_crm',
                'user' => 'royal_user',
                'password' => "a'b\\c\"d\nخط دوم",
            ],
        ];

        $path = tempnam(sys_get_temp_dir(), 'crm-config-');
        $this->assertTrue(is_string($path), 'ساخت فایل موقت ممکن نشد');
        try {
            ConfigFile::write($path, $config);
            $this->assertSame($config, ConfigFile::read($path), 'تنظیمات نوشته‌شده همانی نیست که خوانده می‌شود');
        } finally {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testRenderedConfigHasNoPlaceholder(): void
    {
        $source = ConfigFile::render(Installer::defaultConfig([
            'host' => 'localhost',
            'port' => 3306,
            'name' => 'db',
            'user' => 'user',
            'password' => '',
        ]));

        $this->assertTrue(str_starts_with($source, '<?php'), 'فایل تنظیمات باید با <?php شروع شود');
        $this->assertTrue(!str_contains($source, 'CHANGE_ME'), 'مقدار نمونه در فایل نهایی مانده است');
        $this->assertTrue(str_contains($source, 'declare(strict_types=1)'), 'declare در فایل نیست');
    }

    public function testMissingOrBrokenConfigReadsAsNull(): void
    {
        $this->assertSame(null, ConfigFile::read(ROOT_PATH . '/config/missing-' . bin2hex(random_bytes(4)) . '.php'));

        $path = tempnam(sys_get_temp_dir(), 'crm-broken-');
        $this->assertTrue(is_string($path), 'ساخت فایل موقت ممکن نشد');
        try {
            file_put_contents($path, "<?php\nreturn [;\n");
            $this->assertSame(null, ConfigFile::read($path), 'فایل خراب نباید آرایه برگرداند');
        } finally {
            if (is_string($path) && is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testDefaultConfigUsesGivenDatabaseAndSafeDefaults(): void
    {
        $config = Installer::defaultConfig([
            'host' => 'db.local',
            'port' => '3307',
            'name' => 'royal_crm',
            'user' => 'royal_user',
            'password' => 'secret',
        ], '/crm');

        $this->assertSame(false, $config['app']['debug'], 'debug در محیط نصب باید false باشد');
        $this->assertSame('/crm', $config['app']['base_path']);
        $this->assertSame('db.local', $config['db']['host']);
        $this->assertSame(3307, $config['db']['port']);
        $this->assertSame('secret', $config['db']['password']);
        $this->assertTrue(
            strlen((string) $config['app']['setup_token']) >= 32,
            'کد راه‌اندازی باید حداقل ۳۲ نویسه باشد'
        );
    }

    public function testBasePathIsDetectedFromScriptName(): void
    {
        $this->assertSame('', Installer::basePathFromScript('/install.php'));
        $this->assertSame('', Installer::basePathFromScript('install.php'));
        $this->assertSame('/crm', Installer::basePathFromScript('/crm/install.php'));
        $this->assertSame('/crm/public', Installer::basePathFromScript('/crm/public/install.php'));
    }

    public function testRequirementsCoverEveryCheck(): void
    {
        $requirements = Installer::requirements(ROOT_PATH);
        $this->assertTrue(count($requirements) >= 5, 'بررسی‌های پیش‌نیاز کم است');

        foreach ($requirements as $requirement) {
            $this->assertTrue(
                isset($requirement['label'], $requirement['ok'], $requirement['hint']),
                'هر بررسی باید برچسب، وضعیت و توضیح داشته باشد'
            );
            $this->assertTrue(is_bool($requirement['ok']), 'وضعیت هر بررسی باید بولی باشد');
        }
    }

    public function testInstallKeyFileIsRequiredAndCompared(): void
    {
        $root = sys_get_temp_dir() . '/crm-installer-' . bin2hex(random_bytes(4));
        mkdir($root . '/config', 0777, true);

        try {
            $this->assertTrue(!Installer::keyExists($root), 'بدون فایل کلید نباید کلیدی وجود داشته باشد');
            $this->assertTrue(!Installer::keyMatches($root, 'anything'), 'بدون فایل کلید نباید نصب ممکن باشد');

            $key = bin2hex(random_bytes(16));
            file_put_contents($root . '/config/install.key', $key . "\n");

            $this->assertTrue(Installer::keyExists($root), 'کلید نوشته‌شده پیدا نشد');
            $this->assertTrue(Installer::keyMatches($root, $key), 'کلید درست قبول نشد');
            $this->assertTrue(!Installer::keyMatches($root, str_repeat('b', 32)), 'کلید اشتباه قبول شد');
        } finally {
            @unlink($root . '/config/install.key');
            @rmdir($root . '/config');
            @rmdir($root);
        }
    }
}
