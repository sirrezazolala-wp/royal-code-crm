<?php

declare(strict_types=1);

namespace RoyalCrm\Services;

use RoyalCrm\Core\Auth;
use RoyalCrm\Core\Session;
use RoyalCrm\Core\Database;
use RoyalCrm\Repositories\UserRepository;
use RoyalCrm\Support\NotFoundException;
use RoyalCrm\Support\Validator;
use RoyalCrm\Support\ValidationException;

/**
 * مدیریت کاربران داخلی. ثبت‌نام عمومی وجود ندارد؛ کاربر را فقط مدیر یا راه‌اندازی اولیه می‌سازد.
 */
final class UserService
{
    private const MIN_PASSWORD_CHARS = 10;
    private const MAX_PASSWORD_BYTES = 200;

    /** @param array<string, mixed> $in */
    public static function create(array $in): int
    {
        $v = new Validator();
        $username = $v->line('username', $in['username'] ?? null, 50, true);
        $displayName = $v->line('display_name', $in['display_name'] ?? null, 100, true);
        $role = $v->enum('role', $in['role'] ?? null, ['admin', 'member'], true);
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';

        if ($username !== null && !preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            $v->fail('username', 'نام کاربری فقط شامل حروف انگلیسی، عدد، نقطه، خط تیره و زیرخط باشد (حداقل ۳ نویسه).');
        }
        self::checkPassword($v, $password, 'password');
        $v->check();

        if (UserRepository::findByUsername((string) $username) !== null) {
            throw new ValidationException(['username' => 'این نام کاربری قبلاً ثبت شده است.']);
        }
        return UserRepository::create(
            (string) $username,
            (string) $displayName,
            Auth::hashPassword($password),
            (string) $role
        );
    }

    /** فعال یا غیرفعال کردن کاربر؛ کاربر نمی‌تواند خودش را غیرفعال کند و آخرین مدیر فعال حذف نمی‌شود. */
    public static function toggle(int $id, int $actorId): void
    {
        Database::withAdvisoryLock('royalcrm.user-toggle', 15, static function () use ($id, $actorId): void {
            Database::transaction(static function () use ($id, $actorId): void {
                $user = UserRepository::findById($id);
                if ($user === null) {
                    throw new NotFoundException('کاربر یافت نشد.');
                }
                $deactivate = (int) $user['is_active'] === 1;
                if ($deactivate && $id === $actorId) {
                    throw new ValidationException(['form' => 'نمی‌توانید حساب خودتان را غیرفعال کنید.']);
                }
                if ($deactivate && $user['role'] === 'admin' && UserRepository::countActiveAdmins() <= 1) {
                    throw new ValidationException(['form' => 'حداقل یک مدیر فعال باید وجود داشته باشد.']);
                }
                UserRepository::setActive($id, !$deactivate);
            });
        });
    }

    public static function changePassword(int $userId, string $current, string $new, string $confirm): void
    {
        $user = UserRepository::findById($userId);
        if ($user === null) {
            throw new NotFoundException('کاربر یافت نشد.');
        }
        $v = new Validator();
        if (!password_verify($current, (string) $user['password_hash'])) {
            $v->fail('current_password', 'رمز عبور فعلی اشتباه است.');
        }
        self::checkPassword($v, $new, 'new_password');
        if ($new !== $confirm) {
            $v->fail('confirm_password', 'تکرار رمز عبور یکسان نیست.');
        }
        $v->check();

        UserRepository::updatePasswordHash($userId, Auth::hashPassword($new));
        $updatedUser = UserRepository::findById($userId);
        Session::set('session_version', (int) ($updatedUser['session_version'] ?? 0));
    }

    private static function checkPassword(Validator $v, string $password, string $field): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_CHARS) {
            $v->fail($field, 'رمز عبور باید حداقل ۱۰ نویسه باشد.');
        } elseif (strlen($password) > self::MAX_PASSWORD_BYTES) {
            $v->fail($field, 'رمز عبور بیش از حد طولانی است.');
        }
    }
}
