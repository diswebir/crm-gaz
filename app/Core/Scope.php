<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Row-level data isolation. sales_rep sees only rows they own; manager/admin see all.
 * Every query on customers/invoices MUST embed the fragment returned here
 * (e.g. "SELECT ... FROM customers c WHERE " . $cond[0] . " AND ...").
 * Fragments are self-contained boolean SQL expressions (never prefixed with AND/OR).
 */
final class Scope
{
    public static function isRestricted(): bool
    {
        $user = Auth::user();
        return $user !== null && ($user['role'] ?? '') === 'sales_rep';
    }

    /** @return array{0:string,1:array<int,int>} [whereExpression, bindParams] */
    public static function customer(string $alias = ''): array
    {
        $a = $alias !== '' ? $alias . '.' : '';
        if (self::isRestricted()) {
            return [$a . 'assigned_to = ?', [(int)Auth::id()]];
        }
        return ['1=1', []];
    }

    /** @return array{0:string,1:array<int,int>} */
    public static function invoice(string $alias = ''): array
    {
        $a = $alias !== '' ? $alias . '.' : '';
        if (self::isRestricted()) {
            return [$a . 'salesperson_id = ?', [(int)Auth::id()]];
        }
        return ['1=1', []];
    }
}
