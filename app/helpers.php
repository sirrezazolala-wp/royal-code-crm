<?php

declare(strict_types=1);

use RoyalCrm\Core\Csrf;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\Jalali;
use RoyalCrm\Support\Persian;

/**
 * مقدار تنظیمات را با کلید نقطه‌ای می‌خواند، مثلاً config('db.name').
 */
function config(string $key, mixed $default = null): mixed
{
    static $config = null;
    $config ??= require ROOT_PATH . '/config/config.php';

    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    $base = defined('APP_BASE_PATH')
        ? (string) APP_BASE_PATH
        : (string) config('app.base_path', '');
    return rtrim($base, '/') . '/' . ltrim($path, '/');
}

/**
 * نشانی یک فایل عمومی (CSS، JS، فونت) با نسخه، تا پس از به‌روزرسانی
 * مرورگر فایل تازه را بگیرد و از کش قدیمی استفاده نکند.
 *
 * اگر برنامه از فایل ریشه پروژه اجرا شده باشد (Document Root روی public نیست)،
 * فایل‌ها زیر پوشه public هستند و همان مسیر برگردانده می‌شود.
 */
function asset(string $path): string
{
    $path = '/' . ltrim($path, '/');
    $prefix = defined('ROOT_PUBLIC_SHIM') ? '/public' : '';
    $file = ROOT_PATH . '/public' . $path;
    $version = is_file($file) ? (int) filemtime($file) : 0;
    return url($prefix . $path) . ($version > 0 ? '?v=' . $version : '');
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

/** عدد یا متن را با ارقام فارسی نمایش می‌دهد. */
function fa(mixed $value): string
{
    return Persian::digits((string) $value);
}

/** زمان ذخیره‌شده به UTC را به تاریخ و ساعت شمسی ایران تبدیل می‌کند. */
function fmt_datetime(?string $utc): string
{
    return $utc === null ? '—' : Persian::digits(Jalali::formatTehran(Clock::fromUtc($utc)));
}

function fmt_date(?string $utc): string
{
    return $utc === null ? '—' : Persian::digits(Jalali::formatTehran(Clock::fromUtc($utc), false));
}

function fmt_money(?int $toman): string
{
    return Persian::money($toman);
}

/** مقدار رشته‌ای فرم POST؛ اگر نباشد رشته خالی. */
function post(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

/** مقدار رشته‌ای query string؛ اگر نباشد رشته خالی. */
function query(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? $value : '';
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}



/** @param array<string, string> $errors */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<span class="error">' . e($errors[$field]) . '</span>' : '';
}

/** @param array<string, mixed> $form */
function old(array $form, string $key): string
{
    $value = $form[$key] ?? '';
    return e(is_scalar($value) ? (string) $value : '');
}

/** @param array<string, mixed> $form */
function sel(array $form, string $key, string $value): string
{
    return (string) ($form[$key] ?? '') === $value ? 'selected' : '';
}

function interaction_type_label(string $type): string
{
    if ($type === 'status_change') {
        return 'تغییر وضعیت';
    }
    return \RoyalCrm\Services\LeadService::INTERACTION_TYPES[$type] ?? $type;
}

function proposal_status_label(string $status): string
{
    return match ($status) {
        'draft' => 'پیش‌نویس',
        'sent' => 'ارسال‌شده',
        'accepted' => 'پذیرفته‌شده',
        'rejected' => 'ردشده',
        default => $status,
    };
}



/** @return list<string> سطرهای غیرخالی یک متن چندخطی */
function text_lines(?string $text): array
{
    $lines = array_map('trim', explode("\n", (string) $text));
    return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
}

function interaction_outcome_label(?string $outcome): string
{
    if ($outcome === null) {
        return '';
    }
    foreach (\RoyalCrm\Services\LeadService::OUTCOMES as $labels) {
        if (isset($labels[$outcome])) {
            return $labels[$outcome];
        }
    }
    return $outcome;
}
