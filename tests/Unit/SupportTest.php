<?php

declare(strict_types=1);

use RoyalCrm\Support\Clock;
use RoyalCrm\Support\Jalali;
use RoyalCrm\Support\Persian;
use RoyalCrm\Support\Validator;

final class SupportTest extends TestCase
{
    public function testNowruzDatesConvertToJalali(): void
    {
        $this->assertSame([1403, 1, 1], Jalali::fromGregorian(2024, 3, 20));
        $this->assertSame([1402, 12, 29], Jalali::fromGregorian(2024, 3, 19));
    }

    public function testFormatUsesTehranTime(): void
    {
        // ساعت ۲۱:۰۰ UTC در تهران ۰۰:۳۰ روز بعد است.
        $time = new DateTimeImmutable('2024-03-20 21:00:00', new DateTimeZone('UTC'));
        $this->assertSame('1403/01/02 00:30', Jalali::formatTehran($time));
        $this->assertSame('1403/01/02', Jalali::formatTehran($time, false));
    }

    public function testPersianDigitsAndMoney(): void
    {
        $this->assertSame('۱۴۰۳', Persian::digits('1403'));
        $this->assertSame('۲۹٬۰۰۰٬۰۰۰ تومان', Persian::money(29000000));
        $this->assertSame('—', Persian::money(null));
    }

    public function testParseIntAcceptsPersianAndSeparators(): void
    {
        $this->assertSame(29000000, Persian::parseInt('۲۹٬۰۰۰٬۰۰۰'));
        $this->assertSame(29000000, Persian::parseInt('29,000,000'));
        $this->assertSame(null, Persian::parseInt('abc'));
    }

    public function testMobileIsNormalized(): void
    {
        $this->assertSame('09121234567', Persian::normalizeMobile('۰۹۱۲۱۲۳۴۵۶۷'));
        $this->assertSame('09121234567', Persian::normalizeMobile('+98 912 123 4567'));
        $this->assertSame(null, Persian::normalizeMobile('0912123456'));
    }

    public function testInvalidMobileIsRejectedByValidator(): void
    {
        $v = new Validator();
        $v->mobile('mobile', '12345');
        $this->assertTrue(isset($v->errors()['mobile']), 'خطای موبایل ثبت نشد');
    }

    public function testInstagramUrlIsReducedToHandle(): void
    {
        $v = new Validator();
        $this->assertSame(
            ['royal.code', 'https://www.instagram.com/royal.code/'],
            $v->instagram('instagram_handle', 'https://www.instagram.com/Royal.Code/?hl=fa')
        );
        $this->assertSame([], $v->errors());
    }

    public function testTehranLocalInputIsStoredAsUtc(): void
    {
        $local = Clock::parseTehranLocal('2024-03-21T10:00');
        $this->assertSame('2024-03-21 06:30:00', Clock::toUtc($local));
        $this->assertSame(null, Clock::parseTehranLocal('bad'));
    }
}
