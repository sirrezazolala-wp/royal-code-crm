<?php

declare(strict_types=1);

namespace RoyalCrm\Repositories;

use RoyalCrm\Core\Database;
use RoyalCrm\Support\Clock;

final class InteractionRepository
{
    /** @param array<string, mixed> $row */
    public static function insert(array $row): int
    {
        $row['created_at'] = Clock::nowUtc();
        return Database::insertRow('interactions', $row);
    }

    /** @return list<array<string, mixed>> به ترتیب زمانی */
    public static function forLead(int $leadId): array
    {
        return Database::select(
            'SELECT i.*, u.display_name AS user_name FROM interactions i'
            . ' LEFT JOIN users u ON u.id = i.user_id'
            . ' WHERE i.lead_id = ? ORDER BY i.occurred_at ASC, i.id ASC',
            [$leadId]
        );
    }

    /** تعداد تعامل‌های یک نوع و نتیجه از زمان داده‌شده (UTC). */
    public static function countSince(int $leadId, string $type, string $outcome, string $sinceUtc): int
    {
        $row = Database::one(
            'SELECT COUNT(*) AS c FROM interactions WHERE lead_id = ? AND type = ? AND outcome = ? AND occurred_at >= ?',
            [$leadId, $type, $outcome, $sinceUtc]
        );
        return (int) ($row['c'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    public static function recent(int $limit): array
    {
        return Database::select(
            'SELECT i.id, i.lead_id, i.type, i.outcome, i.result, i.occurred_at, l.full_name, l.business_name'
            . ' FROM interactions i JOIN leads l ON l.id = i.lead_id'
            . ' ORDER BY i.occurred_at DESC, i.id DESC LIMIT ' . max(1, $limit)
        );
    }
}
