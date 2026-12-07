<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use PDO;
use PDOException;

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
        return Database::withAdvisoryLock('royalcrm.migrations', 30, static function () use ($pdo, $dir): array {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations (
                    version VARCHAR(100) NOT NULL,
                    applied_at DATETIME NOT NULL,
                    PRIMARY KEY (version)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );

            $applied = [];
            foreach (self::pending($pdo, $dir) as $name) {
                $path = rtrim($dir, '/') . '/' . $name;
                $sqlFile = @file_get_contents($path);
                if (!is_string($sqlFile)) {
                    throw new \RuntimeException('خواندن فایل مهاجرت ممکن نشد: ' . $name);
                }
                foreach (self::statements($sqlFile) as $sql) {
                    self::executeStatement($pdo, $sql, $name);
                }
                $stmt = $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?, UTC_TIMESTAMP())');
                $stmt->execute([$name]);
                $applied[] = $name;
            }
            return $applied;
        }, $pdo);
    }

    /**
     * اجرای امن دستور مهاجرت؛ در نصب نیمه‌تمام، جدول‌های ساخته‌شده توسط مهاجرت اولیه
     * فقط وقتی ستون‌های مورد انتظار را دارند دوباره ساخته نمی‌شوند.
     */
    private static function executeStatement(PDO $pdo, string $sql, string $migration): void
    {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            $errorInfo = $e->errorInfo ?? [];
            $duplicateTable = $e->getCode() === '42S01'
                || ($errorInfo[0] ?? null) === '42S01'
                || (int) ($errorInfo[1] ?? 0) === 1050;
            if ($migration !== '001_initial_schema.sql'
                || !$duplicateTable
                || !self::matchesExistingInitialTable($pdo, $sql)
            ) {
                throw $e;
            }
        }
    }

    private static function matchesExistingInitialTable(PDO $pdo, string $sql): bool
    {
        if (preg_match('/^CREATE\\s+TABLE\\s+`?([A-Za-z0-9_]+)`?\\s*\\(/i', ltrim($sql), $tableMatch) !== 1) {
            return false;
        }
        preg_match_all(
            '/^\\s*([A-Za-z_][A-Za-z0-9_]*)\\s+(?:INT|BIGINT|SMALLINT|TINYINT|VARCHAR|TEXT|ENUM|DATETIME)\\b/im',
            $sql,
            $columnMatches
        );
        $expected = $columnMatches[1] ?? [];
        if ($expected === []) {
            return false;
        }

        $columns = $pdo->prepare(
            'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?'
        );
        $columns->execute([$tableMatch[1]]);
        $actual = $columns->fetchAll(PDO::FETCH_COLUMN);
        if (count($expected) !== count($actual)) {
            return false;
        }
        foreach ($expected as $column) {
            if (!in_array($column, $actual, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * فایل‌های مهاجرتی که هنوز اجرا نشده‌اند، به ترتیب نام. این متد فقط می‌خواند
     * و در صفحه‌های GET نباید هیچ تغییری در پایگاه داده ایجاد کند.
     *
     * @return list<string>
     */
    public static function pending(PDO $pdo, string $dir): array
    {
        $exists = $pdo->prepare(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
        );
        $exists->execute(['schema_migrations']);
        $ledgerExists = $exists->fetchColumn() !== false;
        $done = $ledgerExists
            ? $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN)
            : [];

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
