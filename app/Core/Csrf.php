<?php

declare(strict_types=1);

namespace RoyalCrm\Core;

/**
 * توکن CSRF برای همه فرم‌های POST. هر درخواست POST بدون توکن معتبر با 403 رد می‌شود.
 */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf', $token);
        }
        return $token;
    }

    public static function check(): void
    {
        $sent = post('_token');
        if ($sent === '' || !hash_equals(self::token(), $sent)) {
            View::abort(403);
        }
    }

    public static function rotate(): void
    {
        Session::forget('_csrf');
    }
}
