<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Domain\PackageCatalog;
use RoyalCrm\Repositories\LeadRepository;
use RoyalCrm\Repositories\ProposalRepository;
use RoyalCrm\Services\LeadService;
use RoyalCrm\Services\ProposalService;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\NotFoundException;
use RoyalCrm\Support\ValidationException;

final class ProposalController extends Controller
{
    public function createForm(int $id): void
    {
        $lead = LeadService::requireLead($id);
        try {
            ProposalService::assertCanCreate($lead);
        } catch (ValidationException $e) {
            $this->failBack($e, '/leads/' . $id);
        }
        $needs = LeadRepository::needs($id);
        $this->renderForm('create', $lead, ['package_code' => (string) ($needs['suggested_package_code'] ?? '')], [], null);
    }

    public function store(int $id): void
    {
        try {
            $proposalId = ProposalService::create($id, $_POST, $this->userId());
        } catch (ValidationException $e) {
            $this->renderForm('create', LeadService::requireLead($id), $_POST, $e->errors, null);
            return;
        }
        $this->success('پیش‌نویس پیشنهاد ساخته شد.');
        redirect('/proposals/' . $proposalId);
    }

    public function show(int $id): void
    {
        $proposal = ProposalService::requireProposal($id);
        $versions = ProposalRepository::versions($id);
        $latest = $versions[0] ?? null;

        $this->view('proposals/show', [
            'proposal' => $proposal,
            'lead' => LeadService::requireLead((int) $proposal['lead_id']),
            'versions' => $versions,
            'latest' => $latest,
            'expired' => $latest !== null && $latest['valid_until'] !== null
                && Clock::fromUtc((string) $latest['valid_until']) < Clock::now(),
        ]);
    }

    public function editForm(int $id): void
    {
        $proposal = ProposalService::requireProposal($id);
        $latest = ProposalRepository::latestVersion($id);
        if ($latest === null) {
            throw new NotFoundException('نسخه‌ای برای این پیشنهاد وجود ندارد.');
        }
        $form = [];
        foreach (['package_code', 'problem_summary', 'goals', 'package_reason', 'internal_note'] as $key) {
            $form[$key] = (string) ($latest[$key] ?? '');
        }
        $this->renderForm('edit', LeadService::requireLead((int) $proposal['lead_id']), $form, [], $proposal);
    }

    public function update(int $id): void
    {
        $proposal = ProposalService::requireProposal($id);
        try {
            ProposalService::saveVersion($id, $_POST, $this->userId());
        } catch (ValidationException $e) {
            $this->renderForm('edit', LeadService::requireLead((int) $proposal['lead_id']), $_POST, $e->errors, $proposal);
            return;
        }
        $this->success('پیشنهاد ذخیره شد.');
        redirect('/proposals/' . $id);
    }

    public function send(int $id): void
    {
        try {
            ProposalService::send($id, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/proposals/' . $id);
        }
        $this->success('ارسال پیشنهاد ثبت شد.');
        redirect('/proposals/' . $id);
    }

    public function accept(int $id): void
    {
        try {
            ProposalService::accept($id, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/proposals/' . $id);
        }
        $this->success('پذیرش مشتری ثبت شد.');
        redirect('/proposals/' . $id);
    }

    public function reject(int $id): void
    {
        try {
            ProposalService::reject($id, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/proposals/' . $id);
        }
        $this->success('رد پیشنهاد ثبت شد.');
        redirect('/proposals/' . $id);
    }

    /** نسخه‌ای از پیشنهاد برای چاپ یا ذخیره PDF از مرورگر. اطلاعات داخلی در آن نمی‌آید. */
    public function print(int $id): void
    {
        $proposal = ProposalService::requireProposal($id);
        $number = (int) query('version');
        $version = $number > 0
            ? ProposalRepository::version($id, $number)
            : ProposalRepository::latestVersion($id);
        if ($version === null) {
            throw new NotFoundException('نسخه یافت نشد.');
        }
        $this->view('proposals/print', [
            'proposal' => $proposal,
            'version' => $version,
            'expired' => $version['valid_until'] !== null && Clock::fromUtc((string) $version['valid_until']) < Clock::now(),
        ], 'plain');
    }

    /**
     * @param array<string, mixed> $lead
     * @param array<string, mixed> $form
     * @param array<string, string> $errors
     * @param array<string, mixed>|null $proposal
     */
    private function renderForm(string $mode, array $lead, array $form, array $errors, ?array $proposal): void
    {
        $this->view('proposals/form', [
            'mode' => $mode,
            'lead' => $lead,
            'form' => $form,
            'errors' => $errors,
            'proposal' => $proposal,
            'packages' => PackageCatalog::all(),
        ]);
    }
}
