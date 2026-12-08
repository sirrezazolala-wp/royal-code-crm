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
        $this->assertTrue(Updater::shouldReplace('.htaccess'), 'قواعد ریشه باید با به‌روزرسانی قابل بازیابی باشند');
        $this->assertTrue(Updater::shouldReplace('config/packages.php'), 'کاتالوگ قابل انتشار پکیج‌ها');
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
        $json = json_encode([
            'version' => '0.2.0',
            'zip' => 'https://example.com/a.zip',
            'notes' => 'x',
            'released' => '2026-01-02',
            'sha256' => str_repeat('a', 64),
            'signature' => base64_encode('signature'),
        ], JSON_UNESCAPED_SLASHES);
        $manifest = Updater::parseManifest((string) $json);
        $this->assertSame('0.2.0', $manifest['version']);
        $this->assertSame('https://example.com/a.zip', $manifest['zip']);
        $this->assertSame('x', $manifest['notes']);
        $this->assertTrue(str_contains(Updater::signaturePayload($manifest), "\n"), 'payload باید سطرهای canonical داشته باشد');

        $this->assertThrows(RuntimeException::class, static fn () => Updater::parseManifest('not json'));
        $this->assertThrows(RuntimeException::class, static fn () => Updater::parseManifest('{"version":"beta"}'));
        $this->assertThrows(
            RuntimeException::class,
            static fn () => Updater::parseManifest('{"version":"1.0.0","zip":"http://example.com/a.zip"}')
        );
        $invalidDate = str_replace('2026-01-02', '2026-02-30', (string) $json);
        $this->assertThrows(RuntimeException::class, static fn () => Updater::parseManifest($invalidDate));
    }

    public function testManifestSignatureRejectsAlteredFields(): void
    {
        $keys = $this->createReleaseKeyPair();
        $manifest = [
            'version' => '0.4.0',
            'released' => '2026-01-02',
            'notes' => 'signed release',
            'zip' => 'https://example.com/release.zip',
            'sha256' => str_repeat('a', 64),
        ];
        openssl_sign(Updater::signaturePayload($manifest), $signature, $keys['private'], OPENSSL_ALGO_SHA256);
        $manifest['signature'] = base64_encode($signature);
        Updater::verifyManifest($manifest, $keys['public']);

        $manifest['notes'] = 'altered release';
        $this->assertThrows(RuntimeException::class, static fn () => Updater::verifyManifest($manifest, $keys['public']));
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

        $root = sys_get_temp_dir() . '/crm-update-settings-' . bin2hex(random_bytes(4));
        mkdir($root . '/config', 0777, true);
        try {
            file_put_contents($root . '/config/update.php', "<?php return ['max_bytes' => 999999999];\n");
            $this->assertSame(
                Updater::MAX_BYTES,
                Updater::settings($root)['max_bytes'],
                'حداکثر حجم دانلود نباید از سقف بسته بیشتر شود'
            );

            file_put_contents($root . '/config/update.php', "<?php return ['max_bytes' => 1024];\n");
            $this->assertSame(1024, Updater::settings($root)['max_bytes'], 'محدودیت کوچک‌تر باید حفظ شود');
        } finally {
            @unlink($root . '/config/update.php');
            @rmdir($root . '/config');
            @rmdir($root);
        }
    }

    public function testAutomaticUpdatesStayDisabledInManualPreviewEvenWithConfig(): void
    {
        $root = sys_get_temp_dir() . '/crm-update-disabled-' . bin2hex(random_bytes(4));
        mkdir($root . '/config', 0777, true);
        try {
            file_put_contents($root . '/config/update.php', "<?php return [];" . PHP_EOL);
            $this->assertTrue(!Updater::settings($root)['auto_updates_enabled'], 'به‌روزرسانی خودکار باید پیش‌فرض خاموش باشد');
            $this->assertThrows(RuntimeException::class, static fn () => Updater::assertAutoUpdatesEnabled($root));

            file_put_contents(
                $root . '/config/update.php',
                "<?php return ['auto_updates_enabled' => true, 'public_key' => 'configured'];" . PHP_EOL
            );
            $this->assertTrue(!Updater::settings($root)['auto_updates_enabled'], 'حتی تنظیم صریح نیز در پیش‌انتشار 0.4 updater را روشن نکند');
            $this->assertThrows(RuntimeException::class, static fn () => Updater::assertAutoUpdatesEnabled($root));
        } finally {
            @unlink($root . '/config/update.php');
            @rmdir($root . '/config');
            @rmdir($root);
        }
    }

    public function testZipIsStagedAndAppliedWithoutTouchingConfig(): void
    {
        if (!class_exists(ZipArchive::class)) {
            return; // بدون افزونه zip این تست اجرا نمی‌شود
        }

        $root = sys_get_temp_dir() . '/crm-update-' . bin2hex(random_bytes(4));
        $outside = sys_get_temp_dir() . '/crm-update-outside-' . bin2hex(random_bytes(4));
        $symlinkCreated = false;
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
                if (is_link($path)) {
                    @unlink($path);
                } elseif (is_dir($path)) {
                    $remove($path);
                } else {
                    @unlink($path);
                }
            }
            @rmdir($dir);
        };

        try {
            $zipPath = $root . '/package.zip';
            $zip = new ZipArchive();
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('pkg/VERSION', "0.2.0\n");
            $zip->addFromString('pkg/.htaccess', "RewriteEngine On\n");
            $zip->addFromString('pkg/app/bootstrap.php', "<?php // نسخه تازه\n");
            $zip->addFromString('pkg/config/packages.php', "<?php // کاتالوگ تازه\n");
            $zip->addFromString('pkg/config/config.php', "<?php // نباید جایگزین شود\n");
            $zip->addFromString('pkg/install.php', "<?php // نصب‌کننده\n");
            $zip->close();

            $keys = $this->createReleaseKeyPair();
            file_put_contents(
                $root . '/config/update.php',
                "<?php return " . var_export(['public_key' => $keys['public']], true) . ";\n"
            );
            $manifest = $this->signReleaseManifest([
                'version' => '0.2.0',
                'released' => '2026-01-02',
                'notes' => 'test release',
                'zip' => 'https://example.com/release.zip',
                'sha256' => (string) hash_file('sha256', $zipPath),
            ], $keys['private']);
            Updater::saveManifest($root, $manifest);
            $this->assertSame('0.2.0', Updater::cachedManifest($root)['version'] ?? null);
            $cachedPath = Updater::manifestPath($root);
            $cachedData = json_decode((string) file_get_contents($cachedPath), true);
            $cachedData['notes'] = 'tampered cache';
            file_put_contents($cachedPath, json_encode($cachedData));
            $this->assertSame(null, Updater::cachedManifest($root), 'cache دستکاری‌شده پذیرفته نشود');
            Updater::saveManifest($root, $manifest);

            mkdir($root . '/storage/updates', 0777, true);
            mkdir($outside, 0777, true);
            file_put_contents($outside . '/keep.txt', 'safe');
            $symlinkCreated = @symlink($outside, $root . '/storage/updates/stage');

            $wrongHashManifest = $this->signReleaseManifest(
                array_merge($manifest, ['sha256' => str_repeat('0', 64)]),
                $keys['private']
            );
            $this->assertThrows(
                RuntimeException::class,
                static fn () => Updater::stage($root, $zipPath, $wrongHashManifest),
                'ZIP با hash نادرست نباید آماده شود'
            );
            $this->assertSame('0.2.0', Updater::stage($root, $zipPath, $manifest), 'نسخه بسته خوانده نشد');
            if ($symlinkCreated) {
                $this->assertSame(
                    'safe',
                    (string) file_get_contents($outside . '/keep.txt'),
                    'پاک‌سازی مسیر stage نباید محتویات symlink بیرونی را حذف کند'
                );
            }
            $this->assertSame('0.2.0', Updater::stagedVersion($root));
            $stagedBootstrap = $root . '/storage/updates/stage/app/bootstrap.php';
            file_put_contents($stagedBootstrap, '<?php // tampered' . PHP_EOL);
            $result = Updater::apply($root);
            $this->assertSame('0.2.0', $result['version']);
            $this->assertSame(4, $result['files'], 'VERSION، htaccess، app/bootstrap.php و کاتالوگ پکیج‌ها جایگزین می‌شوند');

            $this->assertSame(
                "<?php // نسخه تازه\n",
                (string) file_get_contents($root . '/app/bootstrap.php'),
                'فایل برنامه جایگزین نشد'
            );
            $this->assertSame(
                "RewriteEngine On\n",
                (string) file_get_contents($root . '/.htaccess'),
                'فایل htaccess غایب باید با به‌روزرسانی ساخته شود'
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
            $remove($outside);
        }
    }

    /** @return array{private: string, public: string} */
    private function createReleaseKeyPair(): array
    {
        $privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 3072,
        ]);
        if ($privateKey === false || !openssl_pkey_export($privateKey, $privatePem)) {
            throw new RuntimeException('ساخت کلید آزمایشی انتشار ممکن نشد.');
        }
        $details = openssl_pkey_get_details($privateKey);
        if (!is_array($details) || !is_string($details['key'] ?? null)) {
            throw new RuntimeException('خواندن کلید عمومی آزمایشی ممکن نشد.');
        }
        return ['private' => $privatePem, 'public' => $details['key']];
    }

    /** @param array<string, string> $manifest
     *  @return array<string, string>
     */
    private function signReleaseManifest(array $manifest, string $privatePem): array
    {
        unset($manifest['signature']);
        $privateKey = openssl_pkey_get_private($privatePem);
        if ($privateKey === false
            || !openssl_sign(Updater::signaturePayload($manifest), $signature, $privateKey, OPENSSL_ALGO_SHA256)
        ) {
            throw new RuntimeException('امضای manifest آزمایشی انجام نشد.');
        }
        $manifest['signature'] = base64_encode($signature);
        return $manifest;
    }
}
