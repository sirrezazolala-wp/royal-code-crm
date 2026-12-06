<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

/**
 * نمایش قالب‌های app/Views با یک چیدمان (layout). خروجی با e() escape می‌شود.
 */
final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data = [], string $layout = 'layout'): void
    {
        $data += ['user' => Auth::user(), 'flashes' => Session::pullFlashes()];
        $content = self::capture(self::file($template), $data);
        echo self::capture(self::file('layouts/' . $layout), $data + ['content' => $content]);
    }

    /**
     * صفحه خطا بدون کاربر و بدون دسترسی به پایگاه داده، برای 403/404/405/500.
     */
    public static function abort(int $code): never
    {
        http_response_code($code);
        $content = self::capture(self::file('errors/error'), ['code' => $code]);
        echo self::capture(self::file('layouts/plain'), ['content' => $content, 'user' => null, 'flashes' => []]);
        exit;
    }

    private static function file(string $name): string
    {
        return ROOT_PATH . '/app/Views/' . $name . '.php';
    }

    /** @param array<string, mixed> $data */
    private static function capture(string $file, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}
