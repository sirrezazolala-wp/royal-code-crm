<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use PDO;

/**
 * اجرای مهاجرت‌های نسخه‌دار به ترتیب نام فایل؛ هر فایل فقط یک بار اجرا می‌شود.
 * دستورهای DDL در MySQL تراکنش را خودکار commit می‌کنند، پس هر فایل باید
 * کوچک و قابل بازیابی باشد و پیش از اجرا پشتیبان گرفته شود.
 */
final class Migrator
{
    /** @return list<string> نام فایل‌هایی که در این اجرا اعمال شدند */
    public static function run(PDO $pdo, string $dir): array
    {
        $applied = [];
        foreach (self::pending($pdo, $dir) as $name) {
            foreach (self::statements((string) file_get_contents(rtrim($dir, '/') . '/' . $name)) as $sql) {
                $pdo->exec($sql);
            }
            $stmt = $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, UTC_TIMESTAMP())');
            $stmt->execute([$name]);
            $applied[] = $name;
        }
        return $applied;
    }

    /**
     * فایل‌های مهاجرتی که هنوز اجرا نشده‌اند، به ترتیب نام.
     *
     * @return list<string>
     */
    public static function pending(PDO $pdo, string $dir): array
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(100) NOT NULL,
                applied_at DATETIME NOT NULL,
                PRIMARY KEY (version)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $done = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

        $files = glob(rtrim($dir, '/') . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $pending = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!in_array($name, $done, true)) {
                $pending[] = $name;
            }
        }
        return $pending;
    }

    /**
     * دستورهای SQL یک فایل را جدا می‌کند. خطوط توضیح (--) حذف می‌شوند.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $lines = array_filter(
            explode("\n", $sql),
            static fn (string $line): bool => !str_starts_with(trim($line), '--')
        );
        $parts = array_map('trim', explode(';', implode("\n", $lines)));
        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
