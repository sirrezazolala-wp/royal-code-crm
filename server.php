<?php

declare(strict_types=1);

/*
 * سرور داخلی PHP برای توسعه لوکال:
 *
 *   php -S localhost:8000 server.php
 *
 * سپس http://localhost:8000/install.php را باز کنید.
 * روی Apache یا nginx (هاست) به این فایل نیازی نیست؛ .htaccess همان کار را می‌کند.
 *
 * این فایل همان کار .htaccess ریشه را می‌کند: پوشه‌های داخلی را می‌بندد،
 * فایل‌های عمومی را از public سرو می‌کند و بقیه درخواست‌ها را به index.php می‌برد.
 */

$path = '/' . trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');

if (str_contains($path, '..')) {
    http_response_code(400);
    exit('درخواست نامعتبر.');
}

if (preg_match('#^/(?:app|bin|config|database|docs|storage|tests|\.git|\.github)(?:/|$)#', $path)) {
    http_response_code(403);
    exit('دسترسی ممنوع.');
}

// The root entry point emits /public/assets; the public-root layout uses /assets.
$assetPath = str_starts_with($path, '/public/assets/') ? substr($path, strlen('/public')) : $path;
if (str_starts_with($assetPath, '/assets/')) {
    $asset = __DIR__ . '/public' . $assetPath;
    if (is_file($asset)) {
        $types = [
            'css' => 'text/css; charset=utf-8',
            'js' => 'text/javascript; charset=utf-8',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            'woff2' => 'font/woff2',
        ];
        $extension = strtolower((string) pathinfo($asset, PATHINFO_EXTENSION));
        header('Content-Type: ' . ($types[$extension] ?? 'application/octet-stream'));
        readfile($asset);
        return true;
    }
}

$publicFile = __DIR__ . '/public' . $path;
if ($path !== '/' && is_file($publicFile)) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/index.php';
