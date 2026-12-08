<?php

declare(strict_types=1);

namespace RoyalCrm\Domain;

use RoyalCrm\Support\Persian;

/**
 * دسترسی به منبع مرکزی پکیج‌ها (config/packages.php). انتخاب پکیج با کارشناس است.
 */
final class PackageCatalog
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        static $packages = null;
        $packages ??= require ROOT_PATH . '/config/packages.php';
        return $packages;
    }

    /** @return array<string, mixed>|null */
    public static function find(string $code): ?array
    {
        foreach (self::all() as $package) {
            if ($package['code'] === $code) {
                return $package;
            }
        }
        return null;
    }

    /** @param array<string, mixed> $package
     *  @return list<int> مبالغ اقساط؛ قسط پایانی باقیمانده را می‌گیرد تا جمع دقیق باشد.
     */
    public static function paymentAmounts(array $package): array
    {
        $price = (int) ($package['price_toman'] ?? 0);
        $percentages = array_values(array_map('intval', (array) ($package['payment'] ?? [])));
        if ($price < 0 || $percentages === [] || array_sum($percentages) !== 100) {
            throw new \InvalidArgumentException('قیمت یا درصدهای پرداخت پکیج معتبر نیست.');
        }

        $amounts = [];
        $remaining = $price;
        foreach ($percentages as $index => $percent) {
            if ($percent < 0 || $percent > 100) {
                throw new \InvalidArgumentException('درصد قسط باید بین صفر و صد باشد.');
            }
            $amount = $index === array_key_last($percentages)
                ? $remaining
                : intdiv($price, 100) * $percent + intdiv(($price % 100) * $percent, 100);
            $amounts[] = $amount;
            $remaining -= $amount;
        }
        return $amounts;
    }

    /** @param array<string, mixed> $package */
    public static function paymentText(array $package): string
    {
        $percentages = array_values(array_map('intval', (array) ($package['payment'] ?? [])));
        $amounts = self::paymentAmounts($package);
        $parts = [];
        foreach ($percentages as $index => $percent) {
            $parts[] = Persian::digits((string) $percent) . '٪: ' . Persian::money($amounts[$index]);
        }
        return implode(' / ', $parts);
    }
}
