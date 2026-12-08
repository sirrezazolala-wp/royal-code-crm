<?php

declare(strict_types=1);

namespace RoyalCrm\Services;

use RoyalCrm\Core\Database;
use RoyalCrm\Domain\PackageCatalog;
use RoyalCrm\Domain\Stages;
use RoyalCrm\Repositories\InteractionRepository;
use RoyalCrm\Repositories\ProposalRepository;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\NotFoundException;
use RoyalCrm\Support\Persian;
use RoyalCrm\Support\Validator;
use RoyalCrm\Support\ValidationException;

/**
 * پیشنهاد همکاری. هر نسخه عکس فوری قیمت و تعهدات است؛ نسخه صادرشده تغییر نمی‌کند
 * و اصلاح آن نسخه جدید می‌سازد.
 */
final class ProposalService
{
    public const VALIDITY_DAYS = 7;

    /** مراحلی که پیشنهاد در آن‌ها ساخته یا ارسال می‌شود. */
    private const DRAFTABLE_STAGES = [
        Stages::CONSULTATION,
        Stages::NEEDS_INFO,
        Stages::READY_FOR_PROPOSAL,
        Stages::PROPOSAL_SENT,
        Stages::READY_FOR_CONTRACT,
    ];

    private const EDITABLE_STATUSES = ['draft', 'sent'];

    public static function requireProposal(int $id): array
    {
        $proposal = ProposalRepository::find($id);
        if ($proposal === null) {
            throw new NotFoundException('پیشنهاد یافت نشد.');
        }
        return $proposal;
    }

    /**
     * @param array<string, mixed> $in
     */
    /** @param array<string, mixed> $lead */
    public static function canCreate(array $lead): bool
    {
        return $lead['archived_at'] === null && in_array((int) $lead['stage'], self::DRAFTABLE_STAGES, true);
    }

    /** @param array<string, mixed> $lead */
    public static function assertCanCreate(array $lead): void
    {
        LeadService::assertEditable($lead);
        if (!in_array((int) $lead['stage'], self::DRAFTABLE_STAGES, true)) {
            throw new ValidationException(['form' => 'پیشنهاد در این مرحله قابل ایجاد نیست.']);
        }
    }

    /**
     * @param array<string, mixed> $in
     */
    public static function create(int $leadId, array $in, int $userId): int
    {
        return Database::withAdvisoryLock(self::proposalLockName($leadId), 15, static function () use ($leadId, $in, $userId): int {
            $lead = LeadService::requireLead($leadId);
            self::assertCanCreate($lead);
            if (ProposalRepository::openForLead($leadId) !== null) {
                throw new ValidationException(['form' => 'یک پیشنهاد باز برای این پرونده وجود دارد.']);
            }
            if (ProposalRepository::acceptedForLead($leadId) !== null) {
                throw new ValidationException(['form' => 'برای این پرونده پیشنهاد پذیرفته‌شده وجود دارد.']);
            }

            $snapshot = self::snapshot($lead, $in);
            return Database::transaction(static function () use ($leadId, $snapshot, $userId): int {
                $proposalId = ProposalRepository::insert($leadId, $userId);
                ProposalRepository::insertVersion($proposalId, 1, $snapshot, $userId);
                return $proposalId;
            });
        });
    }

    /**
     * ذخیره اصلاح. اگر نسخه فعلی هنوز ارسال نشده، همان نسخه به‌روز می‌شود؛
     * در غیر این صورت نسخه جدید ساخته می‌شود.
     *
     * @param array<string, mixed> $in
     */
    public static function saveVersion(int $proposalId, array $in, int $userId): void
    {
        $initial = self::requireProposal($proposalId);
        Database::withAdvisoryLock(self::proposalLockName((int) $initial['lead_id']), 15, static function () use ($proposalId, $in, $userId): void {
            $proposal = self::requireProposal($proposalId);
            self::assertOpen($proposal);
            $lead = LeadService::requireLead((int) $proposal['lead_id']);
            LeadService::assertEditable($lead);

            $snapshot = self::snapshot($lead, $in);
            $latest = ProposalRepository::latestVersion($proposalId);
            if ($latest === null) {
                throw new NotFoundException('نسخه‌ای برای این پیشنهاد وجود ندارد.');
            }

            Database::transaction(static function () use ($proposalId, $latest, $snapshot, $userId): void {
                if ($latest['issued_at'] === null) {
                    ProposalRepository::updateVersion((int) $latest['id'], $snapshot);
                } else {
                    ProposalRepository::insertVersion($proposalId, (int) $latest['version_no'] + 1, $snapshot, $userId);
                }
            });
        });
    }

    /** ارسال (ثبت ارسال توسط کارشناس)؛ اعتبار قیمت ۷ روز تقویمی از همین لحظه است. */
    public static function send(int $proposalId, int $userId): void
    {
        $initial = self::requireProposal($proposalId);
        Database::withAdvisoryLock(self::proposalLockName((int) $initial['lead_id']), 15, static function () use ($proposalId, $userId): void {
            $proposal = self::requireProposal($proposalId);
            self::assertOpen($proposal);
            $lead = LeadService::requireLead((int) $proposal['lead_id']);
            LeadService::assertEditable($lead);
            if (!in_array((int) $lead['stage'], self::DRAFTABLE_STAGES, true)) {
                throw new ValidationException(['form' => 'ارسال پیشنهاد در این مرحله ممکن نیست.']);
            }

            $latest = ProposalRepository::latestVersion($proposalId);
            if ($latest === null) {
                throw new NotFoundException('نسخه‌ای برای این پیشنهاد وجود ندارد.');
            }
            if ($latest['issued_at'] !== null) {
                throw new ValidationException([
                    'form' => 'این نسخه قبلاً ارسال شده است. برای ارسال دوباره، ابتدا یک نسخه جدید ذخیره کنید.',
                ]);
            }

            $now = Clock::now();
            $nowUtc = Clock::toUtc($now);
            $validUntil = Clock::toUtc($now->modify('+' . self::VALIDITY_DAYS . ' days'));
            $versionLabel = Persian::digits((string) $latest['version_no']);

            Database::transaction(static function () use ($proposalId, $latest, $lead, $nowUtc, $validUntil, $userId, $versionLabel): void {
                ProposalRepository::markIssued((int) $latest['id'], $nowUtc, $validUntil);
                ProposalRepository::setStatus($proposalId, 'sent', null);
                if (!in_array((int) $lead['stage'], [Stages::PROPOSAL_SENT, Stages::READY_FOR_CONTRACT], true)) {
                    LeadService::transitionStage($lead, Stages::PROPOSAL_SENT, $userId);
                }
                if (in_array((int) $lead['stage'], [Stages::PROPOSAL_SENT, Stages::READY_FOR_CONTRACT], true)) {
                    LeadService::refreshCurrentAction($lead);
                }
                self::note((int) $lead['id'], 'ارسال نسخه ' . $versionLabel . ' پیشنهاد همکاری', $userId);
            });
        });
    }

    /** پذیرش مشتری؛ فقط برای نسخه ارسال‌شده و معتبر. */
    public static function accept(int $proposalId, int $userId): void
    {
        $initial = self::requireProposal($proposalId);
        Database::withAdvisoryLock(self::proposalLockName((int) $initial['lead_id']), 15, static function () use ($proposalId, $userId): void {
            $proposal = self::requireProposal($proposalId);
            if ($proposal['status'] !== 'sent') {
                throw new ValidationException(['form' => 'فقط پیشنهاد ارسال‌شده قابل پذیرش است.']);
            }
            $lead = LeadService::requireLead((int) $proposal['lead_id']);
            LeadService::assertEditable($lead);
            if (!in_array((int) $lead['stage'], [Stages::PROPOSAL_SENT, Stages::READY_FOR_CONTRACT], true)) {
                throw new ValidationException(['form' => 'وضعیت پرونده برای ثبت پذیرش مناسب نیست.']);
            }

            $latest = ProposalRepository::latestVersion($proposalId);
            if ($latest === null || $latest['issued_at'] === null) {
                throw new ValidationException(['form' => 'نسخه جدید هنوز ارسال نشده است؛ ابتدا آن را ارسال کنید.']);
            }
            $now = Clock::now();
            if (Clock::fromUtc((string) $latest['valid_until']) < $now) {
                throw new ValidationException([
                    'form' => 'اعتبار این پیشنهاد به پایان رسیده است. برای ادامه، یک نسخه جدید با قیمت روز صادر کنید.',
                ]);
            }

            $nowUtc = Clock::toUtc($now);
            Database::transaction(static function () use ($proposalId, $lead, $nowUtc, $userId, $latest): void {
                ProposalRepository::setStatus($proposalId, 'accepted', $nowUtc, (int) $latest['id']);
                if ((int) $lead['stage'] === Stages::PROPOSAL_SENT) {
                    LeadService::transitionStage($lead, Stages::READY_FOR_CONTRACT, $userId);
                }
                self::note((int) $lead['id'], 'مشتری پیشنهاد را پذیرفت.', $userId);
            });
        });
    }

    /** رد مشتری؛ پرونده به «منصرف‌شده» می‌رود. */
    public static function reject(int $proposalId, int $userId): void
    {
        $initial = self::requireProposal($proposalId);
        Database::withAdvisoryLock(self::proposalLockName((int) $initial['lead_id']), 15, static function () use ($proposalId, $userId): void {
            $proposal = self::requireProposal($proposalId);
            if ($proposal['status'] !== 'sent') {
                throw new ValidationException(['form' => 'فقط پیشنهاد ارسال‌شده قابل رد است.']);
            }
            $lead = LeadService::requireLead((int) $proposal['lead_id']);
            LeadService::assertEditable($lead);
            if (!in_array((int) $lead['stage'], [Stages::PROPOSAL_SENT, Stages::READY_FOR_CONTRACT], true)) {
                throw new ValidationException(['form' => 'وضعیت پرونده برای ثبت رد پیشنهاد مناسب نیست.']);
            }

            $nowUtc = Clock::nowUtc();
            Database::transaction(static function () use ($proposalId, $lead, $nowUtc, $userId): void {
                ProposalRepository::setStatus($proposalId, 'rejected', $nowUtc);
                LeadService::transitionStage($lead, Stages::CANCELLED, $userId, 'مشتری پیشنهاد را نپذیرفت.');
            });
        });
    }

    private static function proposalLockName(int $leadId): string
    {
        return 'royalcrm.proposal.' . $leadId;
    }

    private static function assertOpen(array $proposal): void
    {
        if (!in_array($proposal['status'], self::EDITABLE_STATUSES, true)) {
            throw new ValidationException(['form' => 'این پیشنهاد دیگر قابل ویرایش یا ارسال نیست.']);
        }
    }

    /**
     * عکس فوری نسخه: قیمت و تعهدات از منبع مرکزی و اطلاعات مشتری از پرونده خوانده می‌شود.
     *
     * @param array<string, mixed> $lead
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    private static function snapshot(array $lead, array $in): array
    {
        $v = new Validator();
        $code = $v->enum('package_code', $in['package_code'] ?? null, array_column(PackageCatalog::all(), 'code'), true);
        $problem = $v->multiline('problem_summary', $in['problem_summary'] ?? null, 2000);
        $goals = $v->multiline('goals', $in['goals'] ?? null, 2000);
        $reason = $v->multiline('package_reason', $in['package_reason'] ?? null, 2000);
        $internal = $v->multiline('internal_note', $in['internal_note'] ?? null, 4000);
        $v->check();

        $package = PackageCatalog::find((string) $code)
            ?? throw new ValidationException(['package_code' => 'پکیج انتخابی معتبر نیست.']);

        return [
            'package_code' => $package['code'],
            'package_name' => $package['name'],
            'price_toman' => $package['price_toman'],
            'delivery_working_days' => $package['delivery_working_days'],
            'payment_terms' => PackageCatalog::paymentText($package),
            'inclusions' => implode("\n", $package['inclusions']),
            'exclusions' => implode("\n", $package['exclusions']),
            'dependencies' => implode("\n", $package['dependencies']),
            'customer_name' => $lead['full_name'],
            'business_name' => $lead['business_name'],
            'mobile' => $lead['mobile'],
            'problem_summary' => $problem,
            'goals' => $goals,
            'package_reason' => $reason,
            'internal_note' => $internal,
        ];
    }

    private static function note(int $leadId, string $text, int $userId): void
    {
        InteractionRepository::insert([
            'lead_id' => $leadId,
            'type' => 'note',
            'result' => $text,
            'occurred_at' => Clock::nowUtc(),
            'user_id' => $userId,
        ]);
    }
}
