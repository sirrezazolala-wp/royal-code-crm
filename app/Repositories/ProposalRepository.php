<?php

declare(strict_types=1);

namespace RoyalCrm\Repositories;

use RoyalCrm\Core\Database;
use RoyalCrm\Support\Clock;

final class ProposalRepository
{
    /** @return array<string, mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM proposals WHERE id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public static function forLead(int $leadId): array
    {
        return Database::select(
            'SELECT p.*, (SELECT MAX(v.version_no) FROM proposal_versions v WHERE v.proposal_id = p.id) AS latest_version'
            . ' FROM proposals p WHERE p.lead_id = ? ORDER BY p.id DESC',
            [$leadId]
        );
    }

    /** @return array<string, mixed>|null پیشنهاد پیش‌نویس یا ارسال‌شده */
    public static function openForLead(int $leadId): ?array
    {
        return Database::one(
            "SELECT * FROM proposals WHERE lead_id = ? AND status IN ('draft', 'sent') ORDER BY id DESC LIMIT 1",
            [$leadId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function acceptedForLead(int $leadId): ?array
    {
        return Database::one(
            "SELECT p.*, v.proposal_id AS accepted_version_proposal_id, v.issued_at AS accepted_version_issued_at"
            . ' FROM proposals p LEFT JOIN proposal_versions v'
            . ' ON v.id = p.accepted_version_id AND v.proposal_id = p.id'
            . " WHERE p.lead_id = ? AND p.status = 'accepted' ORDER BY p.id DESC LIMIT 1",
            [$leadId]
        );
    }

    public static function insert(int $leadId, int $userId): int
    {
        $now = Clock::nowUtc();
        return Database::insertRow('proposals', [
            'lead_id' => $leadId,
            'status' => 'draft',
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function setStatus(int $id, string $status, ?string $decidedAt, ?int $acceptedVersionId = null): void
    {
        Database::execute(
            'UPDATE proposals SET status = ?, decided_at = ?, accepted_version_id = ?, updated_at = ? WHERE id = ?',
            [$status, $decidedAt, $acceptedVersionId, Clock::nowUtc(), $id]
        );
    }

    /** @return list<array<string, mixed>> نسخه‌ها، جدیدترین اول */
    public static function versions(int $proposalId): array
    {
        return Database::select(
            'SELECT * FROM proposal_versions WHERE proposal_id = ? ORDER BY version_no DESC',
            [$proposalId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function latestVersion(int $proposalId): ?array
    {
        return Database::one(
            'SELECT * FROM proposal_versions WHERE proposal_id = ? ORDER BY version_no DESC LIMIT 1',
            [$proposalId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function version(int $proposalId, int $versionNo): ?array
    {
        return Database::one(
            'SELECT * FROM proposal_versions WHERE proposal_id = ? AND version_no = ?',
            [$proposalId, $versionNo]
        );
    }

    /** @param array<string, mixed> $snapshot */
    public static function insertVersion(int $proposalId, int $versionNo, array $snapshot, int $userId): int
    {
        return Database::insertRow('proposal_versions', $snapshot + [
            'proposal_id' => $proposalId,
            'version_no' => $versionNo,
            'created_by' => $userId,
            'created_at' => Clock::nowUtc(),
        ]);
    }

    /** @param array<string, mixed> $snapshot ستون‌ها فقط از کد می‌آیند. */
    public static function updateVersion(int $versionId, array $snapshot): void
    {
        $sets = implode(', ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($snapshot)));
        Database::execute(
            'UPDATE proposal_versions SET ' . $sets . ' WHERE id = ?',
            [...array_values($snapshot), $versionId]
        );
    }

    public static function markIssued(int $versionId, string $issuedAt, string $validUntil): void
    {
        Database::execute(
            'UPDATE proposal_versions SET issued_at = ?, valid_until = ? WHERE id = ?',
            [$issuedAt, $validUntil, $versionId]
        );
    }
}
