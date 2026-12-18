<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\ProductService;
use Tests\DatabaseTestCase;

final class InvoicePrintAndPdfTest extends DatabaseTestCase
{
    private function createActor(string $username, string $roleSlug, string $fullName): array
    {
        $users = new UserRepository($this->db);
        $roles = new RoleRepository($this->db);
        $roleId = $this->roleId($roleSlug);
        $id = $users->create([
            'role_id' => $roleId,
            'full_name' => $fullName,
            'username' => $username,
            'password_hash' => password_hash('Pass1234!', PASSWORD_DEFAULT),
        ]);
        $u = $users->findById($id);
        $u['permissions'] = $roles->permissionsForRole($roleId);
        return $u;
    }

    private function bootAs(int $userId, string $root): \App\Core\App
    {
        $session = Session::inMemory(['_auth_user_id' => $userId]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        return $app;
    }

    public function testMoneyToWords(): void
    {
        $this->assertStringContains('صفر', Money::toWords(0, 'IRT'));
        $this->assertStringContains('تومان', Money::toWords(1250000, 'IRT'));
        $this->assertStringContains('ریال', Money::toWords(500000, 'IRR'));
        $this->assertStringContains('یک میلیون', Money::toWords(1250000, 'IRT'));
        $this->assertStringContains('دویست', Money::toWords(1250000, 'IRT'));
    }

    public function testPrintViewsPdfGenerationAndRbac(): void
    {
        $root = $this->createTempDir('pdf_test_');
        mkdir($root . '/storage/config', 0755, true);
        mkdir($root . '/storage/cache/mpdf', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $admin = $this->createActor('adm_pdf', 'super_admin', 'مدیرکل');
        $repA = $this->createActor('repa_pdf', 'sales_rep', 'فروشنده الف');
        $repB = $this->createActor('repb_pdf', 'sales_rep', 'فروشنده ب');
        $appAdm = $this->bootAs((int) $admin['id'], $root);
        $appA = $this->bootAs((int) $repA['id'], $root);
        $appB = $this->bootAs((int) $repB['id'], $root);

        $p = $appAdm->make(ProductService::class)->create($admin, ['sku' => 'PDF-1', 'name' => 'گز لقمه پسته ۴۲٪', 'price_retail' => 450000, 'stock_qty' => 25]);
        $c = $appAdm->make(CustomerService::class)->create($repA, ['customer_type' => 'organization', 'full_name' => 'رضا نادری', 'company_name' => 'شرکت تست', 'channel' => 'b2b', 'phone' => '09127770001']);
        $inv = $appAdm->make(InvoiceService::class)->create($repA, [
            'customer_id' => $c['id'],
            'doc_type' => 'invoice',
            'channel' => 'b2b',
            'items' => [['product_id' => $p['id'], 'quantity' => 2]],
            'tax_percent' => '10',
            'notes' => 'تحویل فوری در <script>alert(1)</script> اصفهان',
        ]);
        $iid = (int) $inv['id'];

        // A4 HTML print (escaped!)
        $a4 = $appA->handle(new Request('GET', "/invoices/{$iid}/print", query: ['format' => 'a4']));
        $this->assertSame(200, $a4->status());
        $this->assertStringContains('گز لقمه پسته ۴۲٪', $a4->body());
        $this->assertStringNotContains('<script>alert(1)</script>', $a4->body());
        $this->assertStringContains('A4 portrait', $a4->body());

        // Thermal 58mm HTML print
        $th = $appA->handle(new Request('GET', "/invoices/{$iid}/print", query: ['format' => 'thermal', 'width' => '58']));
        $this->assertSame(200, $th->status());
        $this->assertStringContains('sheet-thermal w58', $th->body());
        $this->assertStringContains('58mm auto', $th->body());

        // A4 PDF (real %PDF- bytes, attachment header)
        $pdfA4 = $appA->handle(new Request('GET', "/invoices/{$iid}/pdf", query: ['format' => 'a4', 'download' => '1']));
        $this->assertSame(200, $pdfA4->status());
        $this->assertTrue(str_starts_with($pdfA4->body(), '%PDF-'), 'A4 PDF must start with %PDF-');
        $this->assertTrue(strlen($pdfA4->body()) > 5000, 'A4 PDF should be non-trivial');
        $headers = $pdfA4->headers();
        $this->assertSame('application/pdf', $headers['Content-Type'] ?? '');
        $this->assertStringContains('attachment', $headers['Content-Disposition'] ?? '');

        // Thermal PDF
        $pdfTh = $appA->handle(new Request('GET', "/invoices/{$iid}/pdf", query: ['format' => 'thermal', 'width' => '80']));
        $this->assertSame(200, $pdfTh->status());
        $this->assertTrue(str_starts_with($pdfTh->body(), '%PDF-'), 'Thermal PDF must start with %PDF-');

        // RBAC: Rep B cannot print or download Rep A's invoice (404)
        $this->assertSame(404, $appB->handle(new Request('GET', "/invoices/{$iid}/print"))->status());
        $this->assertSame(404, $appB->handle(new Request('GET', "/invoices/{$iid}/pdf"))->status());
    }
}
