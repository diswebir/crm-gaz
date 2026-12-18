<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class SettingRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, array{setting_value:?string, is_encrypted:int}> */
    public function all(): array
    {
        $rows = $this->db->fetchAll('SELECT setting_key, setting_value, is_encrypted FROM settings');
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['setting_key']] = [
                'setting_value' => $row['setting_value'] !== null ? (string) $row['setting_value'] : null,
                'is_encrypted' => (int) $row['is_encrypted'],
            ];
        }
        return $map;
    }

    /** @return array{setting_value:?string, is_encrypted:int}|null */
    public function get(string $key): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT setting_value, is_encrypted FROM settings WHERE setting_key = ? LIMIT 1',
            [$key]
        );
        if ($row === null) {
            return null;
        }
        return [
            'setting_value' => $row['setting_value'] !== null ? (string) $row['setting_value'] : null,
            'is_encrypted' => (int) $row['is_encrypted'],
        ];
    }

    public function set(string $key, ?string $value, bool $isEncrypted = false): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $enc = $isEncrypted ? 1 : 0;

        $exists = $this->db->fetchColumn(
            'SELECT 1 FROM settings WHERE setting_key = ? LIMIT 1',
            [$key]
        );

        if ($exists !== false) {
            $this->db->execute(
                'UPDATE settings SET setting_value = ?, is_encrypted = ?, updated_at = ? WHERE setting_key = ?',
                [$value, $enc, $now, $key]
            );
            return;
        }

        $this->db->execute(
            'INSERT INTO settings (setting_key, setting_value, is_encrypted, updated_at) VALUES (?, ?, ?, ?)',
            [$key, $value, $enc, $now]
        );
    }

    /** @param array<int, array{key:string, value:?string, encrypted:bool}> $items */
    public function setMany(array $items): void
    {
        foreach ($items as $item) {
            $this->set($item['key'], $item['value'], $item['encrypted']);
        }
    }
}
