<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Core\Auth;
use RoyalCrm\Core\Session;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        $this->view('auth/login');
    }

    public function login(): void
    {
        $username = mb_substr(trim(post('username')), 0, 50);
        $password = post('password');

        [$status, $user] = ($password === '' || strlen($password) > 200)
            ? [Auth::INVALID, null]
            : Auth::attempt($username, $password);

        if ($status === Auth::OK && $user !== null) {
            Auth::login($user);
            redirect('/');
        }

        Session::flash('error', $status === Auth::LOCKED
            ? 'به‌دلیل تلاش‌های ناموفق متعدد، ورود این حساب ۱۵ دقیقه قفل است.'
            : 'نام کاربری یا رمز عبور اشتباه است.');
        redirect('/login');
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }
}
