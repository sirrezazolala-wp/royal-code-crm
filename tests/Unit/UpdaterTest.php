<?php

declare(strict_types=1);

use RoyalCrm\Core\Updater;

final class UpdaterTest extends TestCase
{
    public function testVersionComparison(): void
    {
        $this->assertTrue(Updater::isNewer('0.2.0', '0.1.0'), 'نسخه بالاتر باید تازه باشد');
        $this->assertTrue(Updater::isNewer('0.10.0', '0.9.0'), 'مقایسه باید عددی باشد، نه متنی');
        $this->assertTrue(!Updater::isNewer('0.2.0', '0.2.0'), 'نسخه یکسان تازه نیست');
        $this->assertTrue(!Updater::isNewer('0.1.9', '0.2.0'), 'نسخه پایین‌تر تازه نیست');
    }

    public function testOnlyProjectFilesAreReplaced(): void
    {
        $this->assertTrue(Updater::shouldReplace('app/Core/Auth.php'), 'فایل برنامه');
        $this->assertTrue(Updater::shouldReplace('public/assets/app.css'), 'فایل عمومی');
        $this->assertTrue(Updater::shouldReplace('database/migrations/002_x.sql'), 'مهاجرت تازه');
        $this->assertTrue(Updater::shouldReplace('VERSION'), 'فایل نسخه');
        $this->assertTrue(!Updater::shouldReplace('config/config.php'), 'تنظیمات هرگز جایگزین نمی‌شود');
        $this->assertTrue(!Updater::shouldReplace('config/update.php'), 'تنظیمات به‌روزرسانی');
        $this->assertTrue(!Updater::shouldReplace('storage/updates/stage/app/x.php'), 'پوشه storage');
        $this->assertTrue(!Updater::shouldReplace('../evil.php'), 'مسیر بیرون پروژه');
        $this->assertTrue(!Updater::shouldReplace('public/../../config/config.php'), 'مسیر بیرون پروژه');
        $this->assertTrue(!Updater::shouldReplace('random.txt'), 'فایل ناشناخته');
    }

    public function testEntryNamesAreMadeRelative(): void
    {
        $this->assertSame(
            'app/Core/Auth.php',
            Updater::normalizeEntry('royal-code-crm-main/app/Core/Auth.php', 'royal-code-crm-main/')
        );
        $this->assertSame('app/Core/Auth.php', Updater::normalizeEntry('app/Core/Auth.php', ''));
        $this->assertSame(null, Updater::normalizeEntry('royal-code-crm-main/__MACOSX/x', 'royal-code-crm-main/'));
        $this->assertSame(null, Updater::normalizeEntry('pkg/../x.php', 'pkg/'));
        $this->assertSame(null, Updater::normalizeEntry('/etc/passwd', ''));
    }

    public function testManifestParsing(): void
    {
        $manifest = Updater::parseManifest('{"version":"0.2.0","zip":"https://example.com/a.zip","notes":"x"}');
        $this->assertSame('0.2.0', $manifest['version']);
        $this->assertSame('https://example.com/a.zip', $manifest['zip']);
        $this->assertSame('x', $manifest['notes']);

        $this->assertSame('', Updater::parseManifest('{"version":"0.2.0"}')['zip'], 'نشانی بسته اختیاری است');
        $this->assertThrows(RuntimeException::class, static fn () => Updater::parseManifest('not json'));
        $this->assertThrows(RuntimeException::class, static fn () => Updater::parseManifest('{"version":"beta"}'));
        $this->assertThrows(
            RuntimeException::class,
            static fn () => Updater::parseManifest('{"version":"1.0.0","zip":"http://example.com/a.zip"}')
        );
    }

    public function testCurrentVersionComesFromVersionFile(): void
    {
        $version = Updater::currentVersion(ROOT_PATH);
        $this->assertTrue(
            preg_match('/^\d+(?:\.\d+){1,3}$/', $version) === 1,
            'فایل VERSION در ریشه پروژه نیست یا شماره نسخه معتبر نیست'
        );
        $this->assertSame('0.0.0', Updater::currentVersion(ROOT_PATH . '/nowhere-' . bin2hex(random_bytes(3))));
    }

    public function testSettingsHaveSafeDefaults(): void
    {
        $settings = Updater::settings(ROOT_PATH);
        $this->assertTrue(str_starts_with($settings['manifest_url'], 'https://'), 'نشانی نسخه‌ها باید https باشد');
        $this->assertTrue($settings['max_bytes'] > 0, 'حداکثر حجم بسته باید مثبت باشد');
    }

    public function testZipIsStagedAndAppliedWithoutTouchingConfig(): void
    {
        if (!class_exists(ZipArchive::class)) {
            return; // بدون افزونه zip این تست اجرا نمی‌شود
        }

        $root = sys_get_temp_dir() . '/crm-update-' . bin2hex(random_bytes(4));
        mkdir($root . '/app', 0777, true);
        mkdir($root . '/config', 0777, true);
        mkdir($root . '/storage', 0777, true);
        file_put_contents($root . '/VERSION', "0.1.0\n");
        file_put_contents($root . '/app/bootstrap.php', "<?php // نسخه قدیمی\n");
        file_put_contents($root . '/config/config.php', "<?php return ['x' => 1];\n");
        file_put_contents($root . '/config/installed.lock', "ثبت\n");

        $remove = static function (string $dir) use (&$remove): void {
            if (!is_dir($dir)) {
                return;
            }
            foreach (scandir($dir) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . '/' . $item;
                is_dir($path) ? $remove($path) : @unlink($path);
            }
            @rmdir($dir);
        };

        try {
            $zipPath = $root . '/package.zip';
            $zip = new ZipArchive();
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('pkg/VERSION', "0.2.0\n");
            $zip->addFromString('pkg/app/bootstrap.php', "<?php // نسخه تازه\n");
            $zip->addFromString('pkg/config/config.php', "<?php // نباید جایگزین شود\n");
            $zip->addFromString('pkg/install.php', "<?php // نصب‌کننده\n");
            $zip->close();

            $this->assertSame('0.2.0', Updater::stage($root, $zipPath), 'نسخه بسته خوانده نشد');
            $this->assertSame('0.2.0', Updater::stagedVersion($root));

            $result = Updater::apply($root);
            $this->assertSame('0.2.0', $result['version']);
            $this->assertSame(2, $result['files'], 'فقط VERSION و app/bootstrap.php باید جایگزین شوند');

            $this->assertSame(
                "<?php // نسخه تازه\n",
                (string) file_get_contents($root . '/app/bootstrap.php'),
                'فایل برنامه جایگزین نشد'
            );
            $this->assertSame(
                "<?php return ['x' => 1];\n",
                (string) file_get_contents($root . '/config/config.php'),
                'فایل تنظیمات نباید تغییر کند'
            );
            $this->assertTrue(!is_file($root . '/install.php'), 'installer پس از نصب کامل دوباره ساخته نمی‌شود');
            $this->assertSame(
                "<?php // نسخه قدیمی\n",
                (string) file_get_contents($result['backup'] . '/app/bootstrap.php'),
                'از فایل قبلی پشتیبان گرفته نشد'
            );
            $this->assertSame(null, Updater::stagedVersion($root), 'بسته پس از نصب پاک می‌شود');
        } finally {
            $remove($root);
        }
    }
}
