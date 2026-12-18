<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Concurrency-safe locked sequential invoice numbering per (doc_type, jalali_year).
 */
final class InvoiceSequenceRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function nextNumber(string $docType, int $jalaliYear, string $prefix): string
    {
        $cleanPrefix = strtoupper(trim($prefix));
        if (preg_match('/^[A-Z0-9-]{1,10}$/', $cleanPrefix) !== 1) {
            $cleanPrefix = $docType === 'proforma' ? 'PRF' : 'INV';
        }

        return $this->db->writeTransaction(function () use ($docType, $jalaliYear, $cleanPrefix): string {
            $insertIgnore = $this->db->insertIgnoreKeyword();
            $this->db->execute(
                "{$insertIgnore} INTO invoice_sequences (doc_type, jalali_year, last_number) VALUES (?, ?, 0)",
                [$docType, $jalaliYear]
            );

            $lock = $this->db->forUpdateClause();
            $current = (int) $this->db->fetchColumn(
                "SELECT last_number FROM invoice_sequences WHERE doc_type = ? AND jalali_year = ?{$lock}",
                [$docType, $jalaliYear]
            );
            $next = $current + 1;

            $this->db->execute(
                'UPDATE invoice_sequences SET last_number = ? WHERE doc_type = ? AND jalali_year = ?',
                [$next, $docType, $jalaliYear]
            );

            return sprintf('%s-%04d-%05d', $cleanPrefix, $jalaliYear, $next);
        });
    }
}
