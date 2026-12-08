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

    public function testPaymentTextIncludesExactInstallmentAmounts(): void
    {
        $basic = PackageCatalog::find('basic');
        $this->assertSame(
            '۷۰٪: ۲۰٬۳۰۰٬۰۰۰ تومان / ۳۰٪: ۸٬۷۰۰٬۰۰۰ تومان',
            PackageCatalog::paymentText($basic)
        );

        foreach (PackageCatalog::all() as $package) {
            $amounts = PackageCatalog::paymentAmounts($package);
            $this->assertSame((int) $package['price_toman'], array_sum($amounts), $package['code'] . ': جمع اقساط دقیق نیست');
        }
    }

    public function testMigrationSplitsStatementsAndDropsComments(): void
    {
        $sql = "-- توضیح; با نقطه‌ویرگول\nCREATE TABLE a (x INT);\nCREATE TABLE b (y INT);\n";
        $statements = Migrator::statements($sql);
        $this->assertSame(2, count($statements));
        $this->assertSame('CREATE TABLE a (x INT)', $statements[0]);
    }

    public function testProductionMigrationAddsOnlyNonDestructiveStatements(): void
    {
        $sql = (string) file_get_contents(ROOT_PATH . '/database/migrations/002_production_integrity.sql');
        $statements = Migrator::statements($sql);
        $this->assertSame(14, count($statements), 'تعداد دستورهای migration تولید تغییر کرده است');
        foreach ($statements as $statement) {
            $this->assertTrue(!preg_match('/\\bDROP\\s+(TABLE|COLUMN|DATABASE)\\b/i', $statement), 'Migration نباید داده یا ساختار موجود را حذف کند');
        }
        $this->assertTrue(str_contains($sql, 'ADD COLUMN session_version'));
        $this->assertTrue(str_contains($sql, 'CREATE TABLE login_rate_limits'));
        $this->assertTrue(str_contains($sql, 'CREATE TABLE company_holidays'));
    }

    public function testInitialSchemaDefinesSevenTables(): void
    {
        $sql = (string) file_get_contents(ROOT_PATH . '/database/migrations/001_initial_schema.sql');
        $this->assertSame(7, count(Migrator::statements($sql)));
    }
}
