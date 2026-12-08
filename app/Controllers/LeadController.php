<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Core\Session;
use RoyalCrm\Domain\PackageCatalog;
use RoyalCrm\Domain\Stages;
use RoyalCrm\Repositories\InteractionRepository;
use RoyalCrm\Repositories\LeadRepository;
use RoyalCrm\Repositories\ProposalRepository;
use RoyalCrm\Repositories\UserRepository;
use RoyalCrm\Services\LeadService;
use RoyalCrm\Services\ProposalService;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\ValidationException;

final class LeadController extends Controller
{
    public function index(): void
    {
        $preset = query('preset');
        if (!array_key_exists($preset, LeadRepository::PRESETS)) {
            $preset = 'active';
        }
        $stage = (int) query('stage');
        $owner = (int) query('owner');
        $filters = [
            'q' => mb_substr(trim(query('q')), 0, 100),
            'stage' => in_array($stage, Stages::ids(), true) ? $stage : null,
            'owner' => $owner > 0 ? $owner : null,
            'archived' => query('archived') === '1',
            'preset' => $preset,
        ];

        $this->view('leads/index', [
            'filters' => $filters,
            'result' => LeadRepository::search($filters, (int) query('page')),
            'owners' => UserRepository::activeUsers(),
        ]);
    }

    public function createForm(): void
    {
        $this->form('create', null, ['owner_id' => (string) $this->userId()], [], []);
    }

    public function store(): void
    {
        try {
            $result = LeadService::create($_POST, $this->userId(), post('confirm_duplicate') === '1');
        } catch (ValidationException $e) {
            $this->form('create', null, $_POST, $e->errors, []);
            return;
        }
        if (isset($result['duplicates'])) {
            $this->form('create', null, $_POST, [], $result['duplicates']);
            return;
        }
        $this->success('پرونده ثبت شد.');
        redirect('/leads/' . $result['id']);
    }

    public function show(int $id): void
    {
        $lead = LeadService::requireLead($id);
        $overdue = in_array((int) $lead['stage'], Stages::activeIds(), true)
            && $lead['next_action_due_at'] !== null
            && Clock::fromUtc((string) $lead['next_action_due_at']) < Clock::now();

        $this->view('leads/show', [
            'lead' => $lead,
            'overdue' => $overdue,
            'needs' => LeadRepository::needs($id) ?? [],
            'checks' => LeadRepository::checkCodes($id),
            'checkEvents' => LeadRepository::checkEvents($id),
            'consentEvents' => LeadRepository::consentEvents($id),
            'interactions' => InteractionRepository::forLead($id),
            'proposals' => ProposalRepository::forLead($id),
            'packages' => PackageCatalog::all(),
            'canPropose' => ProposalService::canCreate($lead),
        ]);
    }

    public function editForm(int $id): void
    {
        $lead = LeadService::requireLead($id);
        $this->form('edit', $lead, $this->leadFormValues($lead), [], []);
    }

    public function update(int $id): void
    {
        try {
            $duplicates = LeadService::update($id, $_POST, $this->userId());
        } catch (ValidationException $e) {
            $this->form('edit', LeadService::requireLead($id), $_POST, $e->errors, []);
            return;
        }
        if ($duplicates !== []) {
            Session::flash('warning', 'شماره موبایل یا پیج اینستاگرام این پرونده در پرونده دیگری هم ثبت شده است. پرونده‌ها ادغام نشدند.');
        }
        $this->success('اطلاعات پرونده ذخیره شد.');
        redirect('/leads/' . $id);
    }

    public function archive(int $id): void
    {
        LeadService::setArchived($id, true, $this->userId());
        $this->success('پرونده بایگانی شد.');
        redirect('/leads/' . $id);
    }

    public function restore(int $id): void
    {
        LeadService::setArchived($id, false, $this->userId());
        $this->success('پرونده از بایگانی خارج شد.');
        redirect('/leads/' . $id);
    }

    public function changeStage(int $id): void
    {
        try {
            LeadService::changeStage($id, $_POST, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/leads/' . $id);
        }
        $this->success('وضعیت پرونده تغییر کرد.');
        redirect('/leads/' . $id);
    }

    public function reopen(int $id): void
    {
        try {
            LeadService::reopen($id, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/leads/' . $id);
        }
        $this->success('پرونده بازگشایی شد.');
        redirect('/leads/' . $id);
    }

    public function startProject(int $id): void
    {
        try {
            LeadService::startProject($id, $_POST, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/leads/' . $id);
        }
        $this->success('پروژه شروع شد و مشتری ثبت شد.');
        redirect('/leads/' . $id);
    }

    public function toggleCheck(int $id): void
    {
        try {
            LeadService::setStartCheck($id, post('code'), post('checked') === '1', $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/leads/' . $id);
        }
        redirect('/leads/' . $id);
    }

    public function saveNeeds(int $id): void
    {
        try {
            LeadService::saveNeeds($id, $_POST, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/leads/' . $id);
        }
        $this->success('نیازسنجی ذخیره شد.');
        redirect('/leads/' . $id);
    }

    public function addInteraction(int $id): void
    {
        try {
            LeadService::addInteraction($id, $_POST, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/leads/' . $id . '#interactions');
        }
        $this->success('تعامل ثبت شد.');
        redirect('/leads/' . $id . '#interactions');
    }

    /**
     * @param array<string, mixed>|null $lead
     * @param array<string, mixed> $form
     * @param array<string, string> $errors
     * @param list<array<string, mixed>> $duplicates
     */
    private function form(string $mode, ?array $lead, array $form, array $errors, array $duplicates): void
    {
        $this->view('leads/form', [
            'mode' => $mode,
            'lead' => $lead,
            'form' => $form,
            'errors' => $errors,
            'duplicates' => $duplicates,
            'owners' => UserRepository::activeUsers(),
        ]);
    }

    /**
     * @param array<string, mixed> $lead
     * @return array<string, string>
     */
    private function leadFormValues(array $lead): array
    {
        $form = [];
        foreach (['full_name', 'business_name', 'mobile', 'instagram_handle', 'website_url', 'source', 'preferred_channel', 'preferred_time'] as $key) {
            $form[$key] = (string) ($lead[$key] ?? '');
        }
        $form['consent_status'] = (string) ($lead['consent_status'] ?? (($lead['consent_contact'] ?? null) === null
            ? 'unknown'
            : ((int) $lead['consent_contact'] === 1 ? 'granted' : 'denied')));
        $form['consent_channel'] = (string) ($lead['consent_channel'] ?? '');
        $form['consent_note'] = (string) ($lead['consent_note'] ?? '');
        $form['requested_at'] = Clock::toTehranInput($lead['requested_at']);
        $form['consultation_at'] = Clock::toTehranInput($lead['consultation_at']);
        $form['owner_id'] = (string) ($lead['owner_id'] ?? '');
        return $form;
    }
}
