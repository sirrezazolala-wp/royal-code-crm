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
}
