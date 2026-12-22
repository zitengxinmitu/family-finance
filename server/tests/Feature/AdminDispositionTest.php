<?php

namespace Tests\Feature;

use App\Filament\Resources\FamilyResource\Pages\ListFamilies;
use App\Filament\Resources\FamilyResource\Pages\ViewFamily;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Transaction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminDispositionTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $email = 'disposition-admin@example.com'): Admin
    {
        return Admin::create([
            'name' => '运营管理员',
            'email' => $email,
            'password' => 'admin-secret-123',
        ]);
    }

    private function makePortalUser(string $name, string $email, string $password = 'secret123'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
    }

    /**
     * @return array{owner: User, member: User, family: Family}
     */
    private function seedFamilyWithMember(string $prefix = 'a'): array
    {
        $owner = $this->makePortalUser('家庭创建者', "disposition-owner-{$prefix}@example.com");
        $member = $this->makePortalUser('家庭成员', "disposition-member-{$prefix}@example.com");
        $family = $this->createFamilyAs($owner, '测试家庭');
        $this->addMember($family, $member, 'member');

        return [
            'owner' => $owner,
            'member' => $member,
            'family' => $family,
        ];
    }

    public function test_admin_can_disable_and_enable_user_revoking_tokens_and_sessions(): void
    {
        $seed = $this->seedFamilyWithMember('disable');
        $user = $seed['owner'];
        $admin = $this->makeAdmin();

        $plainToken = $user->createToken('wechat-mini-program')->plainTextToken;

        UserIdentity::create([
            'user_id' => $user->id,
            'provider' => UserIdentity::PROVIDER_WECHAT_MP,
            'openid' => 'disable-openid-1',
        ]);

        $this->actingAs($admin, 'admin');

        Livewire::test(ListUsers::class)
            ->callTableAction('disable', $user)
            ->assertNotified('用户已停用');

        $this->assertNotNull($user->fresh()->disabled_at);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
        ]);

        $disableLog = AuditLog::query()->where('action', 'user.disable_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $disableLog->admin_id);
        $this->assertNull($disableLog->user_id);
        $this->assertSame('user', $disableLog->target_type);
        $this->assertSame($user->id, $disableLog->target_id);
        $this->assertNotNull($disableLog->changes['disabled_at'] ?? null);

        // 旧令牌已失效
        $this->withToken($plainToken)
            ->getJson('/api/v1/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 10003);

        // 已登录门户会话失效
        $this->actingAs($user->fresh(), 'web');
        $this->get('/portal')
            ->assertRedirect(route('portal.login'))
            ->assertSessionHas('error', '该账号已被停用，请联系管理员');
        $this->assertGuest('web');

        // 门户登录拒绝并给出中文提示
        $this->from('/portal/login')
            ->post('/portal/login', [
                'email' => $user->email,
                'password' => 'secret123',
            ])
            ->assertRedirect('/portal/login')
            ->assertSessionHasErrors(['email' => '该账号已被停用，请联系管理员']);
        $this->assertGuest('web');

        // API 微信登录拒绝并给出中文提示
        config([
            'services.wechat.appid' => 'wx-test-appid',
            'services.wechat.secret' => 'wx-test-secret',
        ]);
        Http::fake([
            '*api.weixin.qq.com/*' => Http::response([
                'openid' => 'disable-openid-1',
                'session_key' => 'session-key-plain',
            ], 200),
        ]);

        $this->postJson('/api/v1/auth/login', ['code' => 'test-code'])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '该账号已被停用，请联系管理员');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
        ]);

        // 即使存在未清理的令牌，API 仍会按禁用状态拒绝并返回中文提示
        $staleToken = $user->createToken('stale-token')->plainTextToken;
        $this->withToken($staleToken)
            ->getJson('/api/v1/me')
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '该账号已被停用，请联系管理员');
        $user->tokens()->delete();

        // 后台恢复账号（详情页动作）
        Livewire::test(ViewUser::class, ['record' => $user->getRouteKey()])
            ->callAction('enable')
            ->assertNotified('用户已恢复');

        $this->assertNull($user->fresh()->disabled_at);

        $enableLog = AuditLog::query()->where('action', 'user.enable_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $enableLog->admin_id);
        $this->assertSame($user->id, $enableLog->target_id);
        $this->assertNull($enableLog->changes['disabled_at']);

        // 恢复后门户登录可用
        $this->post('/portal/login', [
            'email' => $user->email,
            'password' => 'secret123',
        ])->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->post('/portal/logout');

        // 恢复后 API 微信登录可用
        $this->postJson('/api/v1/auth/login', ['code' => 'test-code'])
            ->assertOk()
            ->assertJsonPath('code', 0);
    }

    public function test_admin_can_reset_password_force_logout_and_unbind_wechat(): void
    {
        $user = $this->makePortalUser('测试用户', 'reset-user@example.com', 'oldpassword123');
        $admin = $this->makeAdmin();
        $tokenOne = $user->createToken('device-1')->plainTextToken;
        $tokenTwo = $user->createToken('device-2')->plainTextToken;

        UserIdentity::create([
            'user_id' => $user->id,
            'provider' => UserIdentity::PROVIDER_WECHAT_MP,
            'openid' => 'unbind-openid-1',
            'credential' => 'secret-session',
        ]);
        UserIdentity::create([
            'user_id' => $user->id,
            'provider' => 'wechat',
            'openid' => 'unbind-openid-2',
        ]);
        UserIdentity::create([
            'user_id' => $user->id,
            'provider' => 'phone',
            'openid' => 'phone-identity-1',
        ]);

        $this->actingAs($admin, 'admin');

        Livewire::test(ListUsers::class)
            ->callTableAction('resetPassword', $user, data: [
                'password' => 'short',
                'password_confirmation' => 'short',
            ])
            ->assertHasTableActionErrors(['password' => '新密码至少需要 8 位']);

        Livewire::test(ListUsers::class)
            ->callTableAction('resetPassword', $user, data: [
                'password' => 'newpassword123',
                'password_confirmation' => 'different123',
            ])
            ->assertHasTableActionErrors(['password' => '两次输入的密码不一致']);

        Livewire::test(ListUsers::class)
            ->callTableAction('resetPassword', $user, data: [
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertNotified('密码已重置');

        $user->refresh();
        $this->assertTrue(Hash::check('newpassword123', $user->password));
        $this->assertFalse(Hash::check('oldpassword123', $user->password));
        $this->assertNotSame('newpassword123', $user->password);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
        ]);

        $resetLog = AuditLog::query()->where('action', 'user.reset_password_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $resetLog->admin_id);
        $this->assertSame('user', $resetLog->target_type);
        $this->assertSame($user->id, $resetLog->target_id);
        $this->assertStringNotContainsString('newpassword123', json_encode($resetLog->changes, JSON_UNESCAPED_UNICODE));

        // 重置后旧密码不可登录，新密码可登录
        $this->from('/portal/login')
            ->post('/portal/login', [
                'email' => $user->email,
                'password' => 'oldpassword123',
            ])
            ->assertSessionHasErrors(['email' => '邮箱或密码错误']);

        $this->post('/portal/login', [
            'email' => $user->email,
            'password' => 'newpassword123',
        ])->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->post('/portal/logout');

        // 强制下线：删除全部令牌并写审计
        $user->createToken('device-3');
        $user->createToken('device-4');

        Livewire::test(ViewUser::class, ['record' => $user->getRouteKey()])
            ->callAction('forceLogout')
            ->assertNotified('已强制下线');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
        ]);
        $forceLogoutLog = AuditLog::query()->where('action', 'user.force_logout_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $forceLogoutLog->admin_id);
        $this->assertSame($user->id, $forceLogoutLog->target_id);

        // 解绑微信：只删除微信相关身份记录
        Livewire::test(ListUsers::class)
            ->callTableAction('unbindWechat', $user)
            ->assertNotified('微信已解绑');

        $this->assertDatabaseMissing('user_identities', [
            'user_id' => $user->id,
            'provider' => UserIdentity::PROVIDER_WECHAT_MP,
        ]);
        $this->assertDatabaseMissing('user_identities', [
            'user_id' => $user->id,
            'provider' => 'wechat',
        ]);
        $this->assertDatabaseHas('user_identities', [
            'user_id' => $user->id,
            'provider' => 'phone',
        ]);

        $unbindLog = AuditLog::query()->where('action', 'user.unbind_wechat_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $unbindLog->admin_id);
        $this->assertSame($user->id, $unbindLog->target_id);
        $this->assertSame(2, $unbindLog->changes['unbound_count']);

        // 旧令牌访问被拒绝
        $this->withToken($tokenOne)->getJson('/api/v1/me')->assertStatus(401);
        $this->withToken($tokenTwo)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_admin_can_disable_and_enable_family_blocking_portal_and_api(): void
    {
        $seed = $this->seedFamilyWithMember('family-disable');
        $owner = $seed['owner'];
        $family = $seed['family'];
        $account = $this->createAccount($family, '现金', 'cash', 100000);
        $category = $this->createCategory($family, '餐饮', 'expense');
        $admin = $this->makeAdmin();
        $token = $owner->createToken('wechat-mini-program')->plainTextToken;

        $this->actingAs($owner, 'web')
            ->get("/portal/families/{$family->id}")
            ->assertOk();

        $this->withToken($token)
            ->getJson("/api/v1/families/{$family->id}/accounts")
            ->assertOk();

        $this->actingAs($admin, 'admin');

        Livewire::test(ListFamilies::class)
            ->callTableAction('disable', $family)
            ->assertNotified('家庭已停用');

        $this->assertNotNull($family->fresh()->disabled_at);

        $disableLog = AuditLog::query()->where('action', 'family.disable_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $disableLog->admin_id);
        $this->assertNull($disableLog->user_id);
        $this->assertSame($family->id, $disableLog->family_id);
        $this->assertSame('family', $disableLog->target_type);
        $this->assertSame($family->id, $disableLog->target_id);

        // 后台列表与详情显示禁用状态
        Livewire::test(ListFamilies::class)
            ->assertSee('已停用');
        Livewire::test(ViewFamily::class, ['record' => $family->getRouteKey()])
            ->assertSee('已停用');

        // 门户家庭页面被拒绝并提示中文
        $this->actingAs($owner->fresh(), 'web')
            ->get("/portal/families/{$family->id}")
            ->assertForbidden()
            ->assertSee('该家庭已被停用，暂无法访问');

        // 门户首页不再跳转到已停用家庭
        $this->actingAs($owner->fresh(), 'web')
            ->get('/portal')
            ->assertOk()
            ->assertSee('当前家庭已被停用，暂无法访问');

        // API 家庭访问被拒绝并提示中文
        $this->withToken($token)
            ->getJson("/api/v1/families/{$family->id}/accounts")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '该家庭已被停用，暂无法访问');

        $this->withToken($token)
            ->postJson("/api/v1/families/{$family->id}/transactions", [
                'type' => 'expense',
                'amount_cents' => 1000,
                'account_id' => $account->id,
                'category_id' => $category->id,
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '该家庭已被停用，暂无法访问');

        // 恢复家庭（详情页动作）
        $this->actingAs($admin, 'admin');
        Livewire::test(ViewFamily::class, ['record' => $family->getRouteKey()])
            ->callAction('enable')
            ->assertNotified('家庭已恢复');

        $this->assertNull($family->fresh()->disabled_at);

        $enableLog = AuditLog::query()->where('action', 'family.enable_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $enableLog->admin_id);
        $this->assertSame($family->id, $enableLog->target_id);

        // 恢复后门户与 API 可用
        $this->actingAs($owner->fresh(), 'web')
            ->get("/portal/families/{$family->id}")
            ->assertOk();

        $this->withToken($token)
            ->getJson("/api/v1/families/{$family->id}/accounts")
            ->assertOk();
    }

    public function test_admin_can_transfer_family_owner_with_audit_log(): void
    {
        $seed = $this->seedFamilyWithMember('transfer');
        $owner = $seed['owner'];
        $member = $seed['member'];
        $family = $seed['family'];
        $outsider = $this->makePortalUser('外部用户', 'disposition-outsider@example.com');
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin');

        // 只能选择该家庭现有成员
        Livewire::test(ListFamilies::class)
            ->callTableAction('transfer', $family, data: ['user_id' => $outsider->id])
            ->assertHasTableActionErrors(['user_id' => '只能选择该家庭现有成员']);

        $this->assertSame($owner->id, $family->fresh()->owner_id);

        Livewire::test(ListFamilies::class)
            ->callTableAction('transfer', $family, data: ['user_id' => $member->id])
            ->assertNotified('家庭创建者已转让');

        $family->refresh();
        $this->assertSame($member->id, $family->owner_id);

        $membership = $family->members()->where('user_id', $member->id)->first();
        $this->assertSame('admin', $membership->role);

        $log = AuditLog::query()->where('action', 'family.transfer_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertNull($log->user_id);
        $this->assertSame($family->id, $log->family_id);
        $this->assertSame('family', $log->target_type);
        $this->assertSame($family->id, $log->target_id);
        $this->assertSame($owner->id, $log->changes['owner_id']['from']);
        $this->assertSame($member->id, $log->changes['owner_id']['to']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'family.transfer']);

        // 再次转让给已是创建者的用户应拒绝
        Livewire::test(ViewFamily::class, ['record' => $family->getRouteKey()])
            ->callAction('transfer', data: ['user_id' => $member->id])
            ->assertNotified('转让失败');

        $this->assertSame($member->id, $family->fresh()->owner_id);
    }

    public function test_admin_can_dissolve_family_and_keeps_audit_logs(): void
    {
        $seed = $this->seedFamilyWithMember('dissolve');
        $owner = $seed['owner'];
        $member = $seed['member'];
        $family = $seed['family'];
        $account = $this->createAccount($family, '现金', 'cash', 50000);
        $category = $this->createCategory($family, '餐饮', 'expense');
        $transaction = Transaction::create([
            'family_id' => $family->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'member_id' => $owner->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => 1000,
            'occurred_at' => now()->subDay(),
            'note' => '测试流水',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
        $existingLog = AuditLogService::record(
            (int) $family->id,
            (int) $owner->id,
            'member.join',
            'user',
            (int) $member->id,
            ['role' => 'member'],
            '127.0.0.1',
        );
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin');

        Livewire::test(ListFamilies::class)
            ->callTableAction('dissolve', $family)
            ->assertNotified('家庭已解散');

        $this->assertDatabaseMissing('families', ['id' => $family->id]);
        $this->assertDatabaseMissing('family_members', ['family_id' => $family->id]);
        $this->assertDatabaseMissing('accounts', ['family_id' => $family->id]);
        $this->assertDatabaseMissing('categories', ['family_id' => $family->id]);
        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);

        $this->assertDatabaseHas('audit_logs', ['id' => $existingLog->id]);

        $log = AuditLog::query()->where('action', 'family.dissolve_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertNull($log->user_id);
        $this->assertSame($family->id, $log->family_id);
        $this->assertSame('family', $log->target_type);
        $this->assertSame($family->id, $log->target_id);
        $this->assertSame('测试家庭', $log->changes['name']);
        $this->assertSame($owner->id, $log->changes['owner_id']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'family.dissolve']);
    }

    public function test_guest_and_non_admin_cannot_access_disposition_management(): void
    {
        $seed = $this->seedFamilyWithMember('access');
        $loginUrl = route('filament.admin.auth.login');

        $this->get('/admin/users')->assertRedirect($loginUrl);
        $this->get('/admin/families')->assertRedirect($loginUrl);

        $portalUser = $this->makePortalUser('普通用户', 'disposition-portal@example.com');
        $this->actingAs($portalUser, 'web')
            ->get('/admin/users')
            ->assertRedirect($loginUrl);

        $this->actingAs($portalUser, 'web')
            ->get('/admin/families')
            ->assertRedirect($loginUrl);

        $this->app['auth']->forgetGuards();

        $this->actingAs($portalUser, 'admin')
            ->get('/admin/users')
            ->assertForbidden();
        $this->actingAs($portalUser, 'admin')
            ->get('/admin/families')
            ->assertForbidden();
    }
}
