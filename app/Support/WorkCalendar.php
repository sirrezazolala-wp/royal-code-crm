<?php

declare(strict_types=1);

namespace RoyalCrm\Support;

use DateTimeImmutable;
use DateTimeZone;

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

    public static function isWorkingDay(DateTimeImmutable $time): bool
    {
        return in_array((int) Clock::tehran($time)->format('w'), self::WORKING_WEEKDAYS, true);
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

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(Clock::TEHRAN);
    }
}
