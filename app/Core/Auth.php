<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

use RoyalCrm\Repositories\LoginRateLimitRepository;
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
    private const MAX_IP_FAILURES = 30;

    /** @var array<string, mixed>|null */
    private static ?array $current = null;
    private static bool $loaded = false;

    /**
     * @return array{0: string, 1: ?array<string, mixed>} وضعیت و کاربر (فقط در حالت OK)
     */
    public static function attempt(string $username, string $password): array
    {
        $address = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $address = filter_var($address, FILTER_VALIDATE_IP) !== false ? $address : 'unknown';
        $ipKey = hash('sha256', "ip\0" . $address);
        $accountKey = hash('sha256', "account\0" . strtolower($username) . "\0" . $address);

        if ($password === '' || strlen($password) > 200) {
            password_verify($password, self::dummyHash());
            self::recordFailure($ipKey, $accountKey);
            return [self::INVALID, null];
        }
        if (LoginRateLimitRepository::isBlocked($ipKey) || LoginRateLimitRepository::isBlocked($accountKey)) {
            password_verify($password, self::dummyHash());
            return [self::INVALID, null];
        }

        $user = UserRepository::findByUsername($username);
        if ($user === null || (int) $user['is_active'] !== 1) {
            password_verify($password, self::dummyHash());
            self::recordFailure($ipKey, $accountKey);
            return [self::INVALID, null];
        }

        if ($user['locked_until'] !== null && Clock::fromUtc((string) $user['locked_until']) > Clock::now()) {
            password_verify($password, self::dummyHash());
            self::recordFailure($ipKey, $accountKey);
            return [self::INVALID, null];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            UserRepository::recordFailure((int) $user['id']);
            self::recordFailure($ipKey, $accountKey);
            return [self::INVALID, null];
        }

        if (password_needs_rehash((string) $user['password_hash'], self::algorithm())) {
            UserRepository::updatePasswordHash((int) $user['id'], self::hashPassword($password), false);
        }
        UserRepository::recordSuccess((int) $user['id']);
        LoginRateLimitRepository::clear($accountKey);

        return [self::OK, $user];
    }

    private static function recordFailure(string $ipKey, string $accountKey): void
    {
        LoginRateLimitRepository::recordFailure($ipKey, self::MAX_IP_FAILURES);
        LoginRateLimitRepository::recordFailure($accountKey, self::MAX_FAILURES);
    }

    /** @param array<string, mixed> $user */
    public static function login(array $user): void
    {
        Session::regenerate();
        Csrf::rotate();
        Session::set('user_id', (int) $user['id']);
        Session::set('session_version', (int) ($user['session_version'] ?? 0));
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
            $sessionVersion = Session::get('session_version');
            if ($user === null
                || (int) $user['is_active'] !== 1
                || !is_int($sessionVersion)
                || $sessionVersion !== (int) ($user['session_version'] ?? 0)
            ) {
                Session::forget('user_id');
                Session::forget('session_version');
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
