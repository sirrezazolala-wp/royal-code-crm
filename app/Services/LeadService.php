<?php

declare(strict_types=1);

namespace RoyalCrm\Services;

use RoyalCrm\Core\Database;
use RoyalCrm\Domain\PackageCatalog;
use RoyalCrm\Domain\SalesRules;
use RoyalCrm\Domain\Stages;
use RoyalCrm\Repositories\InteractionRepository;
use RoyalCrm\Repositories\LeadRepository;
use RoyalCrm\Repositories\ProposalRepository;
use RoyalCrm\Repositories\UserRepository;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\NotFoundException;
use RoyalCrm\Support\Validator;
use RoyalCrm\Support\ValidationException;

/**
 * منطق پرونده مشتری: ثبت، ویرایش، تغییر مرحله، تعاملات، بایگانی و شروع پروژه.
 * هر تغییر مرحله در تاریخچه ثبت می‌شود. هیچ پیام یا تماس خودکاری ارسال نمی‌شود.
 */
final class LeadService
{
    public const CHANNELS = [
        'phone' => 'تماس تلفنی',
        'sms' => 'پیامک',
        'whatsapp' => 'واتساپ',
        'instagram' => 'دایرکت اینستاگرام',
        'in_person' => 'حضوری',
    ];

    public const CONSENT_STATUSES = [
        'unknown' => 'نامعلوم',
        'granted' => 'داده شده',
        'denied' => 'رد شده',
        'revoked' => 'پس گرفته شده',
    ];

    public const INTERACTION_TYPES = [
        'call' => 'تماس تلفنی',
        'message' => 'پیام متنی',
        'consultation' => 'جلسه مشاوره',
        'follow_up' => 'پیگیری',
        'note' => 'یادداشت داخلی',
    ];

    /** نتیجه‌های مجاز هر نوع تعامل. یادداشت داخلی نتیجه ندارد. */
    public const OUTCOMES = [
        'call' => ['answered' => 'پاسخ داد', 'no_answer' => 'بی‌پاسخ'],
        'message' => ['replied' => 'پاسخ داد', 'no_reply' => 'بی‌پاسخ'],
        'consultation' => ['attended' => 'حاضر شد', 'no_show' => 'حاضر نشد'],
        'follow_up' => ['responded' => 'پاسخ داد', 'no_response' => 'بی‌پاسخ'],
    ];

    /** چک‌لیست شروع پروژه؛ همه باید تأیید شوند. */
    public const START_CHECKS = [
        'scope_confirmed' => 'تأیید محدوده خدمات',
        'price_validated' => 'اعتبار قیمت و بررسی ظرفیت اجرا',
        'contract_signed' => 'تأیید قرارداد',
        'prepayment_received' => 'وصول پیش‌پرداخت',
        'project_info_received' => 'دریافت اطلاعات ضروری پروژه',
    ];

    public const NEEDS_FIELDS = [
        'business_type', 'orders_estimate', 'order_management', 'payment_methods', 'inventory_management',
        'shipping_methods', 'current_problems', 'launch_goal', 'essential_needs', 'expectations',
        'final_decision_maker', 'future_manager', 'limitations', 'missing_info', 'package_reason',
    ];

    /** تعاملاتی که بدون اقدام بعدی ثبت نمی‌شوند (برای پرونده فعال). */
    private const AUTOMATED_TYPES = ['call', 'message', 'consultation', 'follow_up'];

    private const START_FROM_STAGES = [
        Stages::READY_FOR_CONTRACT,
        Stages::AWAITING_PREPAYMENT,
        Stages::AWAITING_PROJECT_INFO,
    ];

    public static function requireLead(int $leadId): array
    {
        $lead = LeadRepository::find($leadId);
        if ($lead === null) {
            throw new NotFoundException('پرونده یافت نشد.');
        }
        return $lead;
    }

    /** پرونده بایگانی‌شده یا مشتری تبدیل‌شده قابل تغییر مرحله، پیشنهاد و تعامل نیست. */
    public static function assertEditable(array $lead): void
    {
        if ($lead['archived_at'] !== null) {
            throw new ValidationException(['form' => 'این پرونده بایگانی شده است. ابتدا آن را بازیابی کنید.']);
        }
        if ((int) $lead['stage'] === Stages::CONVERTED) {
            throw new ValidationException(['form' => 'این مشتری به پروژه تبدیل شده و پرونده آن قفل است.']);
        }
    }

    /**
     * فیلدهای اصلی پرونده را اعتبارسنجی می‌کند.
     *
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public static function parseBasics(array $in): array
    {
        $v = new Validator();
        [$handle, $instagramUrl] = $v->instagram('instagram_handle', $in['instagram_handle'] ?? null);
        $legacyConsent = $v->consent($in['consent_contact'] ?? null);
        $legacyStatus = $legacyConsent === 1 ? 'granted' : ($legacyConsent === 0 ? 'denied' : 'unknown');
        $consentStatus = $v->enum(
            'consent_status',
            $in['consent_status'] ?? $legacyStatus,
            array_keys(self::CONSENT_STATUSES)
        ) ?? 'unknown';
        $mobile = $v->mobile('mobile', $in['mobile'] ?? null, false);
        if ($mobile === null && $handle === null) {
            $v->fail('mobile', 'شماره موبایل یا پیج اینستاگرام را وارد کنید.');
        }

        $data = [
            'full_name' => $v->line('full_name', $in['full_name'] ?? null, 120, true),
            'business_name' => $v->line('business_name', $in['business_name'] ?? null, 160),
            'mobile' => $mobile,
            'website_url' => $v->url('website_url', $in['website_url'] ?? null),
            'source' => $v->line('source', $in['source'] ?? null, 80),
            'preferred_channel' => $v->enum('preferred_channel', $in['preferred_channel'] ?? null, array_keys(self::CHANNELS)),
            'preferred_time' => $v->line('preferred_time', $in['preferred_time'] ?? null, 120),
            'consent_status' => $consentStatus,
            'consent_contact' => $consentStatus === 'granted' ? 1 : ($consentStatus === 'unknown' ? null : 0),
            'consent_channel' => $v->enum('consent_channel', $in['consent_channel'] ?? null, array_keys(self::CHANNELS)),
            'consent_note' => $v->multiline('consent_note', $in['consent_note'] ?? null, 1000),
            'requested_at' => $v->datetime('requested_at', $in['requested_at'] ?? null),
            'consultation_at' => $v->datetime('consultation_at', $in['consultation_at'] ?? null),
            'owner_id' => $v->int('owner_id', $in['owner_id'] ?? null, 1),
            'instagram_handle' => $handle,
            'instagram_url' => $instagramUrl,
        ];
        $v->check();
        return $data;
    }

    /**
     * ثبت پرونده جدید. اگر موبایل یا پیج تکراری باشد و کاربر تأیید نکرده باشد،
     * فهرست تکراری‌ها برگردانده می‌شود و چیزی ذخیره نمی‌شود.
     *
     * @param array<string, mixed> $in
     * @return array{id?: int, duplicates?: list<array<string, mixed>>}
     */
    public static function create(array $in, int $userId, bool $confirmDuplicate): array
    {
        $data = self::parseBasics($in);
        $data['owner_id'] ??= $userId;
        self::assertOwner($data['owner_id']);

        $duplicates = LeadRepository::findDuplicates($data['mobile'], $data['instagram_handle']);
        if ($duplicates !== [] && !$confirmDuplicate) {
            return ['duplicates' => $duplicates];
        }

        $now = Clock::now();
        $nowUtc = Clock::toUtc($now);
        $data['requested_at'] ??= $nowUtc;
        $consentRecorded = $data['consent_status'] !== 'unknown'
            || $data['consent_channel'] !== null
            || $data['consent_note'] !== null;
        $data['consent_recorded_at'] = $consentRecorded ? $nowUtc : null;
        $data['consent_recorded_by'] = $consentRecorded ? $userId : null;
        $data['created_by'] = $userId;
        $data['stage'] = Stages::NEW_REQUEST;
        $data['stage_changed_at'] = $nowUtc;
        $suggestion = SalesRules::forStage(Stages::NEW_REQUEST, $now, $data);
        $data['next_action'] = $suggestion['action'] ?? null;
        $data['next_action_due_at'] = $suggestion['due'] ?? null;
        $data['next_action_source'] = 'system';
        $data['next_action_external'] = !empty($suggestion['external']) ? 1 : 0;

        return Database::transaction(static function () use ($data, $nowUtc, $userId, $consentRecorded): array {
            $id = LeadRepository::insert($data);
            if ($consentRecorded) {
                LeadRepository::recordConsentEvent(
                    $id,
                    (string) $data['consent_status'],
                    $data['consent_channel'],
                    $data['consent_note'],
                    $userId,
                    $nowUtc
                );
            }
            self::logStatus($id, null, Stages::NEW_REQUEST, $nowUtc, $userId, null);
            return ['id' => $id];
        });
    }

    /**
     * ویرایش اطلاعات پایه. ادغام انجام نمی‌شود؛ پرونده‌های تکراری فقط گزارش می‌شوند.
     *
     * @param array<string, mixed> $in
     * @return list<array<string, mixed>>
     */
    public static function update(int $leadId, array $in, int $userId): array
    {
        $lead = self::requireLead($leadId);
        self::assertEditable($lead);
        $data = self::parseBasics($in);
        self::assertOwner($data['owner_id']);
        if ($data['requested_at'] === null) {
            unset($data['requested_at']);
        }
        if ((int) $lead['stage'] === Stages::CONSULTATION) {
            if ($data['consultation_at'] === null) {
                throw new ValidationException(['consultation_at' => 'در مرحله مشاوره، زمان جلسه لازم است.']);
            }
            $data['next_action_due_at'] = $data['consultation_at'];
        }
        $duplicates = LeadRepository::findDuplicates($data['mobile'], $data['instagram_handle'], $leadId);
        $currentStatus = (string) ($lead['consent_status'] ?? (($lead['consent_contact'] ?? null) === null
            ? 'unknown'
            : ((int) $lead['consent_contact'] === 1 ? 'granted' : 'denied')));
        $consentChanged = $currentStatus !== $data['consent_status']
            || ($lead['consent_channel'] ?? null) !== $data['consent_channel']
            || ($lead['consent_note'] ?? null) !== $data['consent_note'];
        if ($consentChanged) {
            $data['consent_recorded_at'] = Clock::nowUtc();
            $data['consent_recorded_by'] = $userId;
        }
        if (!SalesRules::hasConsent($data) && !empty($lead['next_action_external'])) {
            $updatedLead = array_merge($lead, $data);
            $suggestion = SalesRules::forStage((int) $lead['stage'], Clock::now(), $updatedLead);
            $data['next_action_external'] = 0;
            if ($suggestion !== null) {
                $data['next_action'] = $suggestion['action'];
                $data['next_action_due_at'] = $suggestion['due'];
                $data['next_action_source'] = 'system';
            }
        }
        Database::transaction(static function () use ($leadId, $data, $consentChanged, $userId): void {
            LeadRepository::update($leadId, $data);
            if ($consentChanged) {
                LeadRepository::recordConsentEvent(
                    $leadId,
                    (string) $data['consent_status'],
                    $data['consent_channel'],
                    $data['consent_note'],
                    $userId,
                    (string) $data['consent_recorded_at']
                );
            }
        });
        return $duplicates;
    }

    /** تغییر دستی مرحله. موعد و اقدام دستی بر پیشنهاد سیستم مقدم‌اند. */
    public static function changeStage(int $leadId, array $in, int $userId): void
    {
        $lead = self::requireLead($leadId);
        self::assertEditable($lead);

        $v = new Validator();
        $stage = $v->enum('stage', $in['stage'] ?? null, Stages::ids(), true);
        $action = $v->line('next_action', $in['next_action'] ?? null, 255);
        $due = $v->datetime('next_action_due_at', $in['next_action_due_at'] ?? null);
        $external = $v->enum('next_action_external', $in['next_action_external'] ?? '0', ['0', '1']) === '1';
        $note = $v->multiline('note', $in['note'] ?? null, 1000);
        $v->check();

        $to = (int) $stage;
        $from = (int) $lead['stage'];
        if ($to === $from) {
            throw new ValidationException(['stage' => 'این وضعیت همان وضعیت فعلی پرونده است.']);
        }
        if (Stages::isClosed($from)) {
            throw new ValidationException(['form' => 'پرونده بسته است. برای ادامه، ابتدا آن را بازگشایی کنید.']);
        }
        if ($to === Stages::CONVERTED) {
            throw new ValidationException(['stage' => 'تبدیل به مشتری فقط از طریق «شروع پروژه» انجام می‌شود.']);
        }
        if ($to === Stages::PROPOSAL_SENT) {
            throw new ValidationException(['stage' => 'این وضعیت با «ثبت ارسال پیشنهاد» تنظیم می‌شود.']);
        }
        if ($to === Stages::CONSULTATION && $lead['consultation_at'] === null) {
            throw new ValidationException(['stage' => 'ابتدا زمان جلسه مشاوره را در ویرایش پرونده ثبت کنید.']);
        }
        if ($action !== null && $external && !SalesRules::hasConsent($lead)) {
            throw new ValidationException(['next_action_external' => 'برای اقدام بیرونی، ابتدا رضایت ثبت‌شده مشتری لازم است.']);
        }

        Database::transaction(static function () use ($lead, $to, $userId, $note, $action, $due, $external): void {
            self::transitionStage($lead, $to, $userId, $note, $action, $due, $action === null ? null : $external);
        });
    }

    /**
     * اعمال تغییر مرحله و محاسبه اقدام بعدی. باید داخل تراکنش فراخوانی شود.
     *
     * @param array<string, mixed> $lead
     */
    public static function transitionStage(
        array $lead,
        int $to,
        int $userId,
        ?string $note = null,
        ?string $manualAction = null,
        ?string $manualDue = null,
        ?bool $manualExternal = null
    ): void {
        $now = Clock::now();
        $nowUtc = Clock::toUtc($now);
        $leadId = (int) $lead['id'];
        $from = (int) $lead['stage'];

        $suggestion = SalesRules::forStage($to, $now, $lead);
        $action = $manualAction ?? ($suggestion['action'] ?? null);
        $due = $manualDue ?? ($suggestion['due'] ?? null);
        $external = $manualAction === null
            ? !empty($suggestion['external'])
            : (bool) ($manualExternal ?? false);
        if (!Stages::isActive($to)) {
            $due = null;
        }
        if (Stages::isClosed($to)) {
            $action = null;
        }
        if (Stages::isActive($to) && ($action === null || $due === null)) {
            throw new ValidationException(['form' => 'برای این مرحله، اقدام بعدی و موعد لازم است.']);
        }

        LeadRepository::update($leadId, [
            'stage' => $to,
            'stage_changed_at' => $nowUtc,
            'next_action' => $action,
            'next_action_due_at' => $due,
            'next_action_source' => $manualAction === null ? 'system' : 'manual',
            'next_action_external' => $external ? 1 : 0,
        ]);
        self::logStatus($leadId, $from, $to, $nowUtc, $userId, $note);
    }

    /** محاسبه دوباره موعد مرحله جاری هنگام صدور نسخه جدید پیشنهاد. */
    public static function refreshCurrentAction(array $lead): void
    {
        if (($lead['next_action_source'] ?? 'system') === 'manual') {
            return;
        }
        $suggestion = SalesRules::forStage((int) $lead['stage'], Clock::now(), $lead);
        if ($suggestion === null) {
            return;
        }
        LeadRepository::update((int) $lead['id'], [
            'next_action' => $suggestion['action'],
            'next_action_due_at' => $suggestion['due'],
            'next_action_source' => 'system',
            'next_action_external' => !empty($suggestion['external']) ? 1 : 0,
        ]);
    }

    /** بازگشایی پرونده بسته با ثبت درخواست مجدد مشتری. */
    public static function reopen(int $leadId, int $userId): void
    {
        $lead = self::requireLead($leadId);
        self::assertEditable($lead);
        if (!in_array((int) $lead['stage'], [Stages::NOT_SUITABLE, Stages::CANCELLED, Stages::INACTIVE], true)) {
            throw new ValidationException(['form' => 'فقط پرونده‌های نامتناسب، منصرف‌شده یا غیرفعال بازگشایی می‌شوند.']);
        }

        Database::transaction(static function () use ($lead, $leadId, $userId): void {
            $nowUtc = Clock::nowUtc();
            LeadRepository::update($leadId, ['requested_at' => $nowUtc]);
            $lead['requested_at'] = $nowUtc;
            self::transitionStage($lead, Stages::NEW_REQUEST, $userId, 'بازگشایی با ثبت درخواست مجدد مشتری');
        });
    }

    public static function setArchived(int $leadId, bool $archived, int $userId): void
    {
        $lead = self::requireLead($leadId);
        if ($archived === ($lead['archived_at'] !== null)) {
            return;
        }
        $nowUtc = Clock::nowUtc();
        Database::transaction(static function () use ($leadId, $archived, $nowUtc, $userId): void {
            LeadRepository::update($leadId, ['archived_at' => $archived ? $nowUtc : null]);
            InteractionRepository::insert([
                'lead_id' => $leadId,
                'type' => 'note',
                'result' => $archived ? 'پرونده بایگانی شد.' : 'پرونده از بایگانی خارج شد.',
                'occurred_at' => $nowUtc,
                'user_id' => $userId,
            ]);
        });
    }

    /**
     * ثبت تعامل. برای پرونده فعال، اقدام بعدی از قواعد محاسبه می‌شود یا دستی وارد می‌شود.
     *
     * @param array<string, mixed> $in
     */
    public static function addInteraction(int $leadId, array $in, int $userId): void
    {
        $lead = self::requireLead($leadId);
        self::assertEditable($lead);

        $v = new Validator();
        $type = $v->enum('type', $in['type'] ?? null, array_keys(self::INTERACTION_TYPES), true);
        $outcome = $v->enum('outcome', $in['outcome'] ?? null, array_keys(self::OUTCOMES[$type] ?? []));
        if ($type !== null && isset(self::OUTCOMES[$type]) && $outcome === null) {
            $v->fail('outcome', 'نتیجه این تعامل را انتخاب کنید.');
        }
        $channel = $v->enum('channel', $in['channel'] ?? null, array_keys(self::CHANNELS));
        $result = $v->line('result', $in['result'] ?? null, 255);
        $summary = $v->multiline('summary', $in['summary'] ?? null, 4000);
        $occurred = $v->datetime('occurred_at', $in['occurred_at'] ?? null);
        $nextAction = $v->line('next_action', $in['next_action'] ?? null, 255);
        $nextDue = $v->datetime('next_action_due_at', $in['next_action_due_at'] ?? null);
        $external = $v->enum('next_action_external', $in['next_action_external'] ?? '0', ['0', '1']) === '1';
        if ($nextAction !== null && $external && !SalesRules::hasConsent($lead)) {
            $v->fail('next_action_external', 'برای اقدام بیرونی، ابتدا رضایت ثبت‌شده مشتری لازم است.');
        }
        $v->check();

        $type = (string) $type;
        $now = Clock::now();
        $occurredUtc = $occurred ?? Clock::toUtc($now);

        Database::transaction(static function () use (
            $lead,
            $leadId,
            $type,
            $outcome,
            $channel,
            $result,
            $summary,
            $occurredUtc,
            $nextAction,
            $nextDue,
            $external,
            $userId,
            $now
        ): void {
            $proposalVersionId = null;
            $proposalAttempt = null;
            if ($type === 'follow_up') {
                $proposal = ProposalRepository::openForLead($leadId);
                if ($proposal !== null && $proposal['status'] === 'sent') {
                    $version = ProposalRepository::latestVersion((int) $proposal['id']);
                    if ($version !== null && $version['issued_at'] !== null) {
                        $proposalVersionId = (int) $version['id'];
                        $proposalAttempt = InteractionRepository::countByProposalVersion($proposalVersionId) + 1;
                    }
                }
            }

            InteractionRepository::insert([
                'lead_id' => $leadId,
                'proposal_version_id' => $proposalVersionId,
                'proposal_attempt' => $proposalAttempt,
                'type' => $type,
                'channel' => $channel,
                'outcome' => $outcome,
                'result' => $result,
                'summary' => $summary,
                'next_action' => $nextAction,
                'next_action_due_at' => $nextDue,
                'occurred_at' => $occurredUtc,
                'user_id' => $userId,
            ]);

            if (!Stages::isActive((int) $lead['stage'])) {
                return;
            }

            $count = $proposalVersionId !== null && $outcome !== null
                ? InteractionRepository::countByProposalVersion($proposalVersionId, (string) $outcome)
                : ($outcome !== null
                    ? InteractionRepository::countSince($leadId, $type, $outcome, (string) $lead['stage_changed_at'])
                    : 0);

            if ($type === 'follow_up' && $outcome === 'no_response' && $count >= 2) {
                self::transitionStage($lead, Stages::INACTIVE, $userId, 'دو پیگیری بی‌پاسخ؛ پرونده غیرفعال شد.');
                return;
            }

            $suggestion = SalesRules::afterInteraction($type, $outcome, $now, $lead, $count);
            $action = $nextAction ?? ($suggestion['action'] ?? null);
            $due = $nextDue ?? ($suggestion['due'] ?? null);

            if ($action === null) {
                if (in_array($type, self::AUTOMATED_TYPES, true)) {
                    throw new ValidationException(['next_action' => 'برای این تعامل، اقدام بعدی و موعد آن را وارد کنید.']);
                }
                return;
            }
            if ($due === null) {
                throw new ValidationException(['next_action_due_at' => 'موعد اقدام بعدی را وارد کنید.']);
            }
            $suggestedExternal = $nextAction === null && !empty($suggestion['external']);
            LeadRepository::update($leadId, [
                'next_action' => $action,
                'next_action_due_at' => $due,
                'next_action_source' => $nextAction === null ? 'system' : 'manual',
                'next_action_external' => ($nextAction !== null ? $external : $suggestedExternal) ? 1 : 0,
            ]);
        });
    }

    public static function setStartCheck(int $leadId, string $code, bool $checked, int $userId): void
    {
        $lead = self::requireLead($leadId);
        self::assertEditable($lead);
        if (!isset(self::START_CHECKS[$code])) {
            throw new ValidationException(['form' => 'مورد چک‌لیست نامعتبر است.']);
        }

        Database::withAdvisoryLock('royalcrm.start.' . $leadId, 15, static function () use ($leadId, $code, $checked, $userId): void {
            $current = LeadRepository::check($leadId, $code);
            if (($current !== null) === $checked) {
                return;
            }
            $at = Clock::nowUtc();
            Database::transaction(static function () use ($leadId, $code, $checked, $userId, $at): void {
                if ($checked) {
                    LeadRepository::addCheck($leadId, $code, $userId);
                } else {
                    LeadRepository::removeCheck($leadId, $code);
                }
                LeadRepository::recordCheckEvent($leadId, $code, $checked, $userId, $at);
            });
        });
    }

    /**
     * تبدیل به مشتری. فقط پس از پذیرفته‌شدن پیشنهاد و تأیید همه موارد چک‌لیست.
     *
     * @param array<string, mixed> $in
     */
    public static function startProject(int $leadId, array $in, int $userId): void
    {
        Database::withAdvisoryLock('royalcrm.start.' . $leadId, 15, static function () use ($leadId, $in, $userId): void {
            self::startProjectLocked($leadId, $in, $userId);
        });
    }

    /** @param array<string, mixed> $in */
    private static function startProjectLocked(int $leadId, array $in, int $userId): void
    {
        $lead = self::requireLead($leadId);
        self::assertEditable($lead);
        if (!in_array((int) $lead['stage'], self::START_FROM_STAGES, true)) {
            throw new ValidationException([
                'form' => 'شروع پروژه فقط از مراحل «آماده عقد قرارداد»، «در انتظار پیش‌پرداخت» یا «در انتظار اطلاعات شروع پروژه» ممکن است.',
            ]);
        }

        $v = new Validator();
        $startedAt = $v->datetime('project_started_at', $in['project_started_at'] ?? null);
        $v->check();

        $now = Clock::now();
        $startedAt ??= Clock::toUtc($now);
        if (Clock::fromUtc($startedAt) > $now) {
            throw new ValidationException(['project_started_at' => 'تاریخ شروع پروژه نمی‌تواند در آینده باشد.']);
        }
        $accepted = ProposalRepository::acceptedForLead($leadId);
        if ($accepted === null
            || $accepted['accepted_version_id'] === null
            || (int) ($accepted['accepted_version_proposal_id'] ?? 0) !== (int) $accepted['id']
            || $accepted['accepted_version_issued_at'] === null
            || $accepted['decided_at'] === null
        ) {
            throw new ValidationException(['form' => 'پیشنهاد پذیرفته‌شده با نسخه صادرشده مشخصی ثبت نشده است.']);
        }
        $missing = array_diff(array_keys(self::START_CHECKS), LeadRepository::checkCodes($leadId));
        if ($missing !== []) {
            $labels = array_map(static fn (string $code): string => self::START_CHECKS[$code], $missing);
            throw new ValidationException(['form' => 'این موارد هنوز تأیید نشده‌اند: ' . implode('، ', $labels)]);
        }
        $prepayment = LeadRepository::check($leadId, 'prepayment_received');
        if ($prepayment === null
            || Clock::fromUtc($startedAt) < Clock::fromUtc((string) $accepted['decided_at'])
            || Clock::fromUtc($startedAt) < Clock::fromUtc((string) $prepayment['confirmed_at'])
        ) {
            throw new ValidationException(['project_started_at' => 'تاریخ شروع باید پس از پذیرش پیشنهاد و تأیید وصول پیش‌پرداخت باشد.']);
        }

        Database::transaction(static function () use ($lead, $leadId, $startedAt, $userId): void {
            LeadRepository::update($leadId, ['project_started_at' => $startedAt]);
            $lead['project_started_at'] = $startedAt;
            self::transitionStage($lead, Stages::CONVERTED, $userId, 'شروع واقعی پروژه: ' . fmt_date($startedAt));
        });
    }

    /** @param array<string, mixed> $in */
    public static function saveNeeds(int $leadId, array $in, int $userId): void
    {
        $lead = self::requireLead($leadId);
        self::assertEditable($lead);

        $v = new Validator();
        $values = [];
        foreach (self::NEEDS_FIELDS as $field) {
            $values[$field] = $field === 'orders_estimate'
                ? $v->line($field, $in[$field] ?? null, 255)
                : $v->multiline($field, $in[$field] ?? null, 2000);
        }
        $values['budget_toman'] = $v->int('budget_toman', $in['budget_toman'] ?? null, 0, 999999999999);
        $values['suggested_package_code'] = $v->enum(
            'suggested_package_code',
            $in['suggested_package_code'] ?? null,
            array_column(PackageCatalog::all(), 'code')
        );
        $v->check();

        LeadRepository::saveNeeds($leadId, $values, $userId);
    }

    private static function assertOwner(?int $ownerId): void
    {
        if ($ownerId === null) {
            throw new ValidationException(['owner_id' => 'مسئول پرونده را انتخاب کنید.']);
        }
        $user = UserRepository::findById($ownerId);
        if ($user === null || (int) $user['is_active'] !== 1) {
            throw new ValidationException(['owner_id' => 'مسئول انتخاب‌شده فعال نیست.']);
        }
    }

    private static function logStatus(
        int $leadId,
        ?int $from,
        int $to,
        string $occurredUtc,
        int $userId,
        ?string $note
    ): void {
        $result = $from === null
            ? 'ثبت درخواست: ' . Stages::label($to)
            : 'تغییر وضعیت از «' . Stages::label($from) . '» به «' . Stages::label($to) . '»';
        InteractionRepository::insert([
            'lead_id' => $leadId,
            'type' => 'status_change',
            'result' => $result,
            'summary' => $note,
            'occurred_at' => $occurredUtc,
            'from_stage' => $from,
            'to_stage' => $to,
            'user_id' => $userId,
        ]);
    }
}
