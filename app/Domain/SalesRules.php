<?php

declare(strict_types=1);

namespace RoyalCrm\Domain;

use DateTimeImmutable;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\WorkCalendar;

/**
 * قوانین زمان‌بندی فروش. این کلاس فقط پیشنهاد می‌دهد؛ کارشناس می‌تواند موعد دستی ثبت کند
 * و موعد دستی همیشه بر پیشنهاد مقدم است. همه موعدها به UTC برگردانده می‌شوند.
 */
final class SalesRules
{
    private const FIRST_FOLLOW_UP_DAYS = 3;
    private const SECOND_FOLLOW_UP_DAYS = 5;
    private const FIRST_ACTION_MINUTES = 120;

    /**
     * اقدام بعدی پیشنهادی هنگام ورود به یک مرحله.
     *
     * @param array<string, mixed> $lead  requested_at، consultation_at و consent_contact
     * @return array{action: string, due: ?string}|null
     */
    public static function forStage(int $stage, DateTimeImmutable $now, array $lead): ?array
    {
        $requested = Clock::fromUtc((string) ($lead['requested_at'] ?? Clock::toUtc($now)));

        return match ($stage) {
            Stages::NEW_REQUEST => self::contactAction(
                $lead,
                'ارتباط اولیه با مشتری',
                $now,
                self::utc(WorkCalendar::addWorkingMinutes($requested, self::FIRST_ACTION_MINUTES))
            ),
            Stages::FIRST_CONTACT => self::contactAction(
                $lead,
                'تماس اولیه و هماهنگی جلسه مشاوره',
                $now,
                self::utc(WorkCalendar::nextOpening($now))
            ),
            Stages::CONSULTATION => [
                'action' => 'برگزاری جلسه مشاوره',
                'due' => isset($lead['consultation_at']) ? (string) $lead['consultation_at'] : null,
                'external' => false,
            ],
            Stages::NEEDS_INFO => self::contactAction(
                $lead,
                'دریافت اطلاعات ناقص از مشتری و بررسی',
                $now,
                self::utc(WorkCalendar::addWorkingDays($now, 1))
            ),
            Stages::READY_FOR_PROPOSAL => self::contactAction(
                $lead,
                'ارسال پیشنهاد استاندارد',
                $now,
                self::utc(WorkCalendar::addWorkingDays($now, 1))
            ),
            Stages::PROPOSAL_SENT => self::followUp($now, $lead, self::FIRST_FOLLOW_UP_DAYS, 'پیگیری اول پیشنهاد'),
            Stages::READY_FOR_CONTRACT => self::contactAction(
                $lead,
                'تأیید قرارداد و درخواست پیش‌پرداخت',
                $now,
                self::utc(WorkCalendar::nextOpening($now))
            ),
            Stages::AWAITING_PREPAYMENT => ['action' => 'منتظر پیش‌پرداخت مشتری', 'due' => null, 'external' => false],
            Stages::AWAITING_PROJECT_INFO => ['action' => 'منتظر اطلاعات شروع پروژه از مشتری', 'due' => null, 'external' => false],
            default => null,
        };
    }

    /**
     * اقدام بعدی پس از یک تعامل. null یعنی قاعده‌ای برای این تعامل نیست.
     *
     * @param array<string, mixed> $lead
     * @param int $count تعداد تعامل‌های همین نوع و نتیجه از ورود به مرحله فعلی، شامل همین تعامل
     * @return array{action: string, due: ?string}|null
     */
    public static function afterInteraction(
        string $type,
        ?string $outcome,
        DateTimeImmutable $now,
        array $lead,
        int $count
    ): ?array {
        $decision = [
            'action' => 'تصمیم درباره ادامه پرونده (بایگانی یا غیرفعال)',
            'due' => self::utc(WorkCalendar::addWorkingDays($now, 1)),
            'external' => false,
        ];

        if ($type === 'call' && $outcome === 'no_answer') {
            return $count === 1
                ? self::contactAction(
                    $lead,
                    'ارسال پیام معرفی و تماس مجدد در روز کاری بعد',
                    $now,
                    self::utc(WorkCalendar::addWorkingDays($now, 1))
                )
                : $decision;
        }
        if ($type === 'consultation' && $outcome === 'no_show') {
            return $count === 1
                ? self::contactAction(
                    $lead,
                    'هماهنگی مجدد جلسه مشاوره (یک‌بار)',
                    $now,
                    self::utc(WorkCalendar::addWorkingDays($now, 1))
                )
                : $decision;
        }
        if ($type === 'follow_up' && $outcome === 'no_response' && $count === 1) {
            return self::followUp($now, $lead, self::SECOND_FOLLOW_UP_DAYS, 'پیگیری دوم پیشنهاد');
        }
        return null;
    }

    /** @param array<string, mixed> $lead */
    public static function hasConsent(array $lead): bool
    {
        if (array_key_exists('consent_status', $lead)) {
            return $lead['consent_status'] === 'granted';
        }
        return isset($lead['consent_contact']) && (int) $lead['consent_contact'] === 1;
    }

    /**
     * @param array<string, mixed> $lead
     * @return array{action: string, due: ?string}
     */
    private static function followUp(DateTimeImmutable $now, array $lead, int $workingDays, string $action): array
    {
        if (!self::hasConsent($lead)) {
            return [
                'action' => 'ثبت رضایت مشتری برای پیگیری',
                'due' => self::utc(WorkCalendar::nextOpening($now)),
                'external' => false,
            ];
        }
        return ['action' => $action, 'due' => self::utc(WorkCalendar::addWorkingDays($now, $workingDays)), 'external' => true];
    }

    /**
     * پیشنهاد اقدام بیرونی فقط با رضایت ثبت‌شده مجاز است؛ در غیر این صورت کار داخلی پیشنهاد می‌شود.
     *
     * @param array<string, mixed> $lead
     * @return array{action: string, due: string}
     */
    private static function contactAction(
        array $lead,
        string $action,
        DateTimeImmutable $now,
        string $due
    ): array {
        if (!self::hasConsent($lead)) {
            return [
                'action' => 'بررسی و ثبت رضایت مشتری پیش از تماس یا پیام',
                'due' => self::utc(WorkCalendar::nextOpening($now)),
                'external' => false,
            ];
        }
        return ['action' => $action, 'due' => $due, 'external' => true];
    }

    private static function utc(DateTimeImmutable $time): string
    {
        return Clock::toUtc($time);
    }
}
