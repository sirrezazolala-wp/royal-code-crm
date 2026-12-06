<?php

declare(strict_types=1);

namespace RoyalCrm\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * همه زمان‌ها در پایگاه داده به UTC ذخیره می‌شوند و نمایش براساس ساعت ایران است.
 */
final class Clock
{
    public const TEHRAN = 'Asia/Tehran';

    public static function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public static function fromUtc(string $utc): DateTimeImmutable
    {
        return new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    }

    public static function toUtc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function tehran(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimezone(new DateTimeZone(self::TEHRAN));
    }

    /**
     * مقدار فرم (ساعت ایران) را به زمان تبدیل می‌کند. اگر معتبر نباشد null.
     */
    public static function parseTehranLocal(string $value): ?DateTimeImmutable
    {
        $zone = new DateTimeZone(self::TEHRAN);
        foreach (['Y-m-d\TH:i', 'Y-m-d H:i'] as $format) {
            $time = DateTimeImmutable::createFromFormat('!' . $format, $value, $zone);
            if ($time === false) {
                continue;
            }
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                return $time;
            }
        }
        return null;
    }

    /**
     * بازه روز جاری ایران به صورت UTC به شکل [شروع، پایان).
     *
     * @return array{0: string, 1: string}
     */
    public static function tehranDayBounds(DateTimeImmutable $now): array
    {
        $start = self::tehran($now)->setTime(0, 0);
        return [self::toUtc($start), self::toUtc($start->modify('+1 day'))];
    }

    /** زمان UTC را به مقدار ورودی datetime-local بر حسب ساعت ایران تبدیل می‌کند. */
    public static function toTehranInput(?string $utc): string
    {
        return $utc === null ? '' : self::tehran(self::fromUtc($utc))->format('Y-m-d\TH:i');
    }
}
