<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Domain\Stages;
use RoyalCrm\Repositories\LeadRepository;
use RoyalCrm\Support\Clock;

final class ExportController extends Controller
{
    /** خروجی CSV پرونده‌ها برای مدیر. مقادیری که Excel ممکن است اجرا کند، با ' پیشوند می‌شوند. */
    public function leads(): void
    {
        $filename = 'royalcrm-leads-' . Clock::tehran(Clock::now())->format('Y-m-d-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['شناسه', 'نام', 'نام کسب‌وکار', 'موبایل', 'اینستاگرام', 'منبع', 'مرحله', 'مسئول', 'اقدام بعدی', 'موعد اقدام بعدی', 'بایگانی', 'تاریخ ثبت درخواست']);
        foreach (LeadRepository::exportRows() as $row) {
            $stage = (int) $row['stage'];
            fputcsv($out, array_map([self::class, 'cell'], [
                $row['id'],
                $row['full_name'],
                $row['business_name'],
                $row['mobile'],
                $row['instagram_handle'],
                $row['source'],
                Stages::label($stage),
                $row['owner_name'],
                $row['next_action'],
                fmt_datetime($row['next_action_due_at']),
                $row['archived_at'] === null ? '' : 'بله',
                fmt_datetime($row['requested_at']),
            ]));
        }
        fclose($out);
        exit;
    }

    public static function cell(mixed $value): string
    {
        $text = (string) $value;
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'" . $text : $text;
    }
}
