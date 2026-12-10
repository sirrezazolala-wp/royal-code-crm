<?php

declare(strict_types=1);

/*
 * آزمون‌های واقعی MySQL/MariaDB؛ روی پایگاه داده آزمایشی خالی اجرا شود.
 * در CI سرویس MySQL جداگانه ساخته می‌شود.
 */

use RoyalCrm\Core\Auth;
use RoyalCrm\Core\Database;
use RoyalCrm\Core\DatabaseBackup;
use RoyalCrm\Core\Installer;
use RoyalCrm\Core\Migrator;
use RoyalCrm\Repositories\CalendarRepository;
use RoyalCrm\Repositories\InteractionRepository;
use RoyalCrm\Repositories\LeadRepository;
use RoyalCrm\Repositories\LoginRateLimitRepository;
use RoyalCrm\Repositories\ProposalRepository;
use RoyalCrm\Services\LeadService;
use RoyalCrm\Services\ProposalService;
use RoyalCrm\Services\UserService;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\ValidationException;
use RoyalCrm\Support\WorkCalendar;
use RoyalCrm\Domain\Stages;

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/autoload.php';
require_once ROOT_PATH . '/app/helpers.php';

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
if ($pending !== ['001_initial_schema.sql', '002_production_integrity.sql']) {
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
$initialStatements = Migrator::statements($initialSchema);
$pdo->exec($initialStatements[0]);
if (Installer::usersCount($pdo) !== 0) {
    throw new RuntimeException('جدول خالی users باید صفر کاربر گزارش کند.');
}
foreach (array_slice($initialStatements, 1) as $statement) {
    $pdo->exec($statement);
}

// داده‌های موجود در نسخه 0.3.5 را پیش از مهاجرت افزایشی می‌سازیم تا حفظ آن‌ها بررسی شود.
$legacyAt = '2024-01-01 12:00:00';
$legacyUser = $pdo->prepare(
    'INSERT INTO users (username, display_name, password_hash, role, is_active, created_at, updated_at)'
    . ' VALUES (?, ?, ?, ?, 1, ?, ?)'
);
$legacyUser->execute(['legacy_member', 'کاربر قبلی', password_hash('legacy-password', PASSWORD_DEFAULT), 'member', $legacyAt, $legacyAt]);
$legacyUserId = (int) $pdo->lastInsertId();
$legacyLeadInsert = $pdo->prepare(
    'INSERT INTO leads (full_name, mobile, consent_contact, requested_at, stage, stage_changed_at, created_by, created_at, updated_at)'
    . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$legacyLeadInsert->execute(['مشتری قبلی', '09121111111', 1, $legacyAt, Stages::NEW_REQUEST, $legacyAt, $legacyUserId, $legacyAt, $legacyAt]);
$legacyLeadId = (int) $pdo->lastInsertId();
$legacyProposalInsert = $pdo->prepare(
    'INSERT INTO proposals (lead_id, status, decided_at, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)'
);
$legacyProposalInsert->execute([$legacyLeadId, 'accepted', $legacyAt, $legacyUserId, $legacyAt, $legacyAt]);
$legacyProposalId = (int) $pdo->lastInsertId();
$legacyVersionInsert = $pdo->prepare(
    'INSERT INTO proposal_versions (proposal_id, version_no, package_code, package_name, price_toman,'
    . ' delivery_working_days, payment_terms, inclusions, exclusions, dependencies, customer_name, mobile,'
    . ' issued_at, valid_until, created_by, created_at) VALUES (?, 1, ?, ?, 100000, 10, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$legacyVersionInsert->execute([
    $legacyProposalId, 'basic', 'پایه', 'شرایط قدیمی', 'خدمات قدیمی', 'مستثنیات قدیمی', 'وابستگی قدیمی',
    'مشتری قبلی', '09121111111', $legacyAt, '2024-01-08 12:00:00', $legacyUserId, $legacyAt,
]);
$legacyVersionId = (int) $pdo->lastInsertId();
$legacyCheck = $pdo->prepare(
    'INSERT INTO project_start_checks (lead_id, check_code, confirmed_by, confirmed_at) VALUES (?, ?, ?, ?)'
);
$legacyCheck->execute([$legacyLeadId, 'scope_confirmed', $legacyUserId, $legacyAt]);

$applied = Migrator::run($pdo, ROOT_PATH . '/database/migrations');
if ($applied !== ['001_initial_schema.sql', '002_production_integrity.sql'] || Migrator::pending($pdo, ROOT_PATH . '/database/migrations') !== []) {
    throw new RuntimeException('اجرای مهاجرت MySQL نتیجه مورد انتظار نداشت.');
}
$preservedLead = Database::one('SELECT full_name, mobile, consent_contact, consent_status FROM leads WHERE id = ?', [$legacyLeadId]);
$preservedProposal = Database::one('SELECT status, accepted_version_id FROM proposals WHERE id = ?', [$legacyProposalId]);
$preservedCheckEvent = Database::one(
    'SELECT is_confirmed, actor_id, occurred_at FROM project_start_check_events WHERE lead_id = ? AND check_code = ?',
    [$legacyLeadId, 'scope_confirmed']
);
if ($preservedLead === null || $preservedLead['full_name'] !== 'مشتری قبلی'
    || $preservedLead['mobile'] !== '09121111111' || $preservedLead['consent_status'] !== 'granted'
    || $preservedProposal === null || $preservedProposal['status'] !== 'accepted'
    || (int) $preservedProposal['accepted_version_id'] !== $legacyVersionId
    || $preservedCheckEvent === null || (int) $preservedCheckEvent['is_confirmed'] !== 1
    || (int) $preservedCheckEvent['actor_id'] !== $legacyUserId
) {
    throw new RuntimeException('مهاجرت افزایشی باید داده‌های موجود مشتری، پیشنهاد پذیرفته‌شده و چک‌لیست را حفظ و نگاشت کند.');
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
if ((int) $pdo->query('SELECT COUNT(*) FROM lead_consent_events WHERE lead_id = ' . $leadId)->fetchColumn() !== 1) {
    throw new RuntimeException('رضایت اولیه باید در جدول رویدادهای رضایت ثبت شود.');
}

$instagramOnly = LeadService::create([
    'full_name' => 'مشتری اینستاگرامی',
    'instagram_handle' => 'royal_customer_test',
    'owner_id' => (string) $adminId,
], $adminId, false);
$instagramLead = LeadRepository::find((int) ($instagramOnly['id'] ?? 0));
if ($instagramLead === null || $instagramLead['mobile'] !== null || $instagramLead['instagram_handle'] !== 'royal_customer_test') {
    throw new RuntimeException('ثبت مشتری اینستاگرامی بدون شماره موبایل انجام نشد.');
}

$consentLeadResult = LeadService::create([
    'full_name' => 'مشتری لغو رضایت',
    'mobile' => '09122222222',
    'consent_status' => 'granted',
    'owner_id' => (string) $adminId,
], $adminId, false);
$consentLeadId = (int) ($consentLeadResult['id'] ?? 0);
$consentLead = LeadRepository::find($consentLeadId);
if ($consentLead === null || (int) $consentLead['next_action_external'] !== 1) {
    throw new RuntimeException('اقدام بیرونی با رضایت معتبر باید نشان‌گذاری شود.');
}
LeadService::update($consentLeadId, [
    'full_name' => 'مشتری لغو رضایت',
    'mobile' => '09122222222',
    'consent_status' => 'revoked',
    'owner_id' => (string) $adminId,
], $adminId);
$revokedLead = LeadRepository::find($consentLeadId);
if ($revokedLead === null || $revokedLead['consent_status'] !== 'revoked'
    || (int) $revokedLead['next_action_external'] !== 0
    || $revokedLead['next_action'] !== 'بررسی و ثبت رضایت مشتری پیش از تماس یا پیام'
) {
    throw new RuntimeException('پس‌گرفتن رضایت باید اقدام بیرونی را به اقدام داخلی تبدیل کند.');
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
LeadService::addInteraction($leadId, [
    'type' => 'note',
    'result' => 'آزمون حفظ اقدام دستی',
    'next_action' => 'اقدام دستی مهم',
    'next_action_due_at' => '2024-03-22T08:00',
    'next_action_external' => '1',
], $adminId);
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
$manualActionLead = LeadRepository::find($leadId);
if ($manualActionLead === null || $manualActionLead['next_action'] !== 'اقدام دستی مهم'
    || ($manualActionLead['next_action_source'] ?? null) !== 'manual'
) {
    throw new RuntimeException('صدور نسخه جدید نباید اقدام دستی فعلی را بازنویسی کند.');
}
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
    || (int) ($acceptedProposal['accepted_version_id'] ?? 0) !== (int) $versions[0]['id']
    || (int) ($acceptedLead['stage'] ?? 0) !== Stages::READY_FOR_CONTRACT
) {
    throw new RuntimeException('ثبت پذیرش باید نسخه دقیق پیشنهاد را نگه دارد و پرونده را به عقد قرارداد ببرد.');
}

foreach (LeadService::START_CHECKS as $code => $_label) {
    LeadService::setStartCheck($leadId, $code, true, $adminId);
}
$checkEventCount = (int) $pdo->query('SELECT COUNT(*) FROM project_start_check_events WHERE lead_id = ' . $leadId)->fetchColumn();
if ($checkEventCount !== count(LeadService::START_CHECKS)) {
    throw new RuntimeException('هر تغییر چک‌لیست باید در تاریخچه ممیزی ثبت شود.');
}
$earlyProjectRejected = false;
try {
    LeadService::startProject($leadId, ['project_started_at' => '2000-01-01T10:00'], $adminId);
} catch (ValidationException) {
    $earlyProjectRejected = true;
}
if (!$earlyProjectRejected) {
    throw new RuntimeException('شروع پروژه پیش از پذیرش پیشنهاد و پیش‌پرداخت باید رد شود.');
}
LeadService::startProject($leadId, [], $adminId);
if ((int) (LeadRepository::find($leadId)['stage'] ?? 0) !== Stages::CONVERTED) {
    throw new RuntimeException('شروع پروژه پس از پذیرش و تکمیل چک‌لیست باید پرونده را تبدیل کند.');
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

$memberBefore = Database::one('SELECT session_version FROM users WHERE id = ?', [$memberId]);
UserService::toggle($memberId, $adminId);
UserService::toggle($memberId, $adminId);
$memberAfter = Database::one('SELECT session_version FROM users WHERE id = ?', [$memberId]);
if ((int) ($memberAfter['session_version'] ?? 0) !== (int) ($memberBefore['session_version'] ?? 0) + 2) {
    throw new RuntimeException('غیرفعال‌سازی و فعال‌سازی کاربر باید نشست‌های قبلی را باطل کند.');
}

// The dashboard is a read-only view over the same presets used by the full lists.
$workbenchNow = Clock::fromUtc('2025-01-03 08:00:00');
$createQueueFixture = static function (int $stage, ?string $due, int $external = 0, string $consent = 'unknown',
    ?string $archived = null, string $since = '2025-01-02 07:00:00') use ($adminId): int {
    return LeadRepository::insert([
        'full_name' => 'پرونده آزمایشی <فروش>',
        'requested_at' => $since,
        'stage' => $stage,
        'stage_changed_at' => $since,
        'next_action' => $due === null ? null : 'بررسی پرونده',
        'next_action_due_at' => $due,
        'next_action_external' => $external,
        'consent_status' => $consent,
        'created_by' => $adminId,
        'archived_at' => $archived,
    ]);
};
$oldDue = $createQueueFixture(Stages::FIRST_CONTACT, '2025-01-02 13:00:00', 1, 'granted');
$internal = $createQueueFixture(Stages::NEEDS_INFO, '2025-01-03 07:30:00', 0, 'revoked');
$today = $createQueueFixture(Stages::PROPOSAL_SENT, '2025-01-03 13:00:00', 1, 'granted');
$beforeMidnight = $createQueueFixture(Stages::FIRST_CONTACT, '2025-01-03 20:29:59');
$atMidnight = $createQueueFixture(Stages::FIRST_CONTACT, '2025-01-03 20:30:00');
$blockedContact = $createQueueFixture(Stages::PROPOSAL_SENT, '2025-01-02 10:00:00', 1, 'revoked');
$archived = $createQueueFixture(Stages::FIRST_CONTACT, '2025-01-02 09:00:00', 0, 'granted', '2025-01-02 12:00:00');
$inactive = $createQueueFixture(Stages::INACTIVE, '2025-01-02 08:00:00');
$ready = $createQueueFixture(Stages::READY_FOR_PROPOSAL, null);
$oldPayment = $createQueueFixture(Stages::AWAITING_PREPAYMENT, null);
$newPayment = $createQueueFixture(Stages::AWAITING_PREPAYMENT, null, since: '2025-01-03 06:00:00');
$queueIds = static fn (array $queue): array => array_map('intval', array_column($queue['rows'], 'id'));
$workbench = LeadRepository::workbench($workbenchNow);
if ($queueIds($workbench['work_due']) !== [$oldDue, $internal, $today, $beforeMidnight]
    || $queueIds($workbench['ready_proposal']) !== [$ready]
    || $queueIds($workbench['awaiting_prepayment']) !== [$oldPayment, $newPayment]) {
    throw new RuntimeException('صف‌های میز کار باید مهلت تهران، رضایت، بایگانی و ترتیب انتظار را رعایت کنند.');
}
define('APP_BASE_PATH', '/crm');
// Rendering a lead normally has no form-error array; the needs section must still open.
ob_start();
(new \RoyalCrm\Controllers\LeadController())->show($ready);
$leadHtml = (string) ob_get_clean();
if (!str_contains($leadHtml, '/crm/leads/' . $ready . '/needs')
    || !str_contains($leadHtml, 'ذخیره نیازسنجی')) {
    throw new RuntimeException('نمای پرونده باید فرم نیازسنجی را بدون خطای اعتبارسنجی نمایش دهد.');
}
$nowUtc = Clock::toUtc($workbenchNow);
ob_start();
require ROOT_PATH . '/app/Views/dashboard/workbench.php';
$html = (string) ob_get_clean();
if (!str_contains($html, '/crm/leads/' . $today)
    || !str_contains($html, '/crm/leads?preset=awaiting_prepayment')
    || !str_contains($html, 'عقب‌افتاده')
    || !str_contains($html, 'تهیهٔ داخلی؛ بدون مجوز تماس')
    || !str_contains($html, '&lt;فروش&gt;')
    || str_contains($html, '<فروش>')) {
    throw new RuntimeException('نمای میز کار باید لینک، موعد و نام‌های escapeشده را نشان دهد.');
}
$extra1 = $createQueueFixture(Stages::FIRST_CONTACT, '2025-01-03 20:31:00');
$extra2 = $createQueueFixture(Stages::FIRST_CONTACT, '2025-01-03 20:32:00');
$preview = LeadRepository::workbench(Clock::fromUtc('2025-01-04 08:00:00'))['work_due'];
$fullQueue = LeadRepository::search(
    ['q' => '', 'stage' => null, 'owner' => null, 'archived' => false, 'preset' => 'work_due'],
    1,
    Clock::fromUtc('2025-01-04 08:00:00')
);
if ($preview['total'] !== 7 || count($preview['rows']) !== 5 || $fullQueue['total'] !== 7
    || array_values(array_diff($queueIds($fullQueue), $queueIds($preview))) !== [$extra1, $extra2]) {
    throw new RuntimeException('پیش‌نمایش باید محدود باشد و شمار آن با فهرست کامل یکسان بماند.');
}

$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
for ($attempt = 0; $attempt < 5; $attempt++) {
    [$status] = Auth::attempt('missing_test_user', 'wrong-password');
    if ($status !== Auth::INVALID) {
        throw new RuntimeException('پاسخ ورود برای نام کاربری ناموجود باید عمومی باشد.');
    }
}
$limitedKey = hash('sha256', "account\0missing_test_user\0" . $_SERVER['REMOTE_ADDR']);
if (!LoginRateLimitRepository::isBlocked($limitedKey)) {
    throw new RuntimeException('محدودیت تلاش ورود باید پس از پنج تلاش فعال شود.');
}
[$blockedStatus] = Auth::attempt('missing_test_user', 'wrong-password');
if ($blockedStatus !== Auth::INVALID) {
    throw new RuntimeException('پیام وضعیت حساب مسدود نباید با پیام ورود نامعتبر تفاوت کند.');
}

CalendarRepository::add('2024-03-23', 'تعطیلی آزمون', 'CI', $adminId);
if (WorkCalendar::isWorkingDay(Clock::fromUtc('2024-03-23 06:30:00'))) {
    throw new RuntimeException('تعطیلی داخلی باید از محاسبه روز کاری حذف شود.');
}
CalendarRepository::remove('2024-03-23');
if (!WorkCalendar::isWorkingDay(Clock::fromUtc('2024-03-23 06:30:00'))) {
    throw new RuntimeException('حذف تعطیلی داخلی باید محاسبه روز کاری را به حالت قبل برگرداند.');
}

$failedMigrationDir = sys_get_temp_dir() . '/royalcrm-failed-migration-' . bin2hex(random_bytes(4));
if (!mkdir($failedMigrationDir, 0777, true)) {
    throw new RuntimeException('ساخت پوشه مهاجرت آزمایشی ممکن نشد.');
}
file_put_contents(
    $failedMigrationDir . '/003_test_failure.sql',
    "CREATE TABLE migration_rollback_probe (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB;\nINVALID SQL;\n"
);
try {
    $rolledBack = false;
    try {
        Migrator::run($pdo, $failedMigrationDir);
    } catch (RuntimeException $e) {
        $rolledBack = str_contains($e->getMessage(), 'بازگردانی شد');
    }
    $probe = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'migration_rollback_probe'"
    )->fetchColumn();
    $adminAfterRollback = Database::one('SELECT display_name FROM users WHERE id = ?', [$adminId]);
    if (!$rolledBack || (int) $probe !== 0 || ($adminAfterRollback['display_name'] ?? null) !== 'مدیر آزمون') {
        throw new RuntimeException('پس از شکست مهاجرت باید ساختار و داده‌های پایگاه داده کامل بازگردانی شوند.');
    }
    $backup = Migrator::lastBackup();
    if ($backup === null) {
        throw new RuntimeException('مسیر پشتیبان پیش از مهاجرت ثبت نشد.');
    }
    @unlink(ROOT_PATH . '/' . $backup);
} finally {
    @unlink($failedMigrationDir . '/003_test_failure.sql');
    @rmdir($failedMigrationDir);
}

fwrite(STDOUT, "آزمون‌های یکپارچگی MySQL موفق بودند.\n");
