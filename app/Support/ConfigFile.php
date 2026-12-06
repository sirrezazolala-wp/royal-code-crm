<?php

declare(strict_types=1);

namespace RoyalCrm\Support;

use RuntimeException;
use Throwable;

/**
 * خواندن و نوشتن config/config.php.
 *
 * فایل به شکل خوانا نوشته می‌شود تا بعداً بشود آن را با ویرایشگر تغییر داد.
 * نوشتن از طریق فایل موقت و rename انجام می‌شود و فایل نصفه‌کاره باقی نمی‌ماند.
 */
final class ConfigFile
{
    /** @param array<string, mixed> $config */
    public static function render(array $config): string
    {
        return "<?php\n\n"
            . "declare(strict_types=1);\n\n"
            . "/*\n"
            . " * تنظیمات CRM رویال‌کد.\n"
            . " * این فایل با installer ساخته شده است. آن را در گیت قرار ندهید\n"
            . " * و پوشه config نباید در دسترس وب باشد.\n"
            . " */\n\n"
            . 'return ' . self::export($config, 0) . ";\n";
    }

    /** @param array<string, mixed> $config */
    public static function write(string $path, array $config): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new RuntimeException('پوشه config پیدا نشد.');
        }

        $temp = @tempnam($dir, '.config.');
        if ($temp === false) {
            throw new RuntimeException('نوشتن فایل تنظیمات ممکن نشد. دسترسی نوشتن پوشه config را بررسی کنید.');
        }

        try {
            if (@file_put_contents($temp, self::render($config)) === false) {
                throw new RuntimeException('نوشتن فایل تنظیمات ممکن نشد.');
            }
            @chmod($temp, 0600);
            if (!@rename($temp, $path)) {
                throw new RuntimeException('جایگزینی فایل تنظیمات ممکن نشد.');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }

        @chmod($path, 0600);
    }

    /** @return array<string, mixed>|null */
    public static function read(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        try {
            $config = include $path;
        } catch (Throwable $e) {
            return null;
        }
        return is_array($config) ? $config : null;
    }

    private static function export(mixed $value, int $depth): string
    {
        if (is_array($value)) {
            if ($value === []) {
                return '[]';
            }
            $list = array_is_list($value);
            $pad = str_repeat('    ', $depth + 1);
            $lines = [];
            foreach ($value as $key => $item) {
                $lines[] = $pad . ($list ? '' : self::key($key) . ' => ') . self::export($item, $depth + 1) . ',';
            }
            return "[\n" . implode("\n", $lines) . "\n" . str_repeat('    ', $depth) . ']';
        }
        if (is_string($value) || is_int($value) || is_float($value)) {
            return var_export($value, true);
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return 'null';
        }
        throw new RuntimeException('مقدار نامعتبر در تنظیمات.');
    }

    private static function key(int|string $key): string
    {
        return is_int($key) ? (string) $key : var_export($key, true);
    }
}
