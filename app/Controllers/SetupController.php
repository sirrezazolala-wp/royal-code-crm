<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Installer;
use RoyalCrm\Core\Migrator;
use RoyalCrm\Core\Session;
use RoyalCrm\Core\View;
use RoyalCrm\Repositories\UserRepository;
use RoyalCrm\Services\UserService;
use RoyalCrm\Support\ValidationException;

/**
 * راه‌اندازی اولیه روی هاست بدون ترمینال: ساخت جداول و اولین حساب مدیر.
 * فقط وقتی فعال است که هیچ کاربری وجود نداشته باشد و کد راه‌اندازی در config/config.php
 * (app.setup_token) درست وارد شده باشد. پس از ساخت اولین مدیر، این صفحه برای همیشه 404 می‌دهد.
 */
final class SetupController extends Controller
{
    private const MIN_TOKEN_CHARS = 32;

    public function show(): void
    {
        if (!self::available()) {
            View::abort(404);
        }
        $this->view('setup/index', ['form' => [], 'errors' => []]);
    }

    public function store(): void
    {
        if (!self::available()) {
            View::abort(404);
        }

        $token = (string) config('app.setup_token', '');
        if (strlen($token) < self::MIN_TOKEN_CHARS || str_starts_with($token, 'CHANGE_ME')) {
            Session::flash('error', 'در config/config.php مقدار app.setup_token را با حداقل ۳۲ نویسه تنظیم کنید.');
            redirect('/setup');
        }
        if (!hash_equals($token, post('setup_token'))) {
            Session::flash('error', 'کد راه‌اندازی درست نیست.');
            redirect('/setup');
        }

        try {
            UserService::create([
                'username' => post('username'),
                'display_name' => post('display_name'),
                'password' => post('password'),
                'role' => 'admin',
            ]);
        } catch (ValidationException $e) {
            $this->view('setup/index', ['form' => $_POST, 'errors' => $e->errors]);
            return;
        }

        // نصب کامل شد؛ از این پس installer کاری نمی‌کند و bootstrap برنامه را اجرا می‌کند.
        Installer::lock(ROOT_PATH);

        Session::flash('success', 'حساب مدیر ساخته شد. اکنون وارد شوید.');
        redirect('/login');
    }

    /** جداول را (در صورت نبود) می‌سازد و اگر هنوز کاربری نیست true برمی‌گرداند. */
    private static function available(): bool
    {
        $exists = Database::one(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'"
        );
        if ($exists !== null && UserRepository::countAll() > 0) {
            return false;
        }
        Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
        return UserRepository::countAll() === 0;
    }
}
