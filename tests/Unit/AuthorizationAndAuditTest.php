<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Policies\AuthorizationService;
use App\Policies\CustomerPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\StaffPolicy;
use App\Repositories\AuditLogRepository;
use App\Services\AuditLogger;
use ReflectionClass;
use Tests\DatabaseTestCase;

final class AuthorizationAndAuditTest extends DatabaseTestCase
{
    public function testScopesAndCustomerInvoicePolicies(): void
    {
        $authz = new AuthorizationService();
        $custPolicy = new CustomerPolicy($authz);
        $invPolicy = new InvoicePolicy($authz);
        $staffPolicy = new StaffPolicy($authz);

        $admin = [
            'id' => 1,
            'role_slug' => 'super_admin',
            'hierarchy_level' => 100,
            'permissions' => ['customers.view_all', 'customers.edit_all', 'customers.delete', 'invoices.view_all', 'invoices.create', 'invoices.edit_all', 'invoices.cancel_all', 'staff.manage', 'staff.delete'],
        ];
        $manager = [
            'id' => 2,
            'role_slug' => 'sales_manager',
            'hierarchy_level' => 50,
            'permissions' => ['customers.view_all', 'customers.edit_all', 'customers.delete', 'invoices.view_all', 'invoices.create', 'invoices.edit_all', 'invoices.cancel_all', 'staff.manage'],
        ];
        $repA = [
            'id' => 3,
            'role_slug' => 'sales_rep',
            'hierarchy_level' => 10,
            'permissions' => ['customers.view_own', 'customers.edit_own', 'invoices.view_own', 'invoices.create', 'invoices.edit_own'],
        ];

        $this->assertNull($authz->customerScope($admin));
        $this->assertNull($authz->customerScope($manager));
        $this->assertSame(3, $authz->customerScope($repA));
        $this->assertSame(3, $authz->invoiceScope($repA));

        $custA = ['id' => 10, 'assigned_to' => 3];
        $custB = ['id' => 11, 'assigned_to' => 4];

        $this->assertTrue($custPolicy->canView($repA, $custA));
        $this->assertTrue($custPolicy->canEdit($repA, $custA));
        $this->assertTrue($custPolicy->canCreateInvoiceFor($repA, $custA));
        $this->assertFalse($custPolicy->canView($repA, $custB));
        $this->assertFalse($custPolicy->canEdit($repA, $custB));
        $this->assertFalse($custPolicy->canCreateInvoiceFor($repA, $custB));
        $this->assertFalse($custPolicy->canDelete($repA));
        $this->assertTrue($custPolicy->canView($manager, $custB));

        $invA = ['id' => 100, 'customer_id' => 10, 'salesperson_id' => 3];
        $invB = ['id' => 101, 'customer_id' => 11, 'salesperson_id' => 4];
        $this->assertTrue($invPolicy->canView($repA, $invA));
        $this->assertFalse($invPolicy->canView($repA, $invB));
        $this->assertFalse($invPolicy->canEdit($repA, $invB));
        $this->assertFalse($invPolicy->canCancel($repA, $invA));
        $this->assertTrue($invPolicy->canCancel($manager, $invB));

        // Staff hierarchy rules
        $this->assertFalse($staffPolicy->canManageTarget($manager, $admin));
        $this->assertFalse($staffPolicy->canAssignRole($manager, ['hierarchy_level' => 100]));
        $this->assertFalse($staffPolicy->canAssignRole($manager, ['hierarchy_level' => 50]));
        $this->assertTrue($staffPolicy->canManageTarget($manager, $repA));
        $this->assertTrue($staffPolicy->canAssignRole($manager, ['hierarchy_level' => 10]));
        $this->assertFalse($staffPolicy->canDelete($manager, $repA));
        $this->assertFalse($staffPolicy->canDelete($admin, $admin));
        $this->assertFalse($staffPolicy->canToggleActive($admin, $admin));
        $this->assertTrue($staffPolicy->canDelete($admin, $repA));
    }

    public function testAuditLoggerIsAppendOnlyAndRedactsSecrets(): void
    {
        $ref = new ReflectionClass(AuditLogRepository::class);
        $this->assertFalse($ref->hasMethod('update'));
        $this->assertFalse($ref->hasMethod('delete'));

        $repo = new AuditLogRepository($this->db);
        $logger = new AuditLogger($repo);
        $id = $logger->log(
            null,
            'test.event',
            'setting',
            1,
            ['password' => 'old-secret', 'token' => 'tok1', 'name' => 'ok'],
            ['password_hash' => 'hash', 'nested' => ['api_key' => 'k1', 'app_key' => 'ak', 'val' => 5]]
        );
        $this->assertGreaterThan(0, $id);

        $rows = $repo->list(['action' => 'test.event']);
        $this->assertCount(1, $rows);
        $this->assertStringNotContains('old-secret', (string) $rows[0]['old_values']);
        $this->assertStringNotContains('tok1', (string) $rows[0]['old_values']);
        $this->assertStringNotContains('k1', (string) $rows[0]['new_values']);
        $this->assertStringContains('[REDACTED]', (string) $rows[0]['old_values']);
        $this->assertStringContains('ok', (string) $rows[0]['old_values']);
    }
}
