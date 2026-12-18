<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class OrganizationRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findProfile(int $customerId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM organization_profiles WHERE customer_id = ? LIMIT 1', [$customerId]);
    }

    /** @param array<string, mixed> $data */
    public function upsertProfile(int $customerId, array $data): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $existing = $this->findProfile($customerId);
        if ($existing === null) {
            $this->db->execute(
                'INSERT INTO organization_profiles (customer_id, national_org_id, economic_code, registration_number, credit_limit, custom_discount_percent, website, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $customerId,
                    ($data['national_org_id'] ?? '') ?: null,
                    ($data['economic_code'] ?? '') ?: null,
                    ($data['registration_number'] ?? '') ?: null,
                    (int) ($data['credit_limit'] ?? 0),
                    number_format((float) ($data['custom_discount_percent'] ?? 0), 2, '.', ''),
                    ($data['website'] ?? '') ?: null,
                    ($data['notes'] ?? '') ?: null,
                    $now,
                    $now,
                ]
            );
            return;
        }
        $this->db->execute(
            'UPDATE organization_profiles SET national_org_id = ?, economic_code = ?, registration_number = ?, credit_limit = ?, custom_discount_percent = ?, website = ?, notes = ?, updated_at = ? WHERE customer_id = ?',
            [
                ($data['national_org_id'] ?? '') ?: null,
                ($data['economic_code'] ?? '') ?: null,
                ($data['registration_number'] ?? '') ?: null,
                (int) ($data['credit_limit'] ?? 0),
                number_format((float) ($data['custom_discount_percent'] ?? 0), 2, '.', ''),
                ($data['website'] ?? '') ?: null,
                ($data['notes'] ?? '') ?: null,
                $now,
                $customerId,
            ]
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function listContacts(int $customerId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM organization_contacts WHERE customer_id = ? ORDER BY is_primary DESC, id ASC',
            [$customerId]
        );
    }

    /** @param array<string, mixed> $data */
    public function addContact(int $customerId, array $data): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $isPrimary = !empty($data['is_primary']) ? 1 : 0;
        if ($isPrimary === 1) {
            $this->db->execute('UPDATE organization_contacts SET is_primary = 0 WHERE customer_id = ?', [$customerId]);
        }
        $this->db->execute(
            'INSERT INTO organization_contacts (customer_id, full_name, job_title, phone, email, is_primary, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $customerId,
                $data['full_name'],
                ($data['job_title'] ?? '') ?: null,
                $data['phone'],
                ($data['email'] ?? '') ?: null,
                $isPrimary,
                $now,
                $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    public function deleteContact(int $customerId, int $contactId): bool
    {
        return $this->db->execute(
            'DELETE FROM organization_contacts WHERE id = ? AND customer_id = ?',
            [$contactId, $customerId]
        ) > 0;
    }
}
