<?php

declare(strict_types=1);

namespace RoyalCrm\Support;

use DateTimeImmutable;
use DateTimeZone;
use RoyalCrm\Core\Database;

/**
 * تقویم کاری رویال‌کد: شنبه تا چهارشنبه، ساعت ۸ تا ۱۶ به وقت ایران.
 * پنجشنبه و جمعه تعطیل هستند. تعطیلات رسمی در نسخه اول لحاظ نمی‌شود.
 */
final class WorkCalendar
{
    private const OPEN_HOUR = 8;
    private const CLOSE_HOUR = 16;
    /** روزهای کاری براساس date('w'): ۰ یکشنبه تا ۶ شنبه */
    private const WORKING_WEEKDAYS = [6, 0, 1, 2, 3];

    /** @var array<int, list<string>> */
    private static array $companyHolidays = [];
    /** @var array<int, bool> */
    private static array $completeYears = [];

    public static function isWorkingDay(DateTimeImmutable $time): bool
    {
        $tehran = Clock::tehran($time);
        if (!in_array((int) $tehran->format('w'), self::WORKING_WEEKDAYS, true)) {
            return false;
        }
        return !in_array($tehran->format('Y-m-d'), self::companyHolidays((int) $tehran->format('Y')), true);
    }

    public static function officialHolidaysComplete(int $year): bool
    {
        if (!Database::hasConnection()) {
            return false;
        }
        if (!array_key_exists($year, self::$completeYears)) {
            $row = Database::one('SELECT official_holidays_complete FROM calendar_years WHERE year = ?', [$year]);
            self::$completeYears[$year] = (int) ($row['official_holidays_complete'] ?? 0) === 1;
        }
        return self::$completeYears[$year];
    }

    /** @return list<string> */
    private static function companyHolidays(int $year): array
    {
        if (!array_key_exists($year, self::$companyHolidays)) {
            if (!Database::hasConnection()) {
                return [];
            }
            $start = sprintf('%04d-01-01', $year);
            $end = sprintf('%04d-01-01', $year + 1);
            self::$companyHolidays[$year] = array_map(
                static fn (array $row): string => (string) $row['holiday_date'],
                Database::select('SELECT holiday_date FROM company_holidays WHERE holiday_date >= ? AND holiday_date < ?', [$start, $end])
            );
        }
        return self::$companyHolidays[$year];
    }

    /**
     * نزدیک‌ترین لحظه کاری از زمان داده‌شده (همان یا بعد از آن)، به وقت ایران.
     */
    public static function nextOpening(DateTimeImmutable $time): DateTimeImmutable
    {
        $t = Clock::tehran($time);
        for ($i = 0; $i < 14; $i++) {
            if (!self::isWorkingDay($t)) {
                $t = $t->setTime(self::OPEN_HOUR, 0)->modify('+1 day');
                continue;
            }
            $open = $t->setTime(self::OPEN_HOUR, 0);
            if ($t < $open) {
                return $open;
            }
            if ($t >= $t->setTime(self::CLOSE_HOUR, 0)) {
                $t = $t->setTime(self::OPEN_HOUR, 0)->modify('+1 day');
                continue;
            }
            return $t;
        }
        return $t;
    }

    /**
     * یک زمان پس از n دقیقه ساعت کاری (زمان‌های خارج از ساعت کاری نادیده گرفته می‌شوند).
     */
    public static function addWorkingMinutes(DateTimeImmutable $from, int $minutes): DateTimeImmutable
    {
        $t = self::nextOpening($from);
        $remaining = $minutes;
        for ($i = 0; $i < 400 && $remaining > 0; $i++) {
            $close = $t->setTime(self::CLOSE_HOUR, 0);
            $available = intdiv($close->getTimestamp() - $t->getTimestamp(), 60);
            if ($remaining <= $available) {
                return $t->modify('+' . $remaining . ' minutes');
            }
            $remaining -= $available;
            $t = self::nextOpening($close);
        }
        return $t;
    }

    /**
     * n روز کاری بعد از زمان داده‌شده، با همان ساعت (در صورت لزوم به ساعت کاری منتقل می‌شود).
     */
    public static function addWorkingDays(DateTimeImmutable $from, int $days): DateTimeImmutable
    {
        $day = Clock::tehran($from);
        for ($n = 0; $n < $days; $n++) {
            do {
                $day = $day->modify('+1 day');
            } while (!self::isWorkingDay($day));
        }
        return self::nextOpening($day);
    }

    public static function clearCache(): void
    {
        self::$companyHolidays = [];
        self::$completeYears = [];
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(Clock::TEHRAN);
    }
}
