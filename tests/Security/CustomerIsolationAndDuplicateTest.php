<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Repositories\UserRepository;
use Tests\DatabaseTestCase;

final class CustomerIsolationAndDuplicateTest extends DatabaseTestCase
{
    private function createUser(string $username, string $roleSlug, string $fullName): int
    {
        return (new UserRepository($this->db))->create([
            'role_id' => $this->roleId($roleSlug),
            'full_name' => $fullName,
            'username' => $username,
            'password_hash' => password_hash('Pass1234!', PASSWORD_DEFAULT),
        ]);
    }

    private function bootAs(int $userId, ?string $sharedRoot = null): array
    {
        $root = $sharedRoot ?? $this->createTempDir('cust_sec_');
        if (!is_dir($root . '/storage/config')) {
            mkdir($root . '/storage/config', 0755, true);
        }
        if (!is_dir($root . '/storage/cache/ratelimit')) {
            mkdir($root . '/storage/cache/ratelimit', 0755, true);
        }
        if (!is_file($root . '/storage/config/app.php')) {
            $key = Crypto::generateKey();
            file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
            file_put_contents($root . '/storage/config/installed.lock', 'locked');
        }

        $session = Session::inMemory(['_auth_user_id' => $userId]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        return [$app, $app->make(Csrf::class)->token(), $session, $root];
    }

    public function testValidationAndIranianRulesAndForgedAssignee(): void
    {
        $repA = $this->createUser('repa_v', 'sales_rep', 'فروشنده الف');
        $repB = $this->createUser('repb_v', 'sales_rep', 'فروشنده ب');
        [$appA, $tokA] = $this->bootAs($repA);

        // Missing company_name for organization -> 422
        $badOrg = $appA->handle(new Request('POST', '/customers', post: [
            '_token' => $tokA,
            'customer_type' => 'organization',
            'full_name' => 'رابط',
            'channel' => 'b2b',
            'phone' => '09121111111',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $badOrg->status());

        // Invalid Iranian National ID -> 422
        $badNid = $appA->handle(new Request('POST', '/customers', post: [
            '_token' => $tokA,
            'customer_type' => 'individual',
            'full_name' => 'رضا',
            'channel' => 'in_person',
            'phone' => '09121111111',
            'national_id' => '1234567890',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $badNid->status());

        // Invalid Jalali non-leap birth date 1404/12/30 -> 422
        $badDate = $appA->handle(new Request('POST', '/customers', post: [
            '_token' => $tokA,
            'customer_type' => 'individual',
            'full_name' => 'رضا',
            'channel' => 'in_person',
            'phone' => '09121111111',
            'birth_date_jalali' => '1404/12/30',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $badDate->status());

        // Valid creation with Persian digits and forged assigned_to = repB -> forced to repA!
        $ok = $appA->handle(new Request('POST', '/customers', post: [
            '_token' => $tokA,
            'customer_type' => 'individual',
            'full_name' => 'سارا كريمي',
            'channel' => 'online',
            'phone' => '۰۹۱۲-۳۴۵-۶۷۸۹',
            'national_id' => '۰۰۱۲۳۴۵۶۷۸',
            'birth_date_jalali' => '۱۳۷۰/۰۵/۱۲',
            'postal_code' => '۸۱۴۶۵۱۱۱۱۱',
            'assigned_to' => (string) $repB,
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        // 0012345678 check: 0*10+0*9+1*8+2*7+3*6+4*5+5*4+6*3+7*2 = 0+0+8+14+18+20+20+18+14 = 112; 112%11=2; 11-2=9 -> use 0012345679
        $this->assertSame(422, $ok->status());

        $ok2 = $appA->handle(new Request('POST', '/customers', post: [
            '_token' => $tokA,
            'customer_type' => 'individual',
            'full_name' => 'سارا كريمي',
            'channel' => 'online',
            'phone' => '۰۹۱۲-۳۴۵-۶۷۸۹',
            'national_id' => '۰۰۱۲۳۴۵۶۷۹',
            'birth_date_jalali' => '۱۳۷۰/۰۵/۱۲',
            'postal_code' => '۸۱۴۶۵۱۱۱۱۱',
            'assigned_to' => (string) $repB,
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(201, $ok2->status());
        $data = json_decode($ok2->body(), true)['data'];
        $this->assertSame($repA, (int) $data['assigned_to']);
        $this->assertSame('09123456789', $data['phone_normalized']);
        $this->assertSame('0012345679', $data['national_id']);
        $this->assertSame('1991-08-03', $data['birth_date']);
        $this->assertSame('سارا کریمی', $data['full_name']);
    }

    public function testStrictRowIsolationAndPrivacySafeDeduplicationAndRateLimit(): void
    {
        $mgr = $this->createUser('mgr_c', 'sales_manager', 'مدیر فروش');
        $repA = $this->createUser('repa_c', 'sales_rep', 'زهرا احمدی مخفی');
        $repB = $this->createUser('repb_c', 'sales_rep', 'حسین حسینی');

        $sharedRoot = $this->createTempDir('cust_shared_');
        [$appA, $tokA] = $this->bootAs($repA, $sharedRoot);
        [$appB, $tokB, $sessB] = $this->bootAs($repB, $sharedRoot);
        [$appMgr] = $this->bootAs($mgr, $sharedRoot);

        // Rep A creates Customer 1
        $r1 = $appA->handle(new Request('POST', '/customers', post: [
            '_token' => $tokA,
            'customer_type' => 'individual',
            'full_name' => 'مشتری فوق محرمانه الف',
            'channel' => 'in_person',
            'phone' => '09131112233',
            'national_id' => '0012345679',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(201, $r1->status());
        $c1Id = (int) json_decode($r1->body(), true)['data']['id'];

        // Rep B creates Customer 2
        $r2 = $appB->handle(new Request('POST', '/customers', post: [
            '_token' => $tokB,
            'customer_type' => 'individual',
            'full_name' => 'مشتری ب',
            'channel' => 'online',
            'phone' => '09139998877',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(201, $r2->status());
        $c2Id = (int) json_decode($r2->body(), true)['data']['id'];

        // Rep A list & search show ONLY Customer 1
        $listA = $appA->handle(new Request('GET', '/customers'));
        $this->assertSame(200, $listA->status());
        $this->assertStringContains('مشتری فوق محرمانه الف', $listA->body());
        $this->assertStringNotContains('مشتری ب', $listA->body());

        $searchB = $appB->handle(new Request('GET', '/api/v1/customers/search', query: ['q' => 'مشتری']));
        $this->assertSame(200, $searchB->status());
        $this->assertTrue($sessB->isReleased());
        $this->assertCount(1, json_decode($searchB->body(), true)['data']['items']);
        $this->assertStringNotContains('محرمانه', $searchB->body());

        // Rep B cannot edit or update Customer 1 (404), nor delete own Customer 2 (403)
        $this->assertSame(404, $appB->handle(new Request('GET', "/customers/{$c1Id}/edit", server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(404, $appB->handle(new Request('POST', "/customers/{$c1Id}", post: [
            '_token' => $tokB,
            'customer_type' => 'individual',
            'full_name' => 'هک شد',
            'channel' => 'in_person',
            'phone' => '09131112233',
        ], server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame('مشتری فوق محرمانه الف', $this->db->fetchColumn('SELECT full_name FROM customers WHERE id = ?', [$c1Id]));
        $this->assertSame(403, $appB->handle(new Request('POST', "/customers/{$c2Id}/delete", post: ['_token' => $tokB], server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // Rep B tries registering Customer 1's phone with +98 format -> rejected with ZERO leak!
        $dupPhone = $appB->handle(new Request('POST', '/customers', post: [
            '_token' => $tokB,
            'customer_type' => 'individual',
            'full_name' => 'تست تکراری',
            'channel' => 'in_person',
            'phone' => '+98 913 111 2233',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $dupPhone->status());
        $this->assertStringNotContains('محرمانه', $dupPhone->body());
        $this->assertStringNotContains('زهرا احمدی مخفی', $dupPhone->body());
        $this->assertStringNotContains('09131112233', $dupPhone->body());

        // Rep B tries registering Customer 1's national ID -> rejected with ZERO leak!
        $dupNid = $appB->handle(new Request('POST', '/customers', post: [
            '_token' => $tokB,
            'customer_type' => 'individual',
            'full_name' => 'تست کدملی',
            'channel' => 'in_person',
            'phone' => '09150001122',
            'national_id' => '0012345679',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $dupNid->status());
        $this->assertStringNotContains('محرمانه', $dupNid->body());
        $this->assertStringNotContains('زهرا احمدی مخفی', $dupNid->body());

        // Live check-duplicate for Rep B returns ONLY {"exists": true}
        $chkB = $appB->handle(new Request('GET', '/api/v1/customers/check-duplicate', query: ['phone' => '۰۹۱۳۱۱۱۲۲۳۳'], server: ['REMOTE_ADDR' => '10.9.9.1']));
        $this->assertSame(200, $chkB->status());
        $chkData = json_decode($chkB->body(), true)['data'];
        $this->assertSame(['exists' => true], $chkData);

        // Manager sees both customers and gets helpful duplicate details
        $listMgr = $appMgr->handle(new Request('GET', '/customers'));
        $this->assertStringContains('مشتری فوق محرمانه الف', $listMgr->body());
        $this->assertStringContains('مشتری ب', $listMgr->body());

        $chkMgr = $appMgr->handle(new Request('GET', '/api/v1/customers/check-duplicate', query: ['phone' => '09131112233']));
        $chkMgrData = json_decode($chkMgr->body(), true)['data'];
        $this->assertTrue($chkMgrData['exists']);
        $this->assertSame('مشتری فوق محرمانه الف', $chkMgrData['full_name']);

        // Updating Customer 1 keeping its own phone/NID does NOT trigger false duplicate
        $updSelf = $appA->handle(new Request('POST', "/customers/{$c1Id}", post: [
            '_token' => $tokA,
            'customer_type' => 'individual',
            'full_name' => 'مشتری فوق محرمانه الف',
            'channel' => 'online',
            'phone' => '09131112233',
            'national_id' => '0012345679',
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(200, $updSelf->status());

        // Rate limit on check-duplicate blocks 31st request from same user+IP (1 already used above)
        for ($i = 0; $i < 29; $i++) {
            $r = $appB->handle(new Request('GET', '/api/v1/customers/check-duplicate', query: ['phone' => '09150000000'], server: ['REMOTE_ADDR' => '10.9.9.1']));
            $this->assertSame(200, $r->status());
        }
        $r31 = $appB->handle(new Request('GET', '/api/v1/customers/check-duplicate', query: ['phone' => '09150000000'], server: ['REMOTE_ADDR' => '10.9.9.1']));
        $this->assertSame(429, $r31->status());
    }
}
