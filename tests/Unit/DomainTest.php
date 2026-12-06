<?php

declare(strict_types=1);

use RoyalCrm\Core\Migrator;
use RoyalCrm\Domain\PackageCatalog;
use RoyalCrm\Domain\Stages;

final class DomainTest extends TestCase
{
    public function testActiveAndClosedStages(): void
    {
        $this->assertTrue(Stages::isActive(Stages::FIRST_CONTACT), 'ارتباط اولیه باید فعال باشد');
        $this->assertTrue(!Stages::isActive(Stages::AWAITING_PREPAYMENT), 'منتظر پیش‌پرداخت نباید فعال باشد');
        $this->assertTrue(Stages::isClosed(Stages::INACTIVE), 'غیرفعال باید بسته باشد');
        $this->assertTrue(Stages::isClosed(Stages::CONVERTED), 'تبدیل‌شده باید بسته باشد');
        $this->assertSame('درخواست جدید', Stages::label(Stages::NEW_REQUEST));
    }

    public function testPackageCatalogIsComplete(): void
    {
        $packages = PackageCatalog::all();
        $this->assertSame(4, count($packages));
        foreach ($packages as $package) {
            $this->assertSame(100, array_sum($package['payment']), $package['code'] . ': جمع درصدهای پرداخت ۱۰۰ نیست');
            $this->assertTrue(is_int($package['price_toman']), $package['code'] . ': قیمت باید عدد صحیح باشد');
        }
    }

    public function testPackageCodesAreUnique(): void
    {
        $codes = array_column(PackageCatalog::all(), 'code');
        $this->assertSame(count($codes), count(array_unique($codes)));
    }

    public function testPaymentTextUsesPersianDigits(): void
    {
        $this->assertSame('۷۰٪ / ۳۰٪', PackageCatalog::paymentText(PackageCatalog::find('basic')));
    }

    public function testMigrationSplitsStatementsAndDropsComments(): void
    {
        $sql = "-- توضیح; با نقطه‌ویرگول\nCREATE TABLE a (x INT);\nCREATE TABLE b (y INT);\n";
        $statements = Migrator::statements($sql);
        $this->assertSame(2, count($statements));
        $this->assertSame('CREATE TABLE a (x INT)', $statements[0]);
    }

    public function testInitialSchemaDefinesSevenTables(): void
    {
        $sql = (string) file_get_contents(ROOT_PATH . '/database/migrations/001_initial_schema.sql');
        $this->assertSame(7, count(Migrator::statements($sql)));
    }
}
