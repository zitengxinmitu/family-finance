<?php

namespace Tests\Feature;

use App\Filament\Resources\AnnouncementResource;
use App\Filament\Resources\AnnouncementResource\Pages\CreateAnnouncement;
use App\Filament\Resources\AuditLogResource;
use App\Filament\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogResource\Pages\ViewAuditLog;
use App\Filament\Resources\FamilyResource;
use App\Filament\Resources\FamilyResource\Pages\ListFamilies;
use App\Filament\Resources\FamilyResource\Pages\ViewFamily;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Filament\Widgets\RecentAuditLogs;
use App\Filament\Widgets\RecentFamilies;
use App\Filament\Widgets\StatsOverview;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Transaction;
use Filament\Facades\Filament;
use Filament\Pages\Auth\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminWebTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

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

    public function test_guest_is_redirected_to_filament_admin_login(): void
    {
        $loginUrl = route('filament.admin.auth.login');

        $this->get('/admin')->assertRedirect($loginUrl);
        $this->get('/admin/families')->assertRedirect($loginUrl);
        $this->get('/admin/users')->assertRedirect($loginUrl);
        $this->get('/admin/announcements')->assertRedirect($loginUrl);
        $this->get('/admin/audit-logs')->assertRedirect($loginUrl);
    }

    public function test_filament_login_page_renders(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertSame('admin', $panel->getId());
        $this->assertSame('admin', $panel->getPath());
        $this->assertSame('admin', $panel->getAuthGuard());

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('家族财务 · 平台运营端')
            ->assertSee('登录');
    }

    public function test_admin_can_login_through_filament(): void
    {
        $admin = $this->makeAdmin();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'admin@example.com',
                'password' => 'admin-secret-123',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect(Filament::getUrl());

        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_filament_login_rejects_wrong_password_and_portal_credentials(): void
    {
        $this->makeAdmin();
        $user = User::create([
            'name' => '普通用户',
            'email' => 'user@example.com',
            'password' => 'secret123',
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'admin@example.com',
                'password' => 'wrong-password',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest('admin');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'secret123',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest('admin');
    }

    public function test_admin_can_logout_through_filament(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post('/admin/logout')
            ->assertRedirect(route('filament.admin.auth.login'));

        $this->assertGuest('admin');
    }

    public function test_filament_login_is_rate_limited(): void
    {
        $this->makeAdmin();

        $component = Livewire::test(Login::class);

        for ($i = 0; $i < 5; $i++) {
            $component
                ->fillForm([
                    'email' => 'admin@example.com',
                    'password' => 'wrong-password',
                ])
                ->call('authenticate');
        }

        $component
            ->fillForm([
                'email' => 'admin@example.com',
                'password' => 'admin-secret-123',
            ])
            ->call('authenticate');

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
            ->assertRedirect(route('filament.admin.auth.login'));

        $this->app['auth']->forgetGuards();

        $this->actingAs($admin, 'admin')
            ->get('/portal')
            ->assertRedirect(route('portal.login'));
    }

    public function test_admin_can_access_filament_dashboard_and_widgets(): void
    {
        [$owner, $member, $family, $otherOwner, $otherFamily] = $this->seedPlatform();
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');

        AuditLogService::record($family->id, $owner->id, 'family.transfer', 'family', $family->id, ['owner_id' => ['from' => 1, 'to' => 2]], '127.0.0.1');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('用户数')
            ->assertSee('家庭数')
            ->assertSee('流水数')
            ->assertSee('本月收入')
            ->assertSee('本月支出')
            ->assertSee('本月结余')
            ->assertSee('张家')
            ->assertSee('family.transfer');

        Livewire::test(StatsOverview::class)
            ->assertSee('用户数')
            ->assertSee('家庭数')
            ->assertSee('流水数')
            ->assertSee('本月收入')
            ->assertSee('本月支出')
            ->assertSee('本月结余')
            ->assertSee('¥50.00');

        Livewire::test(RecentFamilies::class)
            ->assertSee('最近创建的家庭')
            ->assertSee('张家')
            ->assertSee('李家');

        Livewire::test(RecentAuditLogs::class)
            ->assertSee('最近审计日志')
            ->assertSee('family.transfer')
            ->assertSee('张家');
    }

    public function test_admin_resource_pages_are_accessible(): void
    {
        [$owner, $member, $family] = $this->seedPlatform();
        $admin = $this->makeAdmin();

        foreach ([
            '/admin/families',
            '/admin/users',
            '/admin/audit-logs',
            '/admin/announcements',
        ] as $url) {
            $this->actingAs($admin, 'admin')->get($url)->assertOk();
        }

        $this->get(FamilyResource::getUrl('view', ['record' => $family]))->assertOk();
        $this->get(UserResource::getUrl('view', ['record' => $owner]))->assertOk();
    }

    public function test_family_resource_lists_and_shows_read_only_details(): void
    {
        [$owner, $member, $family, $otherOwner, $otherFamily] = $this->seedPlatform();
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');

        Livewire::test(ListFamilies::class)
            ->assertCanSeeTableRecords([$family, $otherFamily])
            ->searchTable('张')
            ->assertCanSeeTableRecords([$family])
            ->assertCanNotSeeTableRecords([$otherFamily]);

        Livewire::test(ViewFamily::class, ['record' => $family->getRouteKey()])
            ->assertSee('张家')
            ->assertSee('张三')
            ->assertSee('李四')
            ->assertSee('成员列表')
            ->assertSee('现金')
            ->assertSee('账户与余额')
            ->assertSee('流水统计')
            ->assertSee('¥50.00');
    }

    public function test_user_resource_lists_and_shows_belonging_families(): void
    {
        [$owner, $member, $family, $otherOwner] = $this->seedPlatform();
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$owner, $otherOwner])
            ->searchTable('zhang')
            ->assertCanSeeTableRecords([$owner])
            ->assertCanNotSeeTableRecords([$otherOwner]);

        Livewire::test(ViewUser::class, ['record' => $owner->getRouteKey()])
            ->assertSee('zhang@example.com')
            ->assertSee('所属家庭')
            ->assertSee('张家')
            ->assertSee('管理员');
    }

    public function test_audit_log_resource_can_be_filtered(): void
    {
        [$owner, $member, $family] = $this->seedPlatform();
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');

        $transferLog = AuditLogService::record(
            $family->id,
            $owner->id,
            'family.transfer',
            'family',
            $family->id,
            ['owner_id' => ['from' => 1, 'to' => 2]],
            '127.0.0.1',
        );
        $deleteLog = AuditLog::create([
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'transaction.delete',
            'target_type' => 'transaction',
            'target_id' => 99,
            'changes' => ['before' => ['amount_cents' => 1000]],
            'ip' => '127.0.0.2',
        ]);
        $adminLog = AuditLogService::recordAdmin(
            $admin,
            'announcement.publish',
            'announcement',
            88,
            ['title' => '公告'],
            null,
            '127.0.0.3',
        );

        Livewire::test(ListAuditLogs::class)
            ->assertCanSeeTableRecords([$transferLog, $deleteLog, $adminLog])
            ->filterTable('action', 'family.transfer')
            ->assertCanSeeTableRecords([$transferLog])
            ->assertCanNotSeeTableRecords([$deleteLog, $adminLog])
            ->resetTableFilters()
            ->filterTable('family_id', $family->id)
            ->assertCanSeeTableRecords([$transferLog, $deleteLog])
            ->assertCanNotSeeTableRecords([$adminLog])
            ->resetTableFilters()
            ->filterTable('user_id', $owner->id)
            ->assertCanSeeTableRecords([$transferLog, $deleteLog])
            ->assertCanNotSeeTableRecords([$adminLog])
            ->resetTableFilters()
            ->filterTable('admin_id', $admin->id)
            ->assertCanSeeTableRecords([$adminLog])
            ->assertCanNotSeeTableRecords([$transferLog, $deleteLog])
            ->resetTableFilters()
            ->filterTable('date_from', ['date_from' => now()->subDay()->toDateString()])
            ->assertCanSeeTableRecords([$transferLog, $deleteLog, $adminLog])
            ->resetTableFilters()
            ->filterTable('date_to', ['date_to' => now()->subDay()->toDateString()])
            ->assertCanNotSeeTableRecords([$transferLog, $deleteLog, $adminLog]);

        Livewire::test(ViewAuditLog::class, ['record' => $transferLog->getRouteKey()])
            ->assertSee('family.transfer')
            ->assertSee('变更内容')
            ->assertSee('owner_id');
    }

    public function test_family_user_and_audit_log_resources_are_read_only(): void
    {
        [$owner, $member, $family] = $this->seedPlatform();
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');

        $this->assertFalse(FamilyResource::canCreate());
        $this->assertFalse(FamilyResource::canEdit($family));
        $this->assertFalse(FamilyResource::canDelete($family));
        $this->assertFalse(UserResource::canCreate());
        $this->assertFalse(UserResource::canEdit($owner));
        $this->assertFalse(UserResource::canDelete($owner));
        $this->assertFalse(AuditLogResource::canCreate());
        $this->assertFalse(AuditLogResource::canDeleteAny());

        $this->assertTrue(AnnouncementResource::canCreate());
        $this->assertTrue(AnnouncementResource::canViewAny());

        $this->get('/admin/families/create')->assertNotFound();
        $this->get("/admin/families/{$family->id}/edit")->assertNotFound();
        $this->get('/admin/users/create')->assertNotFound();
        $this->get("/admin/users/{$owner->id}/edit")->assertNotFound();
        $this->get('/admin/audit-logs/create')->assertNotFound();

        $this->assertDatabaseHas('families', ['id' => $family->id, 'name' => '张家']);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_admin_only_uses_admin_guard(): void
    {
        $admin = $this->makeAdmin();
        $user = User::create([
            'name' => '普通用户',
            'email' => 'user@example.com',
            'password' => 'secret123',
        ]);

        $this->assertTrue($admin->canAccessPanel(Filament::getPanel('admin')));

        // 非 Admin 模型即使被放入 admin guard，也无法通过 Filament 面板访问校验
        $this->actingAs($user, 'admin')
            ->get('/admin')
            ->assertForbidden();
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
