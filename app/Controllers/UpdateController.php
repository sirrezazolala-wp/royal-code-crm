<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Core\Database;
use RoyalCrm\Core\DatabaseBackup;
use RoyalCrm\Core\Migrator;
use RoyalCrm\Core\Session;
use RoyalCrm\Core\Updater;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * به‌روزرسانی از داخل پنل، فقط برای مدیر.
 * manifest، ZIP و فایل‌های آماده پیش از نصب با امضای ناشر و SHA-256 بررسی می‌شوند.
 */
final class UpdateController extends Controller
{
    public function index(): void
    {
        $root = ROOT_PATH;
        $current = Updater::currentVersion($root);
        $settings = Updater::settings($root);
        $manifest = $settings['auto_updates_enabled'] ? Updater::cachedManifest($root) : null;

        $this->view('update/index', [
            'current' => $current,
            'manifest' => $manifest,
            'newer' => $manifest !== null && Updater::isNewer($manifest['version'], $current),
            'pending' => Migrator::pending(Database::pdo(), $root . '/database/migrations'),
            'settings' => $settings,
            'backups' => Updater::backups($root),
            'databaseBackups' => DatabaseBackup::backups($root),
            'hasZip' => class_exists(ZipArchive::class),
        ]);
    }

    /** بررسی نسخه، دانلود، جایگزینی فایل‌ها و مهاجرت؛ همه با یک دکمه. */
    public function run(): void
    {
        $root = ROOT_PATH;

        try {
            Updater::assertAutoUpdatesEnabled($root);
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            redirect('/update');
        }

        try {
            $manifest = Updater::fetchManifest($root);
            Updater::saveManifest($root, $manifest);
        } catch (RuntimeException $e) {
            error_log((string) $e);
            Session::flash(
                'error',
                'بررسی manifest یا امضای ناشر انجام نشد. کلید عمومی و تنظیمات انتشار را بررسی کنید؛ جزئیات در گزارش سرور ثبت شد.'
            );
            redirect('/update');
        }

        $current = Updater::currentVersion($root);
        if (!Updater::isNewer($manifest['version'], $current)) {
            Session::flash('success', 'برنامه به‌روز است: نسخه ' . $current);
            redirect('/update');
        }

        try {
            $package = Updater::downloadPackage($root, $manifest);
            $version = Updater::stage($root, $package, $manifest);
            if ($version !== $manifest['version']) {
                Updater::discard($root);
                throw new RuntimeException('شماره نسخه داخل بسته با فایل نسخه‌ها هماهنگ نیست.');
            }
        } catch (RuntimeException $e) {
            Updater::discard($root);
            error_log((string) $e);
            Session::flash(
                'error',
                'دریافت یا بررسی بسته انجام نشد؛ کلید، manifest یا دسترسی دانلود را بررسی کنید. در صورت نیاز ZIP همان انتشار امضاشده را بارگذاری کنید؛ جزئیات در گزارش سرور است.'
            );
            redirect('/update');
        }

        $this->install($version);
    }

    public function upload(): void
    {
        try {
            Updater::assertAutoUpdatesEnabled(ROOT_PATH);
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            redirect('/update');
        }

        $file = $_FILES['package'] ?? null;
        if (!is_array($file) || !isset($file['tmp_name'], $file['error'])) {
            Session::flash('error', 'فایل ZIP انتخاب نشده است.');
            redirect('/update');
        }
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            Session::flash('error', 'بارگذاری فایل انجام نشد. حجم مجاز بارگذاری هاست را بررسی کنید.');
            redirect('/update');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > Updater::MAX_BYTES) {
            Session::flash('error', 'حجم فایل ZIP مجاز نیست.');
            redirect('/update');
        }
        if ((string) @file_get_contents((string) $file['tmp_name'], false, null, 0, 2) !== 'PK') {
            Session::flash('error', 'این فایل ZIP نیست.');
            redirect('/update');
        }

        $package = Updater::updateDir(ROOT_PATH) . '/upload.zip';
        if (!Updater::ensureDir(dirname($package)) || !move_uploaded_file((string) $file['tmp_name'], $package)) {
            Session::flash('error', 'ذخیره فایل ارسالی ممکن نشد.');
            redirect('/update');
        }

        try {
            $manifest = Updater::cachedManifest(ROOT_PATH);
            if ($manifest === null) {
                $manifest = Updater::fetchManifest(ROOT_PATH);
                Updater::saveManifest(ROOT_PATH, $manifest);
            }
            $version = Updater::stage(ROOT_PATH, $package, $manifest);
        } catch (RuntimeException $e) {
            error_log((string) $e);
            Updater::discard(ROOT_PATH);
            Session::flash('error', 'اصالت فایل ZIP تأیید نشد؛ فقط بسته مطابق manifest امضاشده نصب می‌شود. جزئیات در گزارش سرور ثبت شد.');
            redirect('/update');
        }
        if (version_compare($version, Updater::currentVersion(ROOT_PATH), '<')) {
            Updater::discard(ROOT_PATH);
            Session::flash('error', 'نصب نسخه قدیمی‌تر از فایل‌های فعلی مجاز نیست.');
            redirect('/update');
        }

        $this->install($version);
    }

    /** اجرای مهاجرت‌های پایگاه داده، اگر نصب فایل‌ها انجام شده و مهاجرت مانده باشد. */
    public function database(): void
    {
        try {
            $applied = Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
        } catch (Throwable $e) {
            error_log((string) $e);
            Session::flash(
                'error',
                'مهاجرت انجام نشد. سامانه بازگردانی خودکار را انجام داد یا پشتیبان را برای بازیابی دستی نگه داشت؛ جزئیات در گزارش سرور است.'
            );
            redirect('/update');
        }
        $message = $applied === []
            ? 'مهاجرت جدیدی نبود؛ پایگاه داده به‌روز است.'
            : 'مهاجرت‌ها اجرا شدند: ' . implode('، ', $applied);
        if (($backup = Migrator::lastBackup()) !== null) {
            $message .= ' پشتیبان پایگاه داده: ' . $backup;
        }
        Session::flash('success', $message);
        redirect('/update');
    }

    /** جایگزینی فایل‌ها و بعد مهاجرت، با پیام روشن. */
    private function install(string $version): void
    {
        try {
            $result = Updater::apply(ROOT_PATH);
        } catch (RuntimeException $e) {
            error_log((string) $e);
            Session::flash('error', 'جایگزینی فایل‌ها انجام نشد. جزئیات در گزارش سرور ثبت شده است.');
            redirect('/update');
        }

        try {
            $applied = Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
        } catch (Throwable $e) {
            error_log((string) $e);
            try {
                Updater::restore(ROOT_PATH, $result['backup']);
                $fileMessage = ' فایل‌های برنامه هم از پشتیبان قبلی بازگردانی شدند.';
            } catch (Throwable $restoreError) {
                error_log((string) $restoreError);
                $fileMessage = ' بازگردانی فایل‌ها خودکار انجام نشد؛ پشتیبان فایل‌ها: ' . $result['backup'];
            }
            Session::flash(
                'error',
                'مهاجرت انجام نشد؛ پایگاه داده بازگردانی خودکار شد یا پشتیبان آن برای بازیابی دستی محفوظ است.'
                . $fileMessage . ' جزئیات در گزارش سرور است.'
            );
            redirect('/update');
        }

        $message = 'نسخه ' . $version . ' نصب شد (' . $result['files'] . ' فایل).';
        $message .= $applied === []
            ? ' پایگاه داده به‌روز بود.'
            : ' مهاجرت‌ها اجرا شدند: ' . implode('، ', $applied);
        if (($databaseBackup = Migrator::lastBackup()) !== null) {
            $message .= ' پشتیبان پایگاه داده: ' . $databaseBackup;
        }
        Session::flash('success', $message);
        redirect('/update');
    }
}
