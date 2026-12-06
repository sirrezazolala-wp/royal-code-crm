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

    /** @param array<string, mixed> $package */
    public static function paymentText(array $package): string
    {
        $parts = array_map(
            static fn (int $percent): string => Persian::digits((string) $percent) . '٪',
            $package['payment']
        );
        return implode(' / ', $parts);
    }
}
