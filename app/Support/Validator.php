<?php

declare(strict_types=1);

namespace RoyalCrm\Support;

/**
 * اعتبارسنجی سمت سرور. خطاها جمع می‌شوند و با check() به صورت یک استثنا پرتاب می‌شوند.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    public function fail(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    public function line(string $field, mixed $raw, int $max = 255, bool $required = false): ?string
    {
        $value = is_string($raw) ? trim((string) preg_replace('/\p{Cc}+/u', ' ', $raw)) : '';
        if ($value === '') {
            if ($required) {
                $this->fail($field, 'این فیلد الزامی است.');
            }
            return null;
        }
        if (mb_strlen($value) > $max) {
            $this->fail($field, 'حداکثر طول این فیلد ' . Persian::digits((string) $max) . ' نویسه است.');
        }
        return $value;
    }

    public function multiline(string $field, mixed $raw, int $max = 4000): ?string
    {
        $value = is_string($raw) ? trim(str_replace("\0", '', $raw)) : '';
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            $this->fail($field, 'متن این فیلد بیش از حد طولانی است.');
        }
        return $value;
    }

    public function mobile(string $field, mixed $raw, bool $required = true): ?string
    {
        $value = is_string($raw) ? trim($raw) : '';
        if ($value === '') {
            if ($required) {
                $this->fail($field, 'شماره موبایل الزامی است.');
            }
            return null;
        }
        $mobile = Persian::normalizeMobile($value);
        if ($mobile === null) {
            $this->fail($field, 'شماره موبایل معتبر نیست. مثال: ۰۹۱۲۱۲۳۴۵۶۷');
        }
        return $mobile;
    }

    public function int(string $field, mixed $raw, int $min = 0, int $max = 999999999999): ?int
    {
        $value = is_string($raw) ? trim($raw) : '';
        if ($value === '') {
            return null;
        }
        $number = Persian::parseInt($value);
        if ($number === null || $number < $min || $number > $max) {
            $this->fail($field, 'عدد معتبر وارد کنید.');
            return null;
        }
        return $number;
    }

    /**
     * @param array<int|string, mixed> $allowed مقادیر مجاز (کلید آرایه)
     */
    public function enum(string $field, mixed $raw, array $allowed, bool $required = false): ?string
    {
        $value = is_string($raw) ? $raw : '';
        if ($value === '') {
            if ($required) {
                $this->fail($field, 'انتخاب این فیلد الزامی است.');
            }
            return null;
        }
        if (!in_array($value, array_map('strval', $allowed), true)) {
            $this->fail($field, 'مقدار انتخاب‌شده معتبر نیست.');
            return null;
        }
        return $value;
    }

    public function consent(mixed $raw): ?int
    {
        return match (is_string($raw) ? $raw : '') {
            '1' => 1,
            '0' => 0,
            default => null,
        };
    }

    /**
     * ورودی datetime-local ساعت ایران؛ خروجی UTC برای ذخیره.
     */
    public function datetime(string $field, mixed $raw): ?string
    {
        $value = is_string($raw) ? trim(Persian::toEnglishDigits($raw)) : '';
        if ($value === '') {
            return null;
        }
        $local = Clock::parseTehranLocal($value);
        if ($local === null) {
            $this->fail($field, 'تاریخ و ساعت معتبر نیست.');
            return null;
        }
        return Clock::toUtc($local);
    }

    /**
     * نام کاربری یا نشانی اینستاگرام را به [نام کاربری، نشانی کامل] تبدیل می‌کند.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function instagram(string $field, mixed $raw): array
    {
        $value = is_string($raw) ? trim($raw) : '';
        if ($value === '') {
            return [null, null];
        }
        $handle = $value;
        if (preg_match('#instagram\.com/([^/?\#\s]+)#i', $value, $matches)) {
            $handle = $matches[1];
        }
        $handle = mb_strtolower(trim($handle, " @/\t"));
        if (!preg_match('/^[a-z0-9._]{1,30}$/', $handle)) {
            $this->fail($field, 'نام کاربری اینستاگرام معتبر نیست.');
            return [null, null];
        }
        return [$handle, 'https://www.instagram.com/' . $handle . '/'];
    }

    public function url(string $field, mixed $raw, int $max = 255): ?string
    {
        $value = $this->line($field, $raw, $max);
        if ($value === null) {
            return null;
        }
        if (!preg_match('#^https?://#i', $value)) {
            $value = 'https://' . $value;
        }
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            $this->fail($field, 'نشانی سایت معتبر نیست.');
            return null;
        }
        return $value;
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function check(): void
    {
        if ($this->errors !== []) {
            throw new ValidationException($this->errors);
        }
    }
}
