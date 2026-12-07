<?php

declare(strict_types=1);

use RoyalCrm\Domain\SalesRules;
use RoyalCrm\Domain\Stages;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\WorkCalendar;

/*
 * مرجع زمانی: ۲۰ مارس ۲۰۲۴ چهارشنبه است. وقت ایران UTC+03:30 است،
 * پس ۱۰:۰۰ تهران برابر ۰۶:۳۰ UTC است.
 */
final class CalendarRulesTest extends TestCase
{
    private static function utc(string $value): DateTimeImmutable
    {
        return Clock::fromUtc($value);
    }

    public function testThursdayAndFridayAreClosed(): void
    {
        $this->assertTrue(!WorkCalendar::isWorkingDay(self::utc('2024-03-21 06:30:00')), 'پنجشنبه باید تعطیل باشد');
        $this->assertTrue(!WorkCalendar::isWorkingDay(self::utc('2024-03-22 06:30:00')), 'جمعه باید تعطیل باشد');
        $this->assertTrue(WorkCalendar::isWorkingDay(self::utc('2024-03-23 06:30:00')), 'شنبه باید کاری باشد');
    }

    public function testFridayMovesToSaturdayOpening(): void
    {
        $next = WorkCalendar::nextOpening(self::utc('2024-03-22 06:30:00'));
        $this->assertSame('2024-03-23 04:30:00', Clock::toUtc($next));
    }

    public function testWorkingMinutesSpillOverToNextOpening(): void
    {
        // شنبه ۱۵:۰۰ تهران + ۱۲۰ دقیقه کاری: ۶۰ دقیقه تا ۱۶:۰۰ و ۶۰ دقیقه از یکشنبه ۰۸:۰۰ → یکشنبه ۰۹:۰۰
        $result = WorkCalendar::addWorkingMinutes(self::utc('2024-03-23 11:30:00'), 120);
        $this->assertSame('2024-03-24 05:30:00', Clock::toUtc($result));
    }

    public function testWorkingDaysSkipClosedDays(): void
    {
        // چهارشنبه ۱۰:۰۰ + ۱ روز کاری = شنبه ۱۰:۰۰
        $result = WorkCalendar::addWorkingDays(self::utc('2024-03-20 06:30:00'), 1);
        $this->assertSame('2024-03-23 06:30:00', Clock::toUtc($result));
    }

    public function testFollowUpDueDatesUseWorkingDays(): void
    {
        $now = self::utc('2024-03-20 06:30:00');

        $first = SalesRules::forStage(Stages::PROPOSAL_SENT, $now, ['consent_contact' => 1]);
        $this->assertSame('2024-03-25 06:30:00', $first['due'], 'پیگیری اول: ۳ روز کاری بعد');

        $second = SalesRules::afterInteraction('follow_up', 'no_response', $now, ['consent_contact' => 1], 1);
        $this->assertSame('پیگیری دوم پیشنهاد', $second['action']);
        $this->assertSame('2024-03-27 06:30:00', $second['due'], 'پیگیری دوم: ۵ روز کاری بعد');
    }

    public function testFollowUpNeedsConsentFirst(): void
    {
        $action = SalesRules::forStage(Stages::PROPOSAL_SENT, self::utc('2024-03-20 06:30:00'), ['consent_contact' => 0]);
        $this->assertSame('ثبت رضایت مشتری برای پیگیری', $action['action']);

        $initial = SalesRules::forStage(Stages::NEW_REQUEST, self::utc('2024-03-20 06:30:00'), []);
        $this->assertTrue(str_contains($initial['action'], 'رضایت'), 'درخواست جدید نباید بدون رضایت به تماس منجر شود');
    }

    public function testFirstNoAnswerGetsRetryThenDecision(): void
    {
        $now = self::utc('2024-03-20 06:30:00');

        $first = SalesRules::afterInteraction('call', 'no_answer', $now, ['consent_contact' => 1], 1);
        $this->assertSame('2024-03-23 06:30:00', $first['due'], 'تلاش مجدد در روز کاری بعد');

        $second = SalesRules::afterInteraction('call', 'no_answer', $now, ['consent_contact' => 1], 2);
        $this->assertTrue(str_contains($second['action'], 'تصمیم'), 'پس از دومین بی‌پاسخی باید تصمیم گرفته شود');
    }

    public function testExternalContactSuggestionsRequireConsent(): void
    {
        $now = self::utc('2024-03-20 06:30:00');
        foreach ([null, 0] as $consent) {
            $lead = ['consent_contact' => $consent];
            $stage = SalesRules::forStage(Stages::FIRST_CONTACT, $now, $lead);
            $call = SalesRules::afterInteraction('call', 'no_answer', $now, $lead, 1);
            $meeting = SalesRules::afterInteraction('consultation', 'no_show', $now, $lead, 1);
            $this->assertTrue(str_contains($stage['action'], 'رضایت'), 'مرحله ارتباط نباید بدون رضایت پیشنهاد تماس دهد');
            $this->assertTrue(str_contains($call['action'], 'رضایت'), 'تماس بی‌پاسخ نباید پیام/تماس مجدد پیشنهاد دهد');
            $this->assertTrue(str_contains($meeting['action'], 'رضایت'), 'عدم حضور نباید هماهنگی مجدد پیشنهاد دهد');
        }
    }
}
