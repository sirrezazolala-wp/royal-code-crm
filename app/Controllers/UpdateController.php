<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Migrator;
use RoyalCrm\Core\Session;
use RoyalCrm\Core\Updater;
use RuntimeException;
use ZipArchive;

/**
 * بهروزرسانی از داخل پنل، فقط برای مدیر. دو گام دارد:
 * ۱) جایگزینی فایل‌ها ۲) اجرای مهاجرت‌های پایگاه داده.
 * هیچ جدولی پاک نمی‌شود، هیچ داده‌ای از دست نمی‌رود و برنامه دوباره نصب نمی‌شود.
 */
final class UpdateController extends Controller
{
    public function index(): void
    {
        $root = ROOT_PATH;
        $current = Updater::currentVersion($root);
        $manifest = Updater::cachedManifest($root);
        $staged = Updater::stagedVersion($root);

        $this->view('update/index', [
            'current' => $current,
            'manifest' => $manifest,
            'staged' => $staged,
            'newer' => $manifest !== null && Updater::isNewer($manifest['version'], $current),
            'canDownload' => $manifest !== null && $manifest['zip'] !== '' && $staged === null,
            'pending' => Migrator::pending(Database::pdo(), $root . '/database/migrations'),
            'settings' => Updater::settings($root),
            'backups' => Updater::backups($root),
            'hasZip' => class_exists(ZipArchive::class),
        ]);
    }

    public function check(): void
    {
        try {
            $manifest = Updater::fetchManifest(ROOT_PATH);
            Updater::saveManifest(ROOT_PATH, $manifest);
        } catch (RuntimeException $e) {
            Session::flash(
                'error',
                'بررسی به‌روزرسانی انجام نشد: ' . $e->getMessage()
                . ' — اگر مخزن خصوصی است یا دانلود بسته‌است، فایل ZIP را از گیت‌هاب بگیرید و در همین صفحه آپلود کنید.'
            );
            redirect('/update');
        }

        $current = Updater::currentVersion(ROOT_PATH);
        if (Updater::isNewer($manifest['version'], $current)) {
            Session::flash('success', 'نسخه ' . $manifest['version'] . ' موجود است.');
        } else {
            Session::flash('success', 'برنامه به‌روز است: نسخه ' . $current);
        }
        redirect('/update');
    }

    public function fetch(): void
    {
        $manifest = Updater::cachedManifest(ROOT_PATH);
        if ($manifest === null) {
            Session::flash('error', 'اول به‌روزرسانی را بررسی کنید.');
            redirect('/update');
        }
        try {
            $package = Updater::downloadPackage(ROOT_PATH, $manifest);
            $version = Updater::stage(ROOT_PATH, $package);
        } catch (RuntimeException $e) {
            Session::flash('error', 'آماده‌سازی بسته انجام نشد: ' . $e->getMessage());
            redirect('/update');
        }

        Session::flash('success', 'نسخه ' . $version . ' آماده نصب است.');
        redirect('/update');
    }

    public function upload(): void
    {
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
            $version = Updater::stage(ROOT_PATH, $package);
        } catch (RuntimeException $e) {
            Session::flash('error', 'بسته خوانده نشد: ' . $e->getMessage());
            redirect('/update');
        }

        Session::flash('success', 'نسخه ' . $version . ' آماده نصب است.');
        redirect('/update');
    }

    public function apply(): void
    {
        try {
            $result = Updater::apply(ROOT_PATH);
        } catch (RuntimeException $e) {
            Session::flash('error', 'به‌روزرسانی انجام نشد: ' . $e->getMessage());
            redirect('/update');
        }

        Session::flash(
            'success',
            'فایل‌های نسخه ' . $result['version'] . ' جایگزین شد (' . $result['files']
            . ' فایل). حالا مهاجرت‌های پایگاه داده را اجرا کنید.'
        );
        redirect('/update');
    }

    public function database(): void
    {
        $applied = Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
        if ($applied === []) {
            Session::flash('success', 'مهاجرت جدیدی نبود؛ پایگاه داده به‌روز است.');
        } else {
            Session::flash('success', 'مهاجرت‌ها اجرا شدند: ' . implode('، ', $applied));
        }
        redirect('/update');
    }

    public function discard(): void
    {
        Updater::discard(ROOT_PATH);
        Session::flash('success', 'بسته آماده نصب حذف شد.');
        redirect('/update');
    }
}
