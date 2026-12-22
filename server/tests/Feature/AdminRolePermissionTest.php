<?php

namespace Tests\Feature;

use App\Filament\Resources\AdminLoginLogResource;
use App\Filament\Resources\AdminLoginLogResource\Pages\ListAdminLoginLogs;
use App\Filament\Resources\AdminResource\Pages\CreateAdmin;
use App\Filament\Resources\AdminResource\Pages\EditAdmin;
use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Filament\Resources\AnnouncementResource;
use App\Filament\Resources\AnnouncementResource\Pages\ListAnnouncements;
use App\Filament\Resources\AuditLogResource;
use App\Filament\Resources\FamilyResource;
use App\Filament\Resources\FamilyResource\Pages\ListFamilies;
use App\Filament\Resources\FamilyResource\Pages\ViewFamily;
use App\Filament\Resources\TransactionResource;
use App\Filament\Resources\TransactionResource\Pages\ListTransactions;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Admin\Models\AdminLoginLog;
use App\Modules\Admin\Services\AdminManagementService;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Notification\Models\Announcement;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Filament\Facades\Filament;
use Filament\Pages\Auth\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminRolePermissionTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $email = 'perm-admin@example.com'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => $email,
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    /**
     * @return array{owner: User, family: Family, transaction: Transaction, announcement: Announcement}
     */
    private function seedPlatform(Admin $creator, string $prefix = 'platform'): array
    {
        $owner = User::create([
            'name' => '家庭成员',
            'email' => "perm-owner-{$prefix}@example.com",
            'password' => 'secret123',
        ]);
        $family = $this->createFamilyAs($owner, '权限测试家庭');
        $account = $this->createAccount($family, '现金', 'cash', 100000);
        $category = $this->createCategory($family, '餐饮', 'expense');

        $transaction = Transaction::create([
            'family_id' => $family->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'member_id' => $owner->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => 5000,
            'occurred_at' => now()->subDay(),
            'note' => '权限测试流水',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $announcement = Announcement::create([
            'family_id' => null,
            'title' => '权限测试公告',
            'content' => '<p>公告正文</p>',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subHour(),
            'admin_id' => $creator->id,
        ]);

        AuditLogService::record(
            (int) $family->id,
            (int) $owner->id,
            'member.join',
            'user',
            (int) $owner->id,
            ['role' => 'admin'],
            '127.0.0.1',
        );

        return compact('owner', 'family', 'transaction', 'announcement');
    }

    public function test_admin_create_command_defaults_to_super_admin(): void
    {
        config([
            'admin.name' => '初始管理员',
            'admin.email' => 'command-super@example.com',
            'admin.password' => 'super-secret-123',
        ]);

        $this->artisan('admin:create')->assertExitCode(0);

        $admin = Admin::query()->where('email', 'command-super@example.com')->firstOrFail();
        $this->assertSame(Admin::ROLE_SUPER_ADMIN, $admin->role);
        $this->assertTrue($admin->isSuperAdmin());
    }

    public function test_super_admin_can_manage_admins_with_protection_rules(): void
    {
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'super-actor@example.com');
        $this->actingAs($super, 'admin');

        $this->get('/admin/admins')
            ->assertOk()
            ->assertSee('管理员管理');

        Livewire::test(CreateAdmin::class)
            ->fillForm([
                'name' => '新运营',
                'email' => 'new-operator@example.com',
                'role' => Admin::ROLE_OPERATOR,
                'password' => 'operator-pass-123',
                'password_confirmation' => 'operator-pass-123',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Admin::query()->where('email', 'new-operator@example.com')->firstOrFail();
        $this->assertSame(Admin::ROLE_OPERATOR, $created->role);
        $this->assertTrue(Hash::check('operator-pass-123', $created->password));

        // 修改姓名/邮箱/角色
        Livewire::test(EditAdmin::class, ['record' => $created->getRouteKey()])
            ->fillForm([
                'name' => '财务管理员',
                'email' => 'new-finance@example.com',
                'role' => Admin::ROLE_FINANCE,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $created->refresh();
        $this->assertSame('财务管理员', $created->name);
        $this->assertSame('new-finance@example.com', $created->email);
        $this->assertSame(Admin::ROLE_FINANCE, $created->role);

        // 重置密码
        Livewire::test(ListAdmins::class)
            ->callTableAction('resetPassword', $created, data: [
                'password' => 'brandnew123',
                'password_confirmation' => 'brandnew123',
            ])
            ->assertNotified('密码已重置');

        $this->assertTrue(Hash::check('brandnew123', $created->fresh()->password));

        // 停用与恢复
        Livewire::test(ListAdmins::class)
            ->callTableAction('disable', $created)
            ->assertNotified('管理员已停用');
        $this->assertNotNull($created->fresh()->disabled_at);

        $created->refresh();

        Livewire::test(ListAdmins::class)
            ->callTableAction('enable', $created)
            ->assertNotified('管理员已恢复');
        $this->assertNull($created->fresh()->disabled_at);
        $created->refresh();

        // 删除
        Livewire::test(ListAdmins::class)
            ->callTableAction('delete', $created)
            ->assertNotified('管理员已删除');
        $this->assertDatabaseMissing('admins', ['id' => $created->id]);

        // 不能删除/停用自己
        Livewire::test(ListAdmins::class)
            ->assertTableActionHidden('delete', $super)
            ->assertTableActionHidden('disable', $super);

        try {
            AdminManagementService::delete($super, $super);
            $this->fail('不应允许删除自己');
        } catch (BusinessException $e) {
            $this->assertSame('不能删除自己', $e->getMessage());
        }

        try {
            AdminManagementService::disable($super, $super);
            $this->fail('不应允许停用自己');
        } catch (BusinessException $e) {
            $this->assertSame('不能停用自己', $e->getMessage());
        }

        // 不能降级最后一个 super_admin
        Livewire::test(EditAdmin::class, ['record' => $super->getRouteKey()])
            ->fillForm(['role' => Admin::ROLE_OPERATOR])
            ->call('save')
            ->assertHasFormErrors(['role' => '至少保留一名超级管理员，不能降级最后一个超级管理员']);

        $this->assertSame(Admin::ROLE_SUPER_ADMIN, $super->fresh()->role);
    }

    public function test_login_logs_are_recorded_and_visible_only_to_super_admin(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'login-log-admin@example.com');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $admin->email,
                'password' => 'admin-secret-123',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($admin, 'admin');

        $admin->refresh();
        $log = AdminLoginLog::query()->where('admin_id', $admin->id)->firstOrFail();
        $this->assertNotNull($admin->last_login_at);
        $this->assertNotNull($admin->last_login_ip);
        $this->assertSame($admin->last_login_ip, $log->ip);
        $this->assertNotNull($log->logged_in_at);

        $otherAdmin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'login-log-operator@example.com');
        $otherLog = AdminLoginLog::create([
            'admin_id' => $otherAdmin->id,
            'ip' => '198.51.100.8',
            'user_agent' => 'OtherAgent/2.0',
            'logged_in_at' => '2026-12-01 09:00:00',
        ]);

        $this->actingAs($admin, 'admin');

        $this->get('/admin/admin-login-logs')
            ->assertOk()
            ->assertSee('登录日志')
            ->assertSee($otherAdmin->name);

        Livewire::test(ListAdminLoginLogs::class)
            ->assertCanSeeTableRecords([$log, $otherLog])
            ->filterTable('admin_id', $otherAdmin->id)
            ->assertCanSeeTableRecords([$otherLog])
            ->assertCanNotSeeTableRecords([$log])
            ->resetTableFilters()
            ->filterTable('logged_in_range', ['from' => '2026-11-30', 'until' => '2026-12-02'])
            ->assertCanSeeTableRecords([$otherLog])
            ->assertCanNotSeeTableRecords([$log]);

        $this->assertTrue(AdminLoginLogResource::canViewAny());
    }

    public function test_disabled_admin_cannot_login_and_is_rejected_from_panel(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'disabled-login-admin@example.com');
        $admin->update(['disabled_at' => now()]);

        $this->assertFalse($admin->canAccessPanel(Filament::getPanel('admin')));

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $admin->email,
                'password' => 'admin-secret-123',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest('admin');
        $this->assertDatabaseCount('admin_login_logs', 0);

        $this->actingAs($admin, 'admin');
        $this->get('/admin')->assertForbidden();

        // 恢复后可正常登录并写入登录日志
        $admin->update(['disabled_at' => null]);
        $this->app['auth']->forgetGuards();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $admin->email,
                'password' => 'admin-secret-123',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertDatabaseHas('admin_login_logs', ['admin_id' => $admin->id]);
    }

    public function test_operator_permission_matrix(): void
    {
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'matrix-super@example.com');
        $platform = $this->seedPlatform($super, 'operator');
        $operator = $this->makeAdmin(Admin::ROLE_OPERATOR, 'matrix-operator@example.com');

        $this->actingAs($operator, 'admin');

        $this->get('/admin')->assertOk();
        $this->get('/admin/bookkeeping')->assertOk();
        $this->get('/admin/families')->assertOk();
        $this->get("/admin/families/{$platform['family']->id}")->assertOk();
        $this->get('/admin/users')->assertOk();
        $this->get("/admin/users/{$platform['owner']->id}")->assertOk();
        $this->get('/admin/transactions')->assertOk();
        $this->get("/admin/transactions/{$platform['transaction']->id}")->assertOk();
        $this->get("/admin/transactions/{$platform['transaction']->id}/edit")->assertOk();
        $this->get('/admin/announcements')->assertOk();
        $this->get('/admin/announcements/create')->assertOk();
        $this->get("/admin/announcements/{$platform['announcement']->id}/edit")->assertOk();
        $this->get('/admin/audit-logs')->assertOk();
        $this->get('/admin/admins')->assertForbidden()->assertSee('无权限执行此操作');
        $this->get('/admin/admin-login-logs')->assertForbidden()->assertSee('无权限执行此操作');

        Livewire::test(ListFamilies::class)
            ->assertTableActionVisible('disable', $platform['family'])
            ->assertTableActionVisible('transfer', $platform['family'])
            ->assertTableActionVisible('dissolve', $platform['family']);

        Livewire::test(ViewFamily::class, ['record' => $platform['family']->getRouteKey()])
            ->assertActionVisible('bookkeeping')
            ->assertActionVisible('disable')
            ->assertActionVisible('transfer')
            ->assertActionVisible('dissolve');

        Livewire::test(ListUsers::class)
            ->assertTableActionVisible('disable', $platform['owner'])
            ->assertTableActionVisible('resetPassword', $platform['owner']);

        Livewire::test(ListTransactions::class)
            ->assertTableActionVisible('edit', $platform['transaction'])
            ->assertTableActionVisible('delete', $platform['transaction'])
            ->assertTableActionVisible('exportCsv');

        Livewire::test(ListAnnouncements::class)
            ->assertTableActionVisible('edit', $platform['announcement'])
            ->assertTableActionVisible('unpublish', $platform['announcement'])
            ->assertTableActionVisible('delete', $platform['announcement']);

        $this->assertTrue(AnnouncementResource::canCreate());
        $this->assertTrue(TransactionResource::canEdit($platform['transaction']));
        $this->assertTrue(FamilyResource::canView($platform['family']));
        $this->assertTrue(UserResource::canView($platform['owner']));
        $this->assertTrue(AuditLogResource::canViewAny());
    }

    public function test_finance_permission_matrix(): void
    {
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'matrix-super-finance@example.com');
        $platform = $this->seedPlatform($super, 'finance');
        $finance = $this->makeAdmin(Admin::ROLE_FINANCE, 'matrix-finance@example.com');

        $this->actingAs($finance, 'admin');

        $this->get('/admin')->assertOk();
        $this->get('/admin/bookkeeping')->assertOk();
        $this->get('/admin/families')->assertOk();
        $this->get("/admin/families/{$platform['family']->id}")->assertOk();
        $this->get('/admin/users')->assertOk();
        $this->get("/admin/users/{$platform['owner']->id}")->assertOk();
        $this->get('/admin/transactions')->assertOk();
        $this->get("/admin/transactions/{$platform['transaction']->id}")->assertOk();
        $this->get("/admin/transactions/{$platform['transaction']->id}/edit")->assertOk();
        $this->get('/admin/announcements')->assertForbidden()->assertSee('无权限执行此操作');
        $this->get('/admin/announcements/create')->assertForbidden()->assertSee('无权限执行此操作');
        $this->get("/admin/announcements/{$platform['announcement']->id}/edit")->assertForbidden()->assertSee('无权限执行此操作');
        $this->get('/admin/audit-logs')->assertOk();
        $this->get('/admin/admins')->assertForbidden();
        $this->get('/admin/admin-login-logs')->assertForbidden();

        Livewire::test(ListFamilies::class)
            ->assertTableActionHidden('disable', $platform['family'])
            ->assertTableActionHidden('transfer', $platform['family'])
            ->assertTableActionHidden('dissolve', $platform['family']);

        Livewire::test(ViewFamily::class, ['record' => $platform['family']->getRouteKey()])
            ->assertActionVisible('bookkeeping')
            ->assertActionHidden('disable')
            ->assertActionHidden('transfer')
            ->assertActionHidden('dissolve');

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('disable', $platform['owner'])
            ->assertTableActionHidden('resetPassword', $platform['owner']);

        Livewire::test(ViewUser::class, ['record' => $platform['owner']->getRouteKey()])
            ->assertActionHidden('disable')
            ->assertActionHidden('resetPassword')
            ->assertActionHidden('unbindWechat')
            ->assertActionHidden('forceLogout');

        Livewire::test(ListTransactions::class)
            ->assertTableActionVisible('edit', $platform['transaction'])
            ->assertTableActionVisible('delete', $platform['transaction'])
            ->assertTableActionVisible('exportCsv')
            ->callTableAction('exportCsv')
            ->assertFileDownloaded();

        $this->assertFalse(AnnouncementResource::canViewAny());
        $this->assertFalse(AnnouncementResource::canCreate());
        $this->assertFalse(AnnouncementResource::canEdit($platform['announcement']));
        $this->assertTrue(TransactionResource::canEdit($platform['transaction']));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::DISPOSE_USERS));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::MANAGE_ADMINS));
    }

    public function test_read_only_permission_matrix(): void
    {
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'matrix-super-readonly@example.com');
        $platform = $this->seedPlatform($super, 'readonly');
        $readOnly = $this->makeAdmin(Admin::ROLE_READ_ONLY, 'matrix-readonly@example.com');

        $this->actingAs($readOnly, 'admin');

        $this->get('/admin')->assertOk();
        $this->get('/admin/bookkeeping')->assertForbidden()->assertSee('无权限执行此操作');
        $this->get('/admin/families')->assertOk();
        $this->get("/admin/families/{$platform['family']->id}")->assertOk();
        $this->get('/admin/users')->assertOk();
        $this->get("/admin/users/{$platform['owner']->id}")->assertOk();
        $this->get('/admin/transactions')->assertOk();
        $this->get("/admin/transactions/{$platform['transaction']->id}")->assertOk();
        $this->get("/admin/transactions/{$platform['transaction']->id}/edit")->assertForbidden()->assertSee('无权限执行此操作');
        $this->get('/admin/announcements')->assertOk();
        $this->get('/admin/announcements/create')->assertForbidden()->assertSee('无权限执行此操作');
        $this->get("/admin/announcements/{$platform['announcement']->id}/edit")->assertForbidden()->assertSee('无权限执行此操作');
        $this->get('/admin/audit-logs')->assertOk();
        $this->get('/admin/admins')->assertForbidden()->assertSee('无权限执行此操作');
        $this->get('/admin/admin-login-logs')->assertForbidden()->assertSee('无权限执行此操作');

        Livewire::test(ListFamilies::class)
            ->assertTableActionHidden('disable', $platform['family'])
            ->assertTableActionHidden('transfer', $platform['family'])
            ->assertTableActionHidden('dissolve', $platform['family']);

        Livewire::test(ViewFamily::class, ['record' => $platform['family']->getRouteKey()])
            ->assertActionHidden('bookkeeping')
            ->assertActionHidden('disable')
            ->assertActionHidden('transfer')
            ->assertActionHidden('dissolve');

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('disable', $platform['owner'])
            ->assertTableActionHidden('resetPassword', $platform['owner'])
            ->assertTableActionHidden('unbindWechat', $platform['owner'])
            ->assertTableActionHidden('forceLogout', $platform['owner']);

        Livewire::test(ListTransactions::class)
            ->assertTableActionHidden('edit', $platform['transaction'])
            ->assertTableActionHidden('delete', $platform['transaction'])
            ->assertTableActionVisible('exportCsv');

        Livewire::test(ListAnnouncements::class)
            ->assertActionHidden('create')
            ->assertTableActionHidden('edit', $platform['announcement'])
            ->assertTableActionHidden('unpublish', $platform['announcement'])
            ->assertTableActionHidden('delete', $platform['announcement']);

        $this->assertFalse(AnnouncementResource::canCreate());
        $this->assertFalse(TransactionResource::canEdit($platform['transaction']));
        $this->assertFalse(TransactionResource::canDelete($platform['transaction']));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::BOOKKEEPING));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::MANAGE_TRANSACTIONS));
        $this->assertTrue(AdminPermissions::can(AdminPermissions::EXPORT_TRANSACTIONS));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::MANAGE_ANNOUNCEMENTS));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::DISPOSE_USERS));
        $this->assertFalse(AdminPermissions::can(AdminPermissions::MANAGE_ADMINS));
    }

    public function test_guest_cannot_access_admin_management(): void
    {
        $loginUrl = route('filament.admin.auth.login');

        $this->get('/admin/admins')->assertRedirect($loginUrl);
        $this->get('/admin/admin-login-logs')->assertRedirect($loginUrl);
    }
}
