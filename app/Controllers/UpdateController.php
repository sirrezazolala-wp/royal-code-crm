<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Migrator;
use RoyalCrm\Core\Session;
use RoyalCrm\Core\Updater;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * به‌روزرسانی از داخل پنل، فقط برای مدیر.
 *
 * دکمه «بررسی و به‌روزرسانی» همه کار را در یک درخواست انجام می‌دهد: بررسی نسخه،
 * دانلود بسته، جایگزینی فایل‌ها و اجرای مهاجرت‌های پایگاه داده. اگر دانلود ممکن
 * نبود، همان فایل ZIP از گیت‌هاب گرفته می‌شود و با یک دکمه نصب می‌شود.
 *
 * هیچ جدولی پاک نمی‌شود، داده‌ای از دست نمی‌رود و برنامه دوباره نصب نمی‌شود.
 */
final class UpdateController extends Controller
{
    public function index(): void
    {
        $root = ROOT_PATH;
        $current = Updater::currentVersion($root);
        $manifest = Updater::cachedManifest($root);

        $this->view('update/index', [
            'current' => $current,
            'manifest' => $manifest,
            'newer' => $manifest !== null && Updater::isNewer($manifest['version'], $current),
            'pending' => Migrator::pending(Database::pdo(), $root . '/database/migrations'),
            'settings' => Updater::settings($root),
            'backups' => Updater::backups($root),
            'hasZip' => class_exists(ZipArchive::class),
        ]);
    }

    /** بررسی نسخه، دانلود، جایگزینی فایل‌ها و مهاجرت؛ همه با یک دکمه. */
    public function run(): void
    {
        $root = ROOT_PATH;

        try {
            $manifest = Updater::fetchManifest($root);
            Updater::saveManifest($root, $manifest);
        } catch (RuntimeException $e) {
            Session::flash(
                'error',
                'دانلود خودکار ممکن نشد: ' . $e->getMessage()
                . ' — نگران نباشید: فایل ZIP را در بخش «نصب با فایل ZIP» همین صفحه آپلود کنید.'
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
            $version = Updater::stage($root, $package);
        } catch (RuntimeException $e) {
            Session::flash(
                'error',
                'دانلود خودکار ممکن نشد: ' . $e->getMessage()
                . ' — فایل ZIP را در بخش «نصب با فایل ZIP» همین صفحه آپلود کنید.'
            );
            redirect('/update');
        }

        $this->install($version);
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
            Session::flash('error', 'این فایل بسته برنامه نیست: ' . $e->getMessage());
            redirect('/update');
        }

        $this->install($version);
    }

    /** اجرای مهاجرت‌های پایگاه داده، اگر نصب فایل‌ها انجام شده و مهاجرت مانده باشد. */
    public function database(): void
    {
        $applied = Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
        Session::flash(
            'success',
            $applied === []
                ? 'مهاجرت جدیدی نبود؛ پایگاه داده به‌روز است.'
                : 'مهاجرت‌ها اجرا شدند: ' . implode('، ', $applied)
        );
        redirect('/update');
    }

    /** جایگزینی فایل‌ها و بعد مهاجرت، با پیام روشن. */
    private function install(string $version): void
    {
        try {
            $result = Updater::apply(ROOT_PATH);
        } catch (RuntimeException $e) {
            Session::flash('error', 'جایگزینی فایل‌ها انجام نشد: ' . $e->getMessage());
            redirect('/update');
        }

        try {
            $applied = Migrator::run(Database::pdo(), ROOT_PATH . '/database/migrations');
        } catch (Throwable $e) {
            Session::flash(
                'error',
                'فایل‌ها به‌روز شدند، اما مهاجرت پایگاه داده انجام نشد: ' . $e->getMessage()
                . ' — در همین صفحه دکمه «اجرای مهاجرت‌ها» را بزنید.'
            );
            redirect('/update');
        }

        $message = 'نسخه ' . $version . ' نصب شد (' . $result['files'] . ' فایل).';
        $message .= $applied === []
            ? ' پایگاه داده به‌روز بود.'
            : ' مهاجرت‌ها اجرا شدند: ' . implode('، ', $applied);
        Session::flash('success', $message);
        redirect('/update');
    }
}
