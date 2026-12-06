<?php

declare(strict_types=1);

namespace RoyalCrm\Domain;

/**
 * مراحل قیف فروش. در پایگاه داده عدد ذخیره می‌شود؛ برچسب فقط برای نمایش است.
 */
final class Stages
{
    public const NEW_REQUEST = 1;
    public const FIRST_CONTACT = 2;
    public const CONSULTATION = 3;
    public const NEEDS_INFO = 4;
    public const READY_FOR_PROPOSAL = 5;
    public const PROPOSAL_SENT = 6;
    public const READY_FOR_CONTRACT = 7;
    public const AWAITING_PREPAYMENT = 8;
    public const AWAITING_PROJECT_INFO = 9;
    public const CONVERTED = 10;
    public const NOT_SUITABLE = 11;
    public const CANCELLED = 12;
    public const INACTIVE = 13;

    public const LABELS = [
        1 => 'درخواست جدید',
        2 => 'ارتباط اولیه',
        3 => 'مشاوره',
        4 => 'نیازمند اطلاعات یا بررسی بیشتر',
        5 => 'آماده ارسال پیشنهاد',
        6 => 'پیشنهاد ارسال‌شده / در انتظار تصمیم',
        7 => 'آماده عقد قرارداد',
        8 => 'در انتظار پیش‌پرداخت',
        9 => 'در انتظار اطلاعات شروع پروژه',
        10 => 'تبدیل‌شده به مشتری و شروع پروژه',
        11 => 'نامتناسب',
        12 => 'منصرف‌شده',
        13 => 'غیرفعال',
    ];

    /** پرونده‌های فعال باید مسئول، اقدام بعدی و موعد داشته باشند و پیگیری می‌شوند. */
    private const ACTIVE = [1, 2, 3, 4, 5, 6, 7];

    /** مراحل پایانی؛ تغییر وضعیت عادی ممنوع است و فقط با بازگشایی پرونده برمی‌گردد. */
    private const CLOSED = [10, 11, 12, 13];

    public static function label(int $stage): string
    {
        return self::LABELS[$stage] ?? 'نامشخص';
    }

    public static function isActive(int $stage): bool
    {
        return in_array($stage, self::ACTIVE, true);
    }

    public static function isClosed(int $stage): bool
    {
        return in_array($stage, self::CLOSED, true);
    }

    /** @return list<int> */
    public static function activeIds(): array
    {
        return self::ACTIVE;
    }

    /** @return list<int> */
    public static function closedIds(): array
    {
        return self::CLOSED;
    }

    /** @return list<int> */
    public static function ids(): array
    {
        return array_keys(self::LABELS);
    }
}
