<?php

declare(strict_types=1);

/*
 * آزمون‌های واقعی MySQL/MariaDB؛ روی پایگاه داده آزمایشی خالی اجرا شود.
 * در CI سرویس MySQL جداگانه ساخته می‌شود.
 */

use RoyalCrm\Core\Database;
use RoyalCrm\Core\Installer;
use RoyalCrm\Core\Migrator;
use RoyalCrm\Repositories\InteractionRepository;
use RoyalCrm\Repositories\LeadRepository;
use RoyalCrm\Repositories\ProposalRepository;
use RoyalCrm\Services\LeadService;
use RoyalCrm\Services\ProposalService;
use RoyalCrm\Services\UserService;
use RoyalCrm\Support\ValidationException;
use RoyalCrm\Domain\Stages;

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/autoload.php';

$host = getenv('CRM_TEST_DB_HOST') ?: '127.0.0.1';
$port = (int) (getenv('CRM_TEST_DB_PORT') ?: 3306);
$name = getenv('CRM_TEST_DB_NAME') ?: 'royal_crm_ci';
$user = getenv('CRM_TEST_DB_USER') ?: 'root';
$password = getenv('CRM_TEST_DB_PASSWORD') ?: 'root';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name),
    $user,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
Database::setConnection($pdo);
$pdo->exec("SET time_zone = '+00:00'");
$existingTables = (int) $pdo->query(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
)->fetchColumn();
if ($existingTables !== 0) {
    throw new RuntimeException('آزمون یکپارچگی فقط روی پایگاه داده آزمایشی کاملاً خالی اجرا می‌شود.');
}

$pending = Migrator::pending($pdo, ROOT_PATH . '/database/migrations');
if ($pending !== ['001_initial_schema.sql']) {
    throw new RuntimeException('پایگاه داده CI باید خالی باشد و مهاجرت اولیه در انتظار بماند.');
}
$ledgerExists = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'schema_migrations'"
)->fetchColumn();
if ((int) $ledgerExists !== 0) {
    throw new RuntimeException('Migrator::pending نباید جدول ثبت مهاجرت را ایجاد کند.');
}
if (Installer::usersCount($pdo) !== 0) {
    throw new RuntimeException('نبودن جدول users باید فقط به‌عنوان پایگاه داده خالی شناخته شود.');
}
$initialSchema = (string) file_get_contents(ROOT_PATH . '/database/migrations/001_initial_schema.sql');
$pdo->exec(Migrator::statements($initialSchema)[0]);

$applied = Migrator::run($pdo, ROOT_PATH . '/database/migrations');
if ($applied !== ['001_initial_schema.sql'] || Migrator::pending($pdo, ROOT_PATH . '/database/migrations') !== []) {
    throw new RuntimeException('اجرای مهاجرت MySQL نتیجه مورد انتظار نداشت.');
}

$adminId = UserService::create([
    'username' => 'ci_admin',
    'display_name' => 'مدیر آزمون',
    'password' => 'CI-test-password-2026',
    'role' => 'admin',
]);
$memberId = UserService::create([
    'username' => 'ci_member',
    'display_name' => 'کاربر آزمون',
    'password' => 'CI-member-password-2026',
    'role' => 'member',
]);
$leadResult = LeadService::create([
    'full_name' => 'مشتری آزمون یکپارچگی',
    'mobile' => '09121234567',
    'preferred_channel' => 'phone',
    'consent_contact' => '1',
    'owner_id' => (string) $adminId,
], $adminId, false);
$leadId = (int) ($leadResult['id'] ?? 0);
if ($leadId < 1 || LeadRepository::find($leadId) === null) {
    throw new RuntimeException('ثبت پرونده واقعی در MySQL موفق نشد.');
}

LeadService::addInteraction($leadId, [
    'type' => 'call',
    'outcome' => 'answered',
    'channel' => 'phone',
    'result' => 'پاسخ داد',
    'next_action' => 'پیگیری آزمون',
    'next_action_due_at' => '2024-03-20T08:00',
], $adminId);
if (count(InteractionRepository::forLead($leadId)) !== 2) {
    throw new RuntimeException('تعامل و تاریخچه وضعیت در MySQL ثبت نشدند.');
}

LeadService::changeStage($leadId, ['stage' => (string) Stages::READY_FOR_PROPOSAL], $adminId);
$proposalId = ProposalService::create($leadId, ['package_code' => 'basic'], $adminId);
ProposalService::send($proposalId, $adminId);
ProposalService::saveVersion($proposalId, ['package_code' => 'economy'], $adminId);
$versions = ProposalRepository::versions($proposalId);
if (count($versions) !== 2
    || $versions[0]['package_code'] !== 'economy'
    || $versions[1]['package_code'] !== 'basic'
    || $versions[1]['issued_at'] === null
) {
    throw new RuntimeException('نسخه‌بندی پیشنهاد باید نسخه صادرشده را حفظ کند و نسخه تازه بسازد.');
}

$unsentVersionRejected = false;
try {
    ProposalService::accept($proposalId, $adminId);
} catch (ValidationException) {
    $unsentVersionRejected = true;
}
if (!$unsentVersionRejected) {
    throw new RuntimeException('نسخه پیشنهادی که هنوز ارسال نشده نباید پذیرفته شود.');
}

ProposalService::send($proposalId, $adminId);
Database::execute(
    'UPDATE proposal_versions SET valid_until = ? WHERE proposal_id = ? AND version_no = 2',
    ['2000-01-01 00:00:00', $proposalId]
);
$expiredQuoteRejected = false;
try {
    ProposalService::accept($proposalId, $adminId);
} catch (ValidationException) {
    $expiredQuoteRejected = true;
}
Database::execute(
    'UPDATE proposal_versions SET valid_until = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE proposal_id = ? AND version_no = 2',
    [$proposalId]
);
if (!$expiredQuoteRejected) {
    throw new RuntimeException('پیشنهاد منقضی‌شده نباید پذیرفته شود.');
}

ProposalService::accept($proposalId, $adminId);
$acceptedProposal = ProposalRepository::find($proposalId);
$acceptedLead = LeadRepository::find($leadId);
if (($acceptedProposal['status'] ?? null) !== 'accepted'
    || (int) ($acceptedLead['stage'] ?? 0) !== Stages::READY_FOR_CONTRACT
) {
    throw new RuntimeException('ثبت پذیرش پیشنهاد باید پرونده را به مرحله عقد قرارداد ببرد.');
}

try {
    UserService::toggle($adminId, $adminId);
    throw new RuntimeException('کاربر نباید بتواند خودش را غیرفعال کند.');
} catch (ValidationException) {
}

try {
    UserService::toggle($adminId, $memberId);
    throw new RuntimeException('آخرین مدیر فعال نباید توسط کاربر دیگری غیرفعال شود.');
} catch (ValidationException) {
}
$admin = Database::one('SELECT is_active FROM users WHERE id = ?', [$adminId]);
if ((int) ($admin['is_active'] ?? 0) !== 1) {
    throw new RuntimeException('آخرین مدیر فعال پس از تلاش غیرفعال‌سازی باید فعال بماند.');
}

fwrite(STDOUT, "آزمون‌های یکپارچگی MySQL موفق بودند.\n");
