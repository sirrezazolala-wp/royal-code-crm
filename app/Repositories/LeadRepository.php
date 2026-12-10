<?php

declare(strict_types=1);

namespace RoyalCrm\Repositories;

use DateTimeImmutable;
use RoyalCrm\Core\Database;
use RoyalCrm\Domain\Stages;
use RoyalCrm\Support\Clock;
use RoyalCrm\Support\Persian;

final class LeadRepository
{
    public const PER_PAGE = 30;

    public const PRESETS = [
        'active' => 'همه پرونده‌های فعال',
        'new' => 'درخواست‌های جدید',
        'consult_today' => 'مشاوره‌های امروز',
        'followup_today' => 'پیگیری‌های امروز',
        'overdue' => 'پیگیری‌های عقب‌افتاده',
        'pending_proposal' => 'پیشنهادهای در انتظار تصمیم',
        'ready_contract' => 'آماده قرارداد',
        'work_due' => 'اقدام‌های امروز و عقب‌افتاده',
        'ready_proposal' => 'آمادهٔ پیشنهاد',
        'awaiting_prepayment' => 'در انتظار پیش‌پرداخت',
    ];

    /** ستون‌هایی که از طریق update تغییر می‌کنند. */
    private const EDITABLE = [
        'full_name', 'business_name', 'mobile', 'instagram_handle', 'instagram_url', 'website_url',
        'source', 'preferred_channel', 'preferred_time', 'consent_contact', 'consent_status', 'consent_channel',
        'consent_note', 'consent_recorded_at', 'consent_recorded_by', 'requested_at', 'owner_id',
        'stage', 'stage_changed_at', 'next_action', 'next_action_due_at', 'next_action_source', 'next_action_external', 'consultation_at',
        'project_started_at', 'archived_at',
    ];

    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT l.*, u.display_name AS owner_name FROM leads l LEFT JOIN users u ON u.id = l.owner_id WHERE l.id = ?',
            [$id]
        );
    }

    /** @param array<string, mixed> $data */
    public static function insert(array $data): int
    {
        $data['created_at'] = Clock::nowUtc();
        $data['updated_at'] = $data['created_at'];
        return Database::insertRow('leads', $data);
    }

    /**
     * @param array<string, mixed> $data فقط ستون‌های EDITABLE پذیرفته می‌شوند.
     */
    public static function update(int $id, array $data): void
    {
        $sets = [];
        $params = [];
        foreach ($data as $column => $value) {
            if (!in_array($column, self::EDITABLE, true)) {
                throw new \InvalidArgumentException('ستون غیرمجاز: ' . $column);
            }
            $sets[] = $column . ' = ?';
            $params[] = $value;
        }
        $sets[] = 'updated_at = ?';
        $params[] = Clock::nowUtc();
        $params[] = $id;
        Database::execute('UPDATE leads SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    /**
     * @param array{q: string, stage: ?int, owner: ?int, archived: bool, preset: string} $f
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function search(
        array $f,
        int $page,
        ?DateTimeImmutable $now = null,
        int $perPage = self::PER_PAGE
    ): array {
        $now ??= Clock::now();
        $perPage = max(1, min(self::PER_PAGE, $perPage));
        $nowUtc = Clock::toUtc($now);
        [$dayStart, $dayEnd] = Clock::tehranDayBounds($now);
        $active = implode(',', Stages::activeIds());

        $where = [$f['archived'] ? 'l.archived_at IS NOT NULL' : 'l.archived_at IS NULL'];
        $params = [];

        switch ($f['preset']) {
            case 'active':
                $where[] = "l.stage IN ($active)";
                break;
            case 'new':
                $where[] = 'l.stage = ?';
                $params[] = Stages::NEW_REQUEST;
                break;
            case 'consult_today':
                $where[] = "l.stage IN ($active) AND l.consultation_at >= ? AND l.consultation_at < ?";
                array_push($params, $dayStart, $dayEnd);
                break;
            case 'followup_today':
                $where[] = "l.stage IN ($active) AND l.next_action_due_at >= ? AND l.next_action_due_at < ?";
                array_push($params, $dayStart, $dayEnd);
                break;
            case 'overdue':
                $where[] = "l.stage IN ($active) AND l.next_action_due_at < ?";
                $params[] = $nowUtc;
                break;
            case 'work_due':
                // اقدام بیرونی فقط با رضایت؛ بررسی داخلی همچنان در صف می‌ماند.
                $where[] = "l.stage IN ($active) AND l.next_action_due_at < ?"
                    . " AND l.next_action IS NOT NULL AND l.next_action <> ''"
                    . " AND (l.next_action_external = 0 OR l.consent_status = 'granted')";
                $params[] = $dayEnd;
                break;
            case 'ready_proposal':
                $where[] = 'l.stage = ?';
                $params[] = Stages::READY_FOR_PROPOSAL;
                break;
            case 'awaiting_prepayment':
                $where[] = 'l.stage = ?';
                $params[] = Stages::AWAITING_PREPAYMENT;
                break;
            case 'pending_proposal':
                $where[] = 'l.stage = ?';
                $params[] = Stages::PROPOSAL_SENT;
                break;
            case 'ready_contract':
                $where[] = 'l.stage = ?';
                $params[] = Stages::READY_FOR_CONTRACT;
                break;
        }
        if ($f['stage'] !== null) {
            $where[] = 'l.stage = ?';
            $params[] = $f['stage'];
        }
        if ($f['owner'] !== null) {
            $where[] = 'l.owner_id = ?';
            $params[] = $f['owner'];
        }
        $q = trim($f['q']);
        if ($q !== '') {
            $like = '%' . addcslashes(Persian::toEnglishDigits($q), '%_\\') . '%';
            $where[] = '(l.full_name LIKE ? OR l.business_name LIKE ? OR l.mobile LIKE ? OR l.instagram_handle LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        $countRow = Database::one("SELECT COUNT(*) AS c FROM leads l WHERE $whereSql", $params);
        $total = (int) ($countRow['c'] ?? 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $order = $f['preset'] === 'awaiting_prepayment'
            ? 'l.stage_changed_at, l.id'
            : '(l.next_action_due_at IS NULL), l.next_action_due_at, l.id DESC';
        $rows = Database::select(
            'SELECT l.id, l.full_name, l.business_name, l.mobile, l.stage, l.next_action, l.next_action_due_at,'
            . ' l.consent_status, l.next_action_external, l.stage_changed_at,'
            . ' l.consultation_at, l.archived_at, u.display_name AS owner_name'
            . ' FROM leads l LEFT JOIN users u ON u.id = l.owner_id'
            . " WHERE $whereSql"
            . " ORDER BY $order LIMIT $perPage OFFSET $offset",
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array<string, array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}> */
    public static function workbench(DateTimeImmutable $now): array
    {
        $queues = [];
        foreach (['work_due', 'ready_proposal', 'awaiting_prepayment'] as $preset) {
            $queues[$preset] = self::search(
                ['q' => '', 'stage' => null, 'owner' => null, 'archived' => false, 'preset' => $preset],
                1,
                $now,
                5
            );
        }
        return $queues;
    }

    /** @return list<array<string, mixed>> */
    public static function findDuplicates(?string $mobile, ?string $handle, ?int $exceptId = null): array
    {
        if ($mobile === null && $handle === null) {
            return [];
        }
        $sql = 'SELECT id, full_name, business_name, mobile, instagram_handle, archived_at FROM leads'
            . ' WHERE ((? IS NOT NULL AND mobile = ?) OR (? IS NOT NULL AND instagram_handle = ?))';
        $params = [$mobile, $mobile, $handle, $handle];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return Database::select($sql . ' ORDER BY id LIMIT 10', $params);
    }

    /** @return array<string, mixed>|null */
    public static function needs(int $leadId): ?array
    {
        return Database::one('SELECT * FROM lead_needs WHERE lead_id = ?', [$leadId]);
    }

    /** @param array<string, mixed> $values */
    public static function saveNeeds(int $leadId, array $values, int $userId): void
    {
        $values['updated_by'] = $userId;
        $values['updated_at'] = Clock::nowUtc();
        $columns = array_keys($values);
        $updates = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', $columns));
        Database::execute(
            sprintf(
                'INSERT INTO lead_needs (lead_id, %s) VALUES (?, %s) ON DUPLICATE KEY UPDATE %s',
                implode(', ', $columns),
                implode(', ', array_fill(0, count($columns), '?')),
                $updates
            ),
            [$leadId, ...array_values($values), ...array_values($values)]
        );
    }

    /** @return list<string> */
    public static function checkCodes(int $leadId): array
    {
        $rows = Database::select('SELECT check_code FROM project_start_checks WHERE lead_id = ?', [$leadId]);
        return array_map(static fn (array $row): string => (string) $row['check_code'], $rows);
    }

    public static function addCheck(int $leadId, string $code, int $userId): void
    {
        Database::execute(
            'INSERT INTO project_start_checks (lead_id, check_code, confirmed_by, confirmed_at)'
            . ' VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE lead_id = lead_id',
            [$leadId, $code, $userId, Clock::nowUtc()]
        );
    }

    public static function removeCheck(int $leadId, string $code): void
    {
        Database::execute(
            'DELETE FROM project_start_checks WHERE lead_id = ? AND check_code = ?',
            [$leadId, $code]
        );
    }

    /** @return array<string, mixed>|null */
    public static function check(int $leadId, string $code): ?array
    {
        return Database::one(
            'SELECT confirmed_by, confirmed_at FROM project_start_checks WHERE lead_id = ? AND check_code = ?',
            [$leadId, $code]
        );
    }

    public static function recordCheckEvent(int $leadId, string $code, bool $confirmed, int $userId, string $at, ?string $note = null): void
    {
        Database::insertRow('project_start_check_events', [
            'lead_id' => $leadId,
            'check_code' => $code,
            'is_confirmed' => $confirmed ? 1 : 0,
            'actor_id' => $userId,
            'note' => $note,
            'occurred_at' => $at,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public static function checkEvents(int $leadId): array
    {
        return Database::select(
            'SELECT e.*, u.display_name AS actor_name FROM project_start_check_events e'
            . ' LEFT JOIN users u ON u.id = e.actor_id WHERE e.lead_id = ? ORDER BY e.occurred_at DESC, e.id DESC',
            [$leadId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function consentEvents(int $leadId): array
    {
        return Database::select(
            'SELECT e.*, u.display_name AS actor_name FROM lead_consent_events e'
            . ' LEFT JOIN users u ON u.id = e.recorded_by WHERE e.lead_id = ? ORDER BY e.recorded_at DESC, e.id DESC',
            [$leadId]
        );
    }

    public static function recordConsentEvent(
        int $leadId,
        string $status,
        ?string $channel,
        ?string $note,
        int $userId,
        string $at
    ): void {
        Database::insertRow('lead_consent_events', [
            'lead_id' => $leadId,
            'consent_status' => $status,
            'consent_channel' => $channel,
            'note' => $note,
            'recorded_by' => $userId,
            'recorded_at' => $at,
        ]);
    }

    /** @return array<string, int> */
    public static function dashboardCounts(): array
    {
        $now = Clock::now();
        $nowUtc = Clock::toUtc($now);
        [$start, $end] = Clock::tehranDayBounds($now);
        $active = implode(',', Stages::activeIds());

        $row = Database::one(
            "SELECT
                SUM(stage IN ($active)) AS active_count,
                SUM(stage = ?) AS new_requests,
                SUM(stage IN ($active) AND consultation_at >= ? AND consultation_at < ?) AS consult_today,
                SUM(stage IN ($active) AND next_action_due_at >= ? AND next_action_due_at < ?) AS followup_today,
                SUM(stage IN ($active) AND next_action_due_at < ?) AS overdue,
                SUM(stage = ?) AS pending_proposal,
                SUM(stage = ?) AS ready_contract
             FROM leads
             WHERE archived_at IS NULL",
            [
                Stages::NEW_REQUEST,
                $start, $end,
                $start, $end,
                $nowUtc,
                Stages::PROPOSAL_SENT,
                Stages::READY_FOR_CONTRACT,
            ]
        );
        return array_map(static fn (mixed $value): int => (int) $value, $row ?? []);
    }

    /** @return list<array<string, mixed>> */
    public static function exportRows(): array
    {
        return Database::select(
            'SELECT l.*, u.display_name AS owner_name FROM leads l LEFT JOIN users u ON u.id = l.owner_id ORDER BY l.id'
        );
    }
}
