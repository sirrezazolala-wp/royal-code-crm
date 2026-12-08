<?php

declare(strict_types=1);

namespace RoyalCrm\Repositories;

use RoyalCrm\Core\Database;

final class LoginRateLimitRepository
{
    public static function isBlocked(string $keyHash): bool
    {
        $row = Database::one(
            'SELECT blocked_until FROM login_rate_limits WHERE key_hash = ? AND blocked_until > UTC_TIMESTAMP()',
            [$keyHash]
        );
        return $row !== null;
    }

    public static function recordFailure(string $keyHash, int $limit): void
    {
        Database::execute(
            'INSERT INTO login_rate_limits (key_hash, window_started_at, attempt_count, blocked_until, updated_at)'
            . ' VALUES (?, UTC_TIMESTAMP(), 1, NULL, UTC_TIMESTAMP())'
            . ' ON DUPLICATE KEY UPDATE'
            . ' blocked_until = CASE'
            . ' WHEN blocked_until > UTC_TIMESTAMP() THEN blocked_until'
            . ' WHEN window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) THEN NULL'
            . ' WHEN attempt_count + 1 >= ? THEN DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)'
            . ' ELSE NULL END,'
            . ' attempt_count = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), 1, attempt_count + 1),'
            . ' window_started_at = IF(window_started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), UTC_TIMESTAMP(), window_started_at),'
            . ' updated_at = UTC_TIMESTAMP()',
            [$keyHash, $limit]
        );

        if (random_int(1, 100) === 1) {
            Database::execute('DELETE FROM login_rate_limits WHERE updated_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)');
        }
    }

    public static function clear(string $keyHash): void
    {
        Database::execute('DELETE FROM login_rate_limits WHERE key_hash = ?', [$keyHash]);
    }
}
