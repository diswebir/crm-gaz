<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\Upload;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\SettingService;
use Tests\DatabaseTestCase;

final class ShippingSettingsProfileTest extends DatabaseTestCase
{
    private function createUser(string $username, string $roleSlug, string $password = 'Pass1234!'): int
    {
        return (new UserRepository($this->db))->create([
            'role_id' => $this->roleId($roleSlug),
            'full_name' => 'نام ' . $username,
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    private function bootAs(int $userId, bool $allowFakeUpload = false): array
    {
        $root = $this->createTempDir('ssp_');
        mkdir($root . '/storage/config', 0755, true);
        mkdir($root . '/storage/uploads/branding', 0755, true);
        $key = Crypto::generateKey();
        file_put_contents($root . '/storage/config/app.php', "<?php return ['app' => ['key' => '{$key}'], 'db' => ['driver' => 'sqlite', 'database' => ':memory:']];");
        file_put_contents($root . '/storage/config/installed.lock', 'locked');

        $session = Session::inMemory(['_auth_user_id' => $userId]);
        $app = crm_bootstrap($root, null, $session);
        $app->instance(Database::class, $this->db);
        if ($allowFakeUpload) {
            $app->instance(Upload::class, new Upload(static fn(string $p): bool => is_file($p)));
        }
        return [$app, $app->make(Csrf::class)->token(), $root];
    }

    public function testShippingMethodCrudAndRbac(): void
    {
        $mgrId = $this->createUser('mgr_s', 'sales_manager');
        $repId = $this->createUser('rep_s', 'sales_rep');

        [$repApp, $repTok] = $this->bootAs($repId);
        $this->assertSame(403, $repApp->handle(new Request('GET', '/shipping-methods', server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(403, $repApp->handle(new Request('POST', '/shipping-methods', post: ['_token' => $repTok, 'name' => 'تست'], server: ['HTTP_ACCEPT' => 'application/json']))->status());

        [$mgrApp, $mgrTok] = $this->bootAs($mgrId);
        $list = $mgrApp->handle(new Request('GET', '/shipping-methods'));
        $this->assertSame(200, $list->status());
        $this->assertStringContains('تیپاکس', $list->body());

        // Create
        $res = $mgrApp->handle(new Request('POST', '/shipping-methods', post: [
            '_token' => $mgrTok,
            'name' => 'چاپار',
            'code' => 'chapar',
            'default_fee' => '۷۵,۰۰۰',
            'sort_order' => '6',
        ]));
        $this->assertSame(302, $res->status());
        $row = $this->db->fetchOne("SELECT * FROM shipping_methods WHERE code = 'chapar'");
        $this->assertNotNull($row);
        $this->assertSame(75000, (int) $row['default_fee']);
        $id = (int) $row['id'];

        // Update & toggle & soft delete
        $this->assertSame(302, $mgrApp->handle(new Request('POST', "/shipping-methods/{$id}", post: ['_token' => $mgrTok, 'name' => 'چاپار اکسپرس', 'default_fee' => '90000']))->status());
        $this->assertSame(90000, (int) $this->db->fetchColumn('SELECT default_fee FROM shipping_methods WHERE id = ?', [$id]));

        $this->assertSame(302, $mgrApp->handle(new Request('POST', "/shipping-methods/{$id}/toggle", post: ['_token' => $mgrTok]))->status());
        $this->assertSame(0, (int) $this->db->fetchColumn('SELECT is_active FROM shipping_methods WHERE id = ?', [$id]));

        $this->assertSame(302, $mgrApp->handle(new Request('POST', "/shipping-methods/{$id}/delete", post: ['_token' => $mgrTok]))->status());
        $this->assertNotNull($this->db->fetchColumn('SELECT deleted_at FROM shipping_methods WHERE id = ?', [$id]));
    }

    public function testSettingsRbacValidationBrandingUploadAndProfile(): void
    {
        $adminId = $this->createUser('adm_set', 'super_admin', 'OldPass123!');
        $mgrId = $this->createUser('mgr_set', 'sales_manager');
        $repId = $this->createUser('rep_set', 'sales_rep');

        // Manager & rep blocked from /settings
        foreach ([$mgrId, $repId] as $uid) {
            [$uApp, $uTok] = $this->bootAs($uid);
            $this->assertSame(403, $uApp->handle(new Request('GET', '/settings', server: ['HTTP_ACCEPT' => 'application/json']))->status());
            $this->assertSame(403, $uApp->handle(new Request('POST', '/settings/invoice', post: ['_token' => $uTok], server: ['HTTP_ACCEPT' => 'application/json']))->status());
        }

        [$app, $tok, $root] = $this->bootAs($adminId, true);

        // Render all 4 settings tabs cleanly (and verify zero dead AI tab text)
        foreach (['branding', 'invoice', 'appearance', 'status'] as $tab) {
            $r = $app->handle(new Request('GET', '/settings', query: ['tab' => $tab]));
            $this->assertSame(200, $r->status());
            $this->assertStringNotContains('هوش مصنوعی', $r->body());
        }

        // Reject invalid invoice & appearance settings
        $this->assertSame(422, $app->handle(new Request('POST', '/settings/invoice', post: ['_token' => $tok, 'currency_code' => 'EUR', 'invoice_prefix' => 'INV', 'proforma_prefix' => 'PRF', 'thermal_width_mm' => '120'], server: ['HTTP_ACCEPT' => 'application/json']))->status());
        $this->assertSame(422, $app->handle(new Request('POST', '/settings/appearance', post: ['_token' => $tok, 'theme_palette' => 'neon', 'theme_mode' => 'light'], server: ['HTTP_ACCEPT' => 'application/json']))->status());

        // Valid invoice & appearance settings save & log audit
        $this->assertSame(302, $app->handle(new Request('POST', '/settings/invoice', post: ['_token' => $tok, 'currency_code' => 'IRR', 'invoice_prefix' => 'GZ', 'proforma_prefix' => 'PF', 'thermal_width_mm' => '58']))->status());
        $this->assertSame(302, $app->handle(new Request('POST', '/settings/appearance', post: ['_token' => $tok, 'theme_palette' => 'turquoise', 'theme_mode' => 'dark']))->status());

        /** @var SettingService $svc */
        $svc = $app->make(SettingService::class);
        $svc->flushCache();
        $this->assertSame('IRR', $svc->currencyCode());
        $this->assertSame(58, $svc->thermalWidth());
        $this->assertSame('turquoise', $svc->defaultPalette());

        // Reject fake PHP disguised as PNG upload
        $fake = $root . '/fake.png';
        file_put_contents($fake, '<?php echo "pwn";');
        $badUpload = $app->handle(new Request('POST', '/settings/branding', post: ['_token' => $tok, 'brand_name' => 'گز تست'], files: [
            'logo_light' => ['name' => 'logo.png', 'type' => 'image/png', 'tmp_name' => $fake, 'error' => UPLOAD_ERR_OK, 'size' => filesize($fake)],
        ], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $badUpload->status());

        // Profile password update: wrong current rejected, valid accepted & login works
        $badPw = $app->handle(new Request('POST', '/profile/password', post: ['_token' => $tok, 'current_password' => 'wrong', 'password' => 'NewPass123!', 'password_confirmation' => 'NewPass123!'], server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(422, $badPw->status());

        $okPw = $app->handle(new Request('POST', '/profile/password', post: ['_token' => $tok, 'current_password' => 'OldPass123!', 'password' => 'NewPass123!', 'password_confirmation' => 'NewPass123!']));
        $this->assertSame(302, $okPw->status());

        $auth = $app->make(AuthService::class);
        $this->assertNull($auth->attempt('adm_set', 'OldPass123!'));
        $this->assertNotNull($auth->attempt('adm_set', 'NewPass123!'));
    }
}
