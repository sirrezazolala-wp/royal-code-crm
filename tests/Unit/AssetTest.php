<?php

declare(strict_types=1);

require_once ROOT_PATH . '/app/helpers.php';

if (!defined('APP_BASE_PATH')) {
    define('APP_BASE_PATH', '/crm');
}
if (!defined('ROOT_PUBLIC_SHIM')) {
    define('ROOT_PUBLIC_SHIM', true);
}

final class AssetTest extends TestCase
{
    public function testAssetsUseTheDirectPublicPathForRootShim(): void
    {
        $file = ROOT_PATH . '/public/assets/app.css';
        $expected = '/crm/public/assets/app.css?v=' . (int) filemtime($file);

        $this->assertSame($expected, asset('/assets/app.css'));
    }

    public function testApacheConfigUsesApacheStyleComments(): void
    {
        foreach ([ROOT_PATH . '/.htaccess', ROOT_PATH . '/public/.htaccess'] as $file) {
            $contents = file_get_contents($file);
            $this->assertTrue(is_string($contents), 'فایل htaccess خوانده نشد');
            $this->assertTrue(!str_contains($contents, '<!--'), 'کامنت HTML در htaccess معتبر نیست');
        }
    }
}
