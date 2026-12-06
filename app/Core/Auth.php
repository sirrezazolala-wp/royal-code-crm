<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use RoyalCrm\Repositories\UserRepository;
use RoyalCrm\Support\Clock;

/**
 * ورود، خروج و کاربر جاری. قفل موقت پس از چند تلاش ناموفق، روی همان حساب کاربری اعمال می‌شود.
 */
final class Auth
{
    public const OK = 'ok';
    public const INVALID = 'invalid';
    public const LOCKED = 'locked';

    private const MAX_FAILURES = 5;
    private const LOCK_MINUTES = 15;

    /** @var array<string, mixed>|null */
    private static ?array $current = null;
    private static bool $loaded = false;

    /**
     * @return array{0: string, 1: ?array<string, mixed>} وضعیت و کاربر (فقط در حالت OK)
     */
    public static function attempt(string $username, string $password): array
    {
        $user = UserRepository::findByUsername($username);
        if ($user === null || (int) $user['is_active'] !== 1) {
            // زمان پاسخ برای کاربر ناموجود و رمز اشتباه تقریباً یکسان می‌ماند.
            password_verify($password, self::dummyHash());
            return [self::INVALID, null];
        }

        if ($user['locked_until'] !== null && Clock::fromUtc((string) $user['locked_until']) > Clock::now()) {
            return [self::LOCKED, null];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $failures = (int) $user['failed_login_count'] + 1;
            $lockedUntil = null;
            if ($failures >= self::MAX_FAILURES) {
                $lockedUntil = Clock::toUtc(Clock::now()->modify('+' . self::LOCK_MINUTES . ' minutes'));
                $failures = 0;
            }
            UserRepository::recordFailure((int) $user['id'], $failures, $lockedUntil);
            return [$lockedUntil === null ? self::INVALID : self::LOCKED, null];
        }

        if (password_needs_rehash((string) $user['password_hash'], self::algorithm())) {
            UserRepository::updatePasswordHash((int) $user['id'], self::hashPassword($password));
        }
        UserRepository::recordSuccess((int) $user['id']);

        return [self::OK, $user];
    }

    /** @param array<string, mixed> $user */
    public static function login(array $user): void
    {
        Session::regenerate();
        Csrf::rotate();
        Session::set('user_id', (int) $user['id']);
        self::$current = null;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$current = null;
        self::$loaded = false;
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = Session::get('user_id');
            $user = is_int($id) ? UserRepository::findById($id) : null;
            if ($user === null || (int) $user['is_active'] !== 1) {
                Session::forget('user_id');
                $user = null;
            }
            self::$current = $user;
        }
        return self::$current;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    private static function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    private static function dummyHash(): string
    {
        static $hash = null;
        $hash ??= self::hashPassword(bin2hex(random_bytes(16)));
        return $hash;
    }
}
