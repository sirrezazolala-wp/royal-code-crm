<?php

declare(strict_types=1);

namespace RoyalCrm\Repositories;

use RoyalCrm\Core\Database;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\WorkCalendar;

final class CalendarRepository
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return Database::select('SELECT holiday_date, title, source, created_at FROM company_holidays ORDER BY holiday_date');
    }

    public static function add(string $date, string $title, ?string $source, int $userId): void
    {
        Database::execute(
            'INSERT INTO company_holidays (holiday_date, title, kind, source, created_by, created_at)'
            . " VALUES (?, ?, 'company', ?, ?, ?)",
            [$date, $title, $source, $userId, Clock::nowUtc()]
        );
        WorkCalendar::clearCache();
    }

    public static function remove(string $date): void
    {
        Database::execute('DELETE FROM company_holidays WHERE holiday_date = ?', [$date]);
        WorkCalendar::clearCache();
    }
}
