<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * اتصال PDO یکتا. همه پرس‌وجوها با پارامتر اجرا می‌شوند.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        self::$pdo ??= self::connect((array) config('db', []));
        return self::$pdo;
    }

    /**
     * اتصال جدید با تنظیمات داده‌شده (برای مهاجرت، نصب و تست).
     *
     * @param array<string, mixed> $db
     */
    public static function connect(array $db): PDO
    {
        return self::open($db, true);
    }

    /**
     * اتصال بدون انتخاب پایگاه داده. نصب‌کننده با آن پایگاه داده را می‌سازد.
     *
     * @param array<string, mixed> $db
     */
    public static function connectServer(array $db): PDO
    {
        return self::open($db, false);
    }

    /** @param array<string, mixed> $db */
    private static function open(array $db, bool $withDatabase): PDO
    {
        $dsn = $withDatabase
            ? sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                (string) $db['host'],
                (int) $db['port'],
                (string) $db['name']
            )
            : sprintf('mysql:host=%s;port=%d;charset=utf8mb4', (string) $db['host'], (int) $db['port']);

        return new PDO($dsn, (string) $db['user'], (string) $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
        ]);
    }

    /** جایگزینی اتصال فعلی؛ فقط برای تست‌ها. */
    public static function setConnection(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function hasConnection(): bool
    {
        return self::$pdo !== null;
    }

    /** @param array<int|string, mixed> $params */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public static function select(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string, mixed> $params */
    public static function execute(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    /** @param array<int|string, mixed> $params */
    public static function insert(string $sql, array $params = []): int
    {
        self::run($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    /**
     * درج یک ردیف. نام جدول و ستون‌ها فقط از کد می‌آیند، هرگز از ورودی کاربر.
     *
     * @param array<string, mixed> $row
     */
    public static function insertRow(string $table, array $row): int
    {
        $columns = array_keys($row);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        return self::insert($sql, array_values($row));
    }

    /**
     * قفل نام‌دار MySQL برای سریال‌سازی عملیات حساس بین درخواست‌های هم‌زمان.
     *
     * @param callable(): mixed $work
     */
    public static function withAdvisoryLock(
        string $name,
        int $timeoutSeconds,
        callable $work,
        ?PDO $connection = null
    ): mixed
    {
        if ($name === '' || strlen($name) > 64) {
            throw new RuntimeException('نام قفل پایگاه داده معتبر نیست.');
        }

        $pdo = $connection ?? self::pdo();
        $lock = $pdo->prepare('SELECT GET_LOCK(?, ?)');
        $lock->execute([$name, max(0, $timeoutSeconds)]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('قفل عملیات پایگاه داده در زمان مجاز دریافت نشد.');
        }

        try {
            return $work();
        } finally {
            try {
                $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                $release->execute([$name]);
            } catch (Throwable $e) {
                error_log('Royal CRM could not release database advisory lock: ' . $e->getMessage());
            }
        }
    }

    /**
     * اجرای کار در یک تراکنش. تراکنش‌ها تودرتو نیستند.
     *
     * @param callable(): mixed $work
     */
    public static function transaction(callable $work): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
