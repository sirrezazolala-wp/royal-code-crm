<?php

declare(strict_types=1);

namespace RoyalCrm\Support;

/**
 * ابزار اعداد فارسی/انگلیسی، شماره موبایل و مبلغ به تومان.
 */
final class Persian
{
    private const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const AR_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    public static function digits(string $value): string
    {
        return strtr($value, array_combine(range('0', '9'), self::FA_DIGITS));
    }

    public static function toEnglishDigits(string $value): string
    {
        return strtr($value, array_merge(
            array_combine(self::FA_DIGITS, range('0', '9')),
            array_combine(self::AR_DIGITS, range('0', '9'))
        ));
    }

    public static function money(?int $toman): string
    {
        if ($toman === null) {
            return '—';
        }
        return self::digits(number_format($toman, 0, '.', '٬')) . ' تومان';
    }

    /**
     * عدد صحیح از متن با ارقام فارسی یا انگلیسی و جداکننده‌ها. اگر عدد نباشد null.
     */
    public static function parseInt(string $value): ?int
    {
        $clean = str_replace([',', '٬', '،', ' '], '', self::toEnglishDigits(trim($value)));
        if ($clean === '' || !preg_match('/^\d{1,15}$/', $clean)) {
            return null;
        }
        return (int) $clean;
    }

    /**
     * شماره موبایل ایرانی به شکل 09xxxxxxxxx. اگر معتبر نباشد null.
     */
    public static function normalizeMobile(string $value): ?string
    {
        $mobile = preg_replace('/[\s\-()]/', '', self::toEnglishDigits(trim($value))) ?? '';
        if (str_starts_with($mobile, '+98')) {
            $mobile = '0' . substr($mobile, 3);
        } elseif (str_starts_with($mobile, '0098')) {
            $mobile = '0' . substr($mobile, 4);
        }
        return preg_match('/^09\d{9}$/', $mobile) ? $mobile : null;
    }
}
