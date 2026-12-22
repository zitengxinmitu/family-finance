<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminWebTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    private function makeAdmin(string $email = 'admin@example.com', string $password = 'admin-secret-123'): Admin
    {
        return Admin::create([
            'name' => '运营管理员',
            'email' => $email,
            'password' => $password,
        ]);
    }

    private function seedPlatform(): array
    {
        $owner = User::create([
            'name' => '张三',
            'email' => 'zhang@example.com',
            'password' => 'secret123',
        ]);
        $family = $this->createFamilyAs($owner, '张家');
        $member = User::create([
            'name' => '李四',
            'email' => 'li@example.com',
            'password' => 'secret123',
        ]);
        $this->addMember($family, $member, 'member');

        $cash = $this->createAccount($family, '现金', 'cash', 100000);
        $food = $this->createCategory($family, '餐饮', 'expense');

        Transaction::create([
            'family_id' => $family->id,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'member_id' => $owner->id,
            'type' => 'expense',
            'amount_cents' => 5000,
            'occurred_at' => now(),
            'note' => '家庭聚餐',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $otherOwner = User::create([
            'name' => '王五',
            'email' => 'wang@example.com',
            'password' => 'secret123',
        ]);
        $otherFamily = $this->createFamilyAs($otherOwner, '李家');

        return [$owner, $member, $family, $otherOwner, $otherFamily, $cash, $food];
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/families')->assertRedirect(route('admin.login'));
        $this->get('/admin/users')->assertRedirect(route('admin.login'));
        $this->get('/admin/audit-logs')->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_login_with_email_and_password(): void
    {
        $admin = $this->makeAdmin();

        $this->post('/admin/login', [
            'email' => 'ADMIN@example.com',
            'password' => 'admin-secret-123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_admin_login_rejects_wrong_password_and_portal_credentials(): void
    {
        $this->makeAdmin();
        $user = User::create([
            'name' => '普通用户',
            'email' => 'user@example.com',
            'password' => 'secret123',
        ]);

        $this->from('/admin/login')->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => '邮箱或密码错误']);
        $this->assertGuest('admin');

        $this->from('/admin/login')->post('/admin/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_admin_can_logout(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post('/admin/logout')
            ->assertRedirect(route('admin.login'));

        $this->assertGuest('admin');
    }

    public function test_admin_login_is_rate_limited(): void
    {
        $this->makeAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'wrong-password',
            ]);
        }

        $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'admin-secret-123',
        ])->assertStatus(429);

        $this->assertGuest('admin');
    }

    public function test_admin_guard_and_portal_guard_are_isolated(): void
    {
        $admin = $this->makeAdmin();
        $user = User::create([
            'name' => '普通用户',
            'email' => 'user@example.com',
            'password' => 'secret123',
        ]);

        $this->actingAs($user, 'web')
            ->get('/admin')
            ->assertRedirect(route('admin.login'));

        $this->app['auth']->forgetGuards();

        $this->actingAs($admin, 'admin')
            ->get('/portal')
            ->assertRedirect(route('portal.login'));
    }

    public function test_admin_dashboard_lists_and_details_are_viewable(): void
    {
        [$owner, $member, $family, $otherOwner, $otherFamily] = $this->seedPlatform();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertSee('用户数')
            ->assertSee('家庭数')
            ->assertSee('流水数')
            ->assertSee('本月收入')
            ->assertSee('本月支出')
            ->assertSee('张家');

        $this->actingAs($admin, 'admin')
            ->get('/admin/families?q=张')
            ->assertOk()
            ->assertSee('张家')
            ->assertDontSee('李家');

        $this->actingAs($admin, 'admin')
            ->get('/admin/families')
            ->assertOk()
            ->assertSee('张家')
            ->assertSee('李家');

        $this->actingAs($admin, 'admin')
            ->get("/admin/families/{$family->id}")
            ->assertOk()
            ->assertSee('张家')
            ->assertSee('张三')
            ->assertSee('李四')
            ->assertSee('现金')
            ->assertSee('家庭聚餐');

        $this->actingAs($admin, 'admin')
            ->get('/admin/users?q=zhang')
            ->assertOk()
            ->assertSee('张三')
            ->assertDontSee('王五');

        $this->actingAs($admin, 'admin')
            ->get('/admin/users')
            ->assertOk()
            ->assertSee('张三')
            ->assertSee('王五');

        $this->actingAs($admin, 'admin')
            ->get("/admin/users/{$owner->id}")
            ->assertOk()
            ->assertSee('zhang@example.com')
            ->assertSee('张家');
    }

    public function test_admin_audit_logs_can_be_filtered(): void
    {
        [$owner, $member, $family] = $this->seedPlatform();
        $admin = $this->makeAdmin();

        AuditLogService::record($family->id, $owner->id, 'family.transfer', 'family', $family->id, ['owner_id' => ['from' => 1, 'to' => 2]], '127.0.0.1');
        AuditLog::create([
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'transaction.delete',
            'target_type' => 'transaction',
            'target_id' => 99,
            'changes' => ['before' => ['amount_cents' => 1000]],
            'ip' => '127.0.0.2',
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/audit-logs')
            ->assertOk()
            ->assertSee('family.transfer')
            ->assertSee('transaction.delete');

        $filtered = $this->actingAs($admin, 'admin')
            ->get('/admin/audit-logs?action=family.transfer')
            ->assertOk()
            ->assertSee('family.transfer');

        $this->assertCount(1, $filtered->viewData('logs')->items());
        $this->assertSame('family.transfer', $filtered->viewData('logs')->items()[0]->action);

        $this->actingAs($admin, 'admin')
            ->get('/admin/audit-logs?family_id='.$family->id.'&user_id='.$owner->id)
            ->assertOk()
            ->assertSee('family.transfer');
    }

    public function test_admin_is_read_only(): void
    {
        [$owner, $member, $family] = $this->seedPlatform();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post("/admin/families/{$family->id}", ['name' => '被篡改'])
            ->assertStatus(405);

        $this->actingAs($admin, 'admin')
            ->delete("/admin/users/{$owner->id}")
            ->assertStatus(405);

        $this->assertDatabaseHas('families', ['id' => $family->id, 'name' => '张家']);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_admin_create_command_reads_credentials_from_config(): void
    {
        config([
            'admin.name' => '运营管理员',
            'admin.email' => 'Ops@Example.com',
            'admin.password' => 'ops-secret-123',
        ]);

        $this->artisan('admin:create')->assertExitCode(0);

        $admin = Admin::query()->where('email', 'ops@example.com')->first();
        $this->assertNotNull($admin);
        $this->assertSame('运营管理员', $admin->name);
        $this->assertTrue(Hash::check('ops-secret-123', $admin->password));
    }

    public function test_admin_create_command_fails_without_credentials(): void
    {
        config([
            'admin.name' => null,
            'admin.email' => null,
            'admin.password' => null,
        ]);

        $this->artisan('admin:create')->assertExitCode(1);

        $this->assertDatabaseCount('admins', 0);
    }
}
