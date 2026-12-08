<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use PDO;
use RuntimeException;
use Throwable;

/** پشتیبان فشرده و قابل بازگردانی از جداول پایگاه داده CRM. */
final class DatabaseBackup
{
    private const FORMAT = 'royalcrm-database-backup-v1';

    /** @param resource $stream */
    private static function writeRecord($stream, array $record): void
    {
        $line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (gzwrite($stream, $line) !== strlen($line)) {
            throw new RuntimeException('نوشتن پشتیبان پایگاه داده کامل نشد.');
        }
    }

    /**
     * از یک snapshot سازگار همه جدول‌های پایگاه داده پشتیبان می‌گیرد.
     * نام فایل نسبت به ریشه پروژه برگردانده می‌شود.
     */
    public static function create(PDO $pdo, string $root): string
    {
        $directory = rtrim($root, '/') . '/storage/backups';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('ساخت پوشه پشتیبان پایگاه داده ممکن نشد.');
        }
        @chmod($directory, 0700);

        $name = 'database-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(8)) . '.jsonl.gz';
        $temporary = $directory . '/' . $name . '.partial';
        $target = $directory . '/' . $name;
        $stream = false;
        $transactionStarted = false;

        try {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            $transactionStarted = true;

            $stream = @gzopen($temporary, 'wb6');
            if ($stream === false) {
                throw new RuntimeException('ساخت فایل فشرده پشتیبان ممکن نشد.');
            }
            @chmod($temporary, 0600);
            self::writeRecord($stream, ['format' => self::FORMAT]);

            $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
            foreach ($tables as $tableRow) {
                $table = (string) ($tableRow[0] ?? '');
                if (strtoupper((string) ($tableRow[1] ?? '')) !== 'BASE TABLE') {
                    continue;
                }
                self::assertIdentifier($table);
                $quoted = self::quoteIdentifier($table);
                $definition = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_NUM);
                $createSql = is_array($definition) ? (string) ($definition[1] ?? '') : '';
                if ($createSql === '') {
                    throw new RuntimeException('ساختار جدول در پشتیبان ثبت نشد: ' . $table);
                }
                self::writeRecord($stream, [
                    'type' => 'table',
                    'name' => $table,
                    'create' => base64_encode($createSql),
                ]);

                $rows = $pdo->query('SELECT * FROM ' . $quoted);
                while (($values = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                    $encoded = array_map(
                        static fn (mixed $value): ?string => $value === null ? null : base64_encode((string) $value),
                        $values
                    );
                    self::writeRecord($stream, ['type' => 'row', 'table' => $table, 'values' => $encoded]);
                }
            }

            if (!gzclose($stream)) {
                $stream = false;
                throw new RuntimeException('بستن فایل پشتیبان پایگاه داده ممکن نشد.');
            }
            $stream = false;
            if (!@rename($temporary, $target)) {
                throw new RuntimeException('ثبت نهایی فایل پشتیبان پایگاه داده ممکن نشد.');
            }
            $pdo->commit();
            $transactionStarted = false;
            return 'storage/backups/' . $name;
        } catch (Throwable $e) {
            if ($stream !== false) {
                @gzclose($stream);
            }
            if ($transactionStarted) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (Throwable) {
                }
            }
            @unlink($temporary);
            @unlink($target);
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('پشتیبان پایگاه داده ساخته نشد.', 0, $e);
        }
    }

    /** @return list<string> پشتیبان‌های پایگاه داده، تازه‌ترین اول */
    public static function backups(string $root): array
    {
        $files = glob(rtrim($root, '/') . '/storage/backups/database-*.jsonl.gz') ?: [];
        rsort($files, SORT_STRING);
        return array_map(
            static fn (string $file): string => 'storage/backups/' . basename($file),
            array_filter($files, static fn (string $file): bool => is_file($file) && !is_link($file))
        );
    }

    /** بازگردانی کامل پایگاه داده از پشتیبان ساخته‌شده در storage/backups. */
    public static function restore(PDO $pdo, string $root, string $relativePath): void
    {
        $backupPath = self::resolveBackupPath($root, $relativePath);
        $tables = [];
        $headerSeen = false;
        foreach (self::records($backupPath) as $record) {
            if (!$headerSeen) {
                if (($record['format'] ?? null) !== self::FORMAT) {
                    throw new RuntimeException('قالب فایل پشتیبان پایگاه داده معتبر نیست.');
                }
                $headerSeen = true;
                continue;
            }
            if (($record['type'] ?? null) !== 'table') {
                continue;
            }
            $name = isset($record['name']) && is_string($record['name']) ? $record['name'] : '';
            $encoded = isset($record['create']) && is_string($record['create']) ? $record['create'] : '';
            self::assertIdentifier($name);
            $createSql = base64_decode($encoded, true);
            if (!is_string($createSql)
                || str_contains($createSql, ';')
                || preg_match('/^CREATE\\s+TABLE\\s+`' . preg_quote($name, '/') . '`\\s*\\(/i', trim($createSql)) !== 1
            ) {
                throw new RuntimeException('ساختار یکی از جدول‌های پشتیبان معتبر نیست.');
            }
            $tables[$name] = $createSql;
        }
        if (!$headerSeen) {
            throw new RuntimeException('فایل پشتیبان خالی یا ناقص است.');
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $tableRow) {
                if (strtoupper((string) ($tableRow[1] ?? '')) !== 'BASE TABLE') {
                    continue;
                }
                $name = (string) ($tableRow[0] ?? '');
                self::assertIdentifier($name);
                $pdo->exec('DROP TABLE IF EXISTS ' . self::quoteIdentifier($name));
            }

            $foreignKeys = [];
            foreach ($tables as $name => $createSql) {
                [$tableSql, $constraints] = self::withoutForeignKeys($createSql);
                $pdo->exec($tableSql);
                foreach ($constraints as $constraint) {
                    $foreignKeys[] = [$name, $constraint];
                }
            }

            $insertStatements = [];
            foreach (self::records($backupPath) as $record) {
                if (($record['type'] ?? null) !== 'row') {
                    continue;
                }
                $table = isset($record['table']) && is_string($record['table']) ? $record['table'] : '';
                self::assertIdentifier($table);
                if (!isset($tables[$table]) || !isset($record['values']) || !is_array($record['values'])) {
                    throw new RuntimeException('ردیف نامعتبر در فایل پشتیبان پایگاه داده.');
                }
                if (!isset($insertStatements[$table])) {
                    $count = count($record['values']);
                    if ($count === 0) {
                        throw new RuntimeException('ردیف بدون ستون در فایل پشتیبان پیدا شد.');
                    }
                    $insertStatements[$table] = $pdo->prepare(
                        'INSERT INTO ' . self::quoteIdentifier($table)
                        . ' VALUES (' . implode(', ', array_fill(0, $count, '?')) . ')'
                    );
                }
                $values = [];
                foreach ($record['values'] as $value) {
                    if ($value === null) {
                        $values[] = null;
                        continue;
                    }
                    if (!is_string($value) || ($decoded = base64_decode($value, true)) === false) {
                        throw new RuntimeException('مقدار نامعتبر در فایل پشتیبان پایگاه داده.');
                    }
                    $values[] = $decoded;
                }
                $insertStatements[$table]->execute($values);
            }

            foreach ($foreignKeys as [$table, $constraint]) {
                $pdo->exec('ALTER TABLE ' . self::quoteIdentifier($table) . ' ADD ' . $constraint);
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    private static function resolveBackupPath(string $root, string $relativePath): string
    {
        if (preg_match('#^storage/backups/database-\\d{8}-\\d{6}-[a-f0-9]{16}\\.jsonl\\.gz$#', $relativePath) !== 1) {
            throw new RuntimeException('مسیر پشتیبان پایگاه داده معتبر نیست.');
        }
        $directory = realpath(rtrim($root, '/') . '/storage/backups');
        $path = realpath(rtrim($root, '/') . '/' . $relativePath);
        if ($directory === false || $path === false || !is_file($path) || is_link(rtrim($root, '/') . '/' . $relativePath)
            || !str_starts_with($path, rtrim($directory, '/') . DIRECTORY_SEPARATOR)
        ) {
            throw new RuntimeException('فایل پشتیبان پایگاه داده پیدا نشد.');
        }
        return $path;
    }

    /** @return \Generator<int, array<string, mixed>> */
    private static function records(string $path): \Generator
    {
        if (!is_file($path) || is_link($path)) {
            throw new RuntimeException('فایل پشتیبان پایگاه داده پیدا نشد.');
        }
        $stream = @gzopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('فایل فشرده پشتیبان خوانده نشد.');
        }
        try {
            while (($line = gzgets($stream)) !== false) {
                try {
                    $record = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                } catch (Throwable $e) {
                    throw new RuntimeException('ساختار فایل پشتیبان پایگاه داده ناقص است.', 0, $e);
                }
                if (!is_array($record)) {
                    throw new RuntimeException('ساختار فایل پشتیبان پایگاه داده معتبر نیست.');
                }
                yield $record;
            }
        } finally {
            gzclose($stream);
        }
    }

    /** @return array{0: string, 1: list<string>} */
    private static function withoutForeignKeys(string $createSql): array
    {
        $constraints = [];
        $lines = [];
        foreach (explode("\n", $createSql) as $line) {
            if (preg_match('/^\s*CONSTRAINT\s+.*\bFOREIGN\s+KEY\b/i', $line) === 1) {
                $constraints[] = rtrim(trim($line), ',');
                continue;
            }
            $lines[] = $line;
        }
        $sql = implode("\n", $lines);
        $sql = preg_replace('/,\s*\n\s*\)/', "\n)", $sql) ?? $sql;
        return [$sql, $constraints];
    }

    private static function assertIdentifier(string $identifier): void
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $identifier) !== 1) {
            throw new RuntimeException('نام جدول در فایل پشتیبان معتبر نیست.');
        }
    }

    private static function quoteIdentifier(string $identifier): string
    {
        self::assertIdentifier($identifier);
        return '`' . $identifier . '`';
    }
}
