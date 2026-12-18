<?php

declare(strict_types=1);

namespace Tests\Integration;

use Database\Seeds\DefaultSeeder;
use PDOException;
use Tests\DatabaseTestCase;

final class MigratorAndSeederTest extends DatabaseTestCase
{
    public function testAllTablesExistAndMigratorIsIdempotent(): void
    {
        $tables = $this->listTables($this->db);
        $expected = [
            'announcement_reads',
            'announcements',
            'audit_logs',
            'bot_logs',
            'checks',
            'customer_followups',
            'customer_notes',
            'customer_tag_links',
            'customer_tags',
            'customers',
            'installment_plans',
            'installments',
            'inventory_movements',
            'invoice_items',
            'invoice_sequences',
            'invoices',
            'jobs',
            'loyalty_tiers',
            'organization_contacts',
            'organization_profiles',
            'permissions',
            'product_batches',
            'products',
            'role_permissions',
            'roles',
            'schema_migrations',
            'settings',
            'shipping_methods',
            'users',
        ];
        sort($expected);
        $this->assertSame($expected, $tables);
        $this->assertCount(29, $tables);

        // Second migration run applies nothing
        $newlyApplied = $this->migrateDatabase($this->db);
        $this->assertSame([], $newlyApplied);
    }

    public function testDefaultSeederIsIdempotentAndEnforcesRoleMatrix(): void
    {
        // Re-run seeder
        (new DefaultSeeder($this->db))->seed();

        $this->assertSame(3, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM roles'));
        $this->assertSame(5, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM shipping_methods'));
        $this->assertSame(28, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM permissions'));
        $this->assertSame(4, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM loyalty_tiers'));
        $this->assertSame(4, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM customer_tags'));

        $permsFor = function (string $roleSlug): array {
            $rows = $this->db->fetchAll(
                'SELECT p.slug FROM permissions p
                 INNER JOIN role_permissions rp ON rp.permission_id = p.id
                 INNER JOIN roles r ON r.id = rp.role_id
                 WHERE r.slug = ?
                 ORDER BY p.slug',
                [$roleSlug]
            );
            return array_column($rows, 'slug');
        };

        $rep = $permsFor('sales_rep');
        $this->assertContains('customers.view_own', $rep);
        $this->assertContains('invoices.create', $rep);
        $this->assertContains('products.view', $rep);
        $this->assertFalse(in_array('customers.view_all', $rep, true));
        $this->assertFalse(in_array('staff.manage', $rep, true));
        $this->assertFalse(in_array('settings.manage', $rep, true));
        $this->assertFalse(in_array('invoices.cancel_own', $rep, true));
        $this->assertFalse(in_array('invoices.cancel_all', $rep, true));
        $this->assertFalse(in_array('products.manage', $rep, true));

        $mgr = $permsFor('sales_manager');
        $this->assertContains('customers.view_all', $mgr);
        $this->assertContains('customers.transfer', $mgr);
        $this->assertContains('staff.manage', $mgr);
        $this->assertFalse(in_array('settings.manage', $mgr, true));
        $this->assertFalse(in_array('staff.delete', $mgr, true));
        $this->assertFalse(in_array('backups.manage', $mgr, true));

        $admin = $permsFor('super_admin');
        $this->assertCount(28, $admin);
    }

    public function testForeignKeyIntegrityRejectsOrphanCustomer(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->assertThrows(PDOException::class, function () use ($now): void {
            $this->db->execute(
                'INSERT INTO customers (customer_type, full_name, channel, phone, phone_normalized, assigned_to, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                ['individual', 'یتیم', 'in_person', '09120000000', '09120000000', 999999, $now, $now]
            );
        });
    }
}
