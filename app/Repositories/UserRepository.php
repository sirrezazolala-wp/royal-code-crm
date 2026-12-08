<?php

declare(strict_types=1);

namespace RoyalCrm\Repositories;

use RoyalCrm\Core\Database;
use RoyalCrm\Support\Clock;

final class UserRepository
{
    /** @return array<string, mixed>|null */
    public static function findById(int $id): ?array
    {
        return Database::one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public static function findByUsername(string $username): ?array
    {
        return Database::one('SELECT * FROM users WHERE username = ?', [$username]);
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return Database::select(
            'SELECT id, username, display_name, role, is_active, last_login_at, created_at FROM users ORDER BY id'
        );
    }

    /** @return list<array<string, mixed>> */
    public static function activeUsers(): array
    {
        return Database::select('SELECT id, display_name FROM users WHERE is_active = 1 ORDER BY display_name');
    }

    public static function create(string $username, string $displayName, string $passwordHash, string $role): int
    {
        $now = Clock::nowUtc();
        return Database::insertRow('users', [
            'username' => $username,
            'display_name' => $displayName,
            'password_hash' => $passwordHash,
            'role' => $role,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::execute(
            'UPDATE users SET is_active = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?',
            [$active ? 1 : 0, Clock::nowUtc(), $id]
        );
    }

    public static function recordFailure(int $id): void
    {
        Database::execute(
            'UPDATE users SET'
            . ' locked_until = IF(failed_login_count + 1 >= 5, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), locked_until),'
            . ' failed_login_count = IF(failed_login_count + 1 >= 5, 0, failed_login_count + 1)'
            . ' WHERE id = ?',
            [$id]
        );
    }

    public static function recordSuccess(int $id): void
    {
        Database::execute(
            'UPDATE users SET failed_login_count = 0, locked_until = NULL, last_login_at = ? WHERE id = ?',
            [Clock::nowUtc(), $id]
        );
    }

    public static function updatePasswordHash(int $id, string $hash, bool $revokeSessions = true): void
    {
        Database::execute(
            'UPDATE users SET password_hash = ?, session_version = session_version + ?, updated_at = ? WHERE id = ?',
            [$hash, $revokeSessions ? 1 : 0, Clock::nowUtc(), $id]
        );
    }

    public static function countActiveAdmins(): int
    {
        $row = Database::one("SELECT COUNT(*) AS c FROM users WHERE role = 'admin' AND is_active = 1");
        return (int) ($row['c'] ?? 0);
    }

    public static function countAll(): int
    {
        $row = Database::one('SELECT COUNT(*) AS c FROM users');
        return (int) ($row['c'] ?? 0);
    }
}
