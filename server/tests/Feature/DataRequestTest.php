<?php

namespace Tests\Feature;

use App\Filament\Resources\DataRequestResource\Pages\ListDataRequests;
use App\Filament\Resources\DataRequestResource\Pages\ViewDataRequest;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Auth\Models\DataRequest;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Auth\Services\DataRequestService;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class DataRequestTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'data-request'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "data-request-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function makePortalUser(string $name, string $email, string $password = 'user-secret-123'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
    }

    private function resetAuth(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    public function test_data_request_permissions_matrix(): void
    {
        $this->assertTrue(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'perm-super'), AdminPermissions::MANAGE_DATA_REQUESTS));
        $this->assertTrue(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_OPERATOR, 'perm-operator'), AdminPermissions::MANAGE_DATA_REQUESTS));
        $this->assertFalse(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_FINANCE, 'perm-finance'), AdminPermissions::MANAGE_DATA_REQUESTS));
        $this->assertFalse(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_READ_ONLY, 'perm-readonly'), AdminPermissions::MANAGE_DATA_REQUESTS));

        foreach ([Admin::ROLE_SUPER_ADMIN, Admin::ROLE_OPERATOR] as $role) {
            $this->resetAuth();
            $admin = $this->makeAdmin($role, 'access-'.$role);
            $this->actingAs($admin, 'admin');
            $this->get('/admin/data-requests')->assertOk();
        }

        foreach ([Admin::ROLE_FINANCE, Admin::ROLE_READ_ONLY] as $role) {
            $this->resetAuth();
            $admin = $this->makeAdmin($role, 'deny-'.$role);
            $this->actingAs($admin, 'admin');
            $this->get('/admin/data-requests')
                ->assertForbidden()
                ->assertSee('无权限执行此操作');
        }

    }

    public function test_guest_and_portal_user_cannot_access_admin_data_requests(): void
    {
        $this->get('/admin/data-requests')->assertRedirect(route('filament.admin.auth.login'));

        $portalUser = $this->makePortalUser('门户用户', 'portal-denied@example.com');
        $this->actingAs($portalUser, 'web');
        $this->get('/admin/data-requests')->assertRedirect(route('filament.admin.auth.login'));
        $this->get('/portal/data-requests')->assertOk();
    }

    public function test_portal_user_can_submit_export_and_delete_requests_and_only_sees_own(): void
    {
        $userA = $this->makePortalUser('用户甲', 'user-a@example.com');
        $familyA = $this->createFamilyAs($userA, '甲家庭');

        $this->actingAs($userA, 'web');

        $this->get('/portal/data-requests')
            ->assertOk()
            ->assertSee('系统不会自动删除你的任何数据');

        $this->post('/portal/data-requests', [
            'type' => 'export',
            'family_id' => $familyA->id,
            'reason' => '导出我的个人数据',
        ])->assertRedirect(route('portal.data-requests.index'));

        $this->assertDatabaseHas('data_requests', [
            'user_id' => $userA->id,
            'family_id' => $familyA->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '导出我的个人数据',
        ]);

        $this->post('/portal/data-requests', [
            'type' => 'delete',
            'reason' => '申请删除我的数据',
        ])->assertRedirect(route('portal.data-requests.index'))
            ->assertSessionHas('success', fn (string $message): bool => str_contains($message, '不会自动删除'));

        $this->assertDatabaseHas('data_requests', [
            'user_id' => $userA->id,
            'family_id' => null,
            'type' => DataRequest::TYPE_DELETE,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '申请删除我的数据',
        ]);

        $this->get('/portal/data-requests')
            ->assertOk()
            ->assertSee('导出我的个人数据')
            ->assertSee('申请删除我的数据')
            ->assertSee('待受理')
            ->assertSee('系统不会自动删除数据');

        // 校验失败返回中文错误
        $this->from('/portal/data-requests')->post('/portal/data-requests', [
            'type' => 'invalid',
            'reason' => '',
        ])->assertRedirect('/portal/data-requests')->assertSessionHasErrors(['type', 'reason']);

        // 其他用户只能看到自己的申请
        $userB = $this->makePortalUser('用户乙', 'user-b@example.com');
        $this->resetAuth();
        $this->actingAs($userB, 'web');

        $firstRequest = DataRequest::query()->where('user_id', $userA->id)->firstOrFail();

        $this->get('/portal/data-requests')
            ->assertOk()
            ->assertDontSee('导出我的个人数据')
            ->assertDontSee('申请删除我的数据')
            ->assertSee('暂无数据申请记录');

        $this->get(route('portal.data-requests.download', ['dataRequest' => $firstRequest->id]))
            ->assertForbidden()
            ->assertSee('无权下载该导出文件');
    }

    public function test_service_rejects_invalid_submissions_and_foreign_family(): void
    {
        $owner = $this->makePortalUser('家庭所有者', 'owner-validation@example.com');
        $family = $this->createFamilyAs($owner, '校验家庭');
        $outsider = $this->makePortalUser('外部用户', 'outsider-validation@example.com');

        try {
            DataRequestService::submit($owner, ['type' => 'invalid', 'reason' => '测试']);
            $this->fail('无效类型应抛出异常');
        } catch (BusinessException $e) {
            $this->assertSame('申请类型无效', $e->getMessage());
        }

        try {
            DataRequestService::submit($owner, ['type' => 'export', 'reason' => '   ']);
            $this->fail('空原因应抛出异常');
        } catch (BusinessException $e) {
            $this->assertSame('请填写申请原因', $e->getMessage());
        }

        try {
            DataRequestService::submit($outsider, [
                'type' => 'export',
                'reason' => '非成员家庭',
                'family_id' => $family->id,
            ]);
            $this->fail('非成员家庭应抛出异常');
        } catch (BusinessException $e) {
            $this->assertSame('所选家庭不存在或你不属于该家庭', $e->getMessage());
        }
    }

    public function test_admin_list_filters_and_view_detail(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'filters');
        $this->actingAs($admin, 'admin');

        $userA = $this->makePortalUser('筛选用户甲', 'filter-a@example.com');
        $userB = $this->makePortalUser('筛选用户乙', 'filter-b@example.com');

        $exportRequest = DataRequest::create([
            'user_id' => $userA->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '甲的导出申请',
        ]);
        $deleteRequest = DataRequest::create([
            'user_id' => $userB->id,
            'type' => DataRequest::TYPE_DELETE,
            'status' => DataRequest::STATUS_PROCESSING,
            'reason' => '乙的删除申请',
        ]);

        Livewire::test(ListDataRequests::class)
            ->assertCanSeeTableRecords([$exportRequest, $deleteRequest])
            ->filterTable('type', DataRequest::TYPE_DELETE)
            ->assertCanSeeTableRecords([$deleteRequest])
            ->assertCanNotSeeTableRecords([$exportRequest]);

        Livewire::test(ListDataRequests::class)
            ->filterTable('status', DataRequest::STATUS_PENDING)
            ->assertCanSeeTableRecords([$exportRequest])
            ->assertCanNotSeeTableRecords([$deleteRequest]);

        Livewire::test(ListDataRequests::class)
            ->filterTable('user_id', $userA->id)
            ->assertCanSeeTableRecords([$exportRequest])
            ->assertCanNotSeeTableRecords([$deleteRequest]);

        $this->get('/admin/data-requests/'.$exportRequest->id)
            ->assertOk()
            ->assertSee('甲的导出申请')
            ->assertSee('待受理');

        Livewire::test(ViewDataRequest::class, ['record' => $exportRequest->getRouteKey()])
            ->assertSee('甲的导出申请')
            ->assertSee('筛选用户甲');
    }

    public function test_admin_can_accept_reject_complete_export_and_delete_requests_with_audit(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'actions');
        $this->actingAs($admin, 'admin');

        $user = $this->makePortalUser('处理用户', 'handle-user@example.com');
        $family = $this->createFamilyAs($user, '处理家庭');
        $this->createAccount($family, '现金账户');
        $this->createCategory($family, '餐饮');
        $this->createTransaction($family, $user, 1200);

        // 受理 + 生成导出包 + 标记完成
        $exportRequest = DataRequest::create([
            'user_id' => $user->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '申请导出数据',
        ]);

        Livewire::test(ListDataRequests::class)
            ->callTableAction('accept', $exportRequest)
            ->assertNotified();

        $exportRequest->refresh();
        $this->assertSame(DataRequest::STATUS_PROCESSING, $exportRequest->status);
        $this->assertSame($admin->id, $exportRequest->handled_by_admin_id);
        $this->assertNotNull($exportRequest->handled_at);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => DataRequestService::AUDIT_ACTION,
            'target_type' => 'data_request',
            'target_id' => $exportRequest->id,
        ]);

        Livewire::test(ListDataRequests::class)
            ->callTableAction('generate_export', $exportRequest)
            ->assertNotified();

        $exportRequest->refresh();
        $this->assertNotNull($exportRequest->file_path);
        $this->assertStringStartsWith('data-exports/', $exportRequest->file_path);
        $this->assertTrue(Storage::disk('local')->exists($exportRequest->file_path));

        Livewire::test(ListDataRequests::class)
            ->callTableAction('complete', $exportRequest, data: ['admin_note' => '导出包已生成并交付'])
            ->assertNotified();

        $exportRequest->refresh();
        $this->assertSame(DataRequest::STATUS_COMPLETED, $exportRequest->status);
        $this->assertSame('导出包已生成并交付', $exportRequest->admin_note);

        $auditActions = AuditLog::query()
            ->where('action', DataRequestService::AUDIT_ACTION)
            ->where('target_id', $exportRequest->id)
            ->orderBy('id')
            ->get()
            ->map(fn (AuditLog $log): string => (string) ($log->changes['action'] ?? ''))
            ->all();
        $this->assertSame(['accept', 'generate_export', 'complete'], $auditActions);

        // 驳回需要备注
        $rejectRequest = DataRequest::create([
            'user_id' => $user->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '待驳回申请',
        ]);

        Livewire::test(ListDataRequests::class)
            ->callTableAction('reject', $rejectRequest, data: ['admin_note' => ''])
            ->assertNotified('操作失败');
        $this->assertSame(DataRequest::STATUS_PENDING, $rejectRequest->fresh()->status);

        Livewire::test(ListDataRequests::class)
            ->callTableAction('reject', $rejectRequest, data: ['admin_note' => '申请材料不完整，驳回'])
            ->assertNotified();

        $rejectRequest->refresh();
        $this->assertSame(DataRequest::STATUS_REJECTED, $rejectRequest->status);
        $this->assertSame('申请材料不完整，驳回', $rejectRequest->admin_note);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => DataRequestService::AUDIT_ACTION,
            'target_id' => $rejectRequest->id,
        ]);

        // 删除申请：必须填写人工处理结果备注，且不自动删除数据
        $deleteRequest = DataRequest::create([
            'user_id' => $user->id,
            'family_id' => $family->id,
            'type' => DataRequest::TYPE_DELETE,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '申请删除家庭数据',
        ]);

        Livewire::test(ListDataRequests::class)
            ->callTableAction('accept', $deleteRequest)
            ->assertNotified();
        $this->assertSame(DataRequest::STATUS_PROCESSING, $deleteRequest->fresh()->status);

        Livewire::test(ListDataRequests::class)
            ->callTableAction('complete', $deleteRequest, data: ['admin_note' => ''])
            ->assertNotified('操作失败');
        $this->assertSame(DataRequest::STATUS_PROCESSING, $deleteRequest->fresh()->status);

        Livewire::test(ListDataRequests::class)
            ->callTableAction('complete', $deleteRequest, data: ['admin_note' => '已人工核实并按要求处理，未自动删除数据'])
            ->assertNotified();

        $deleteRequest->refresh();
        $this->assertSame(DataRequest::STATUS_COMPLETED, $deleteRequest->status);
        $this->assertSame('已人工核实并按要求处理，未自动删除数据', $deleteRequest->admin_note);

        // 数据未被自动删除
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('families', ['id' => $family->id]);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_export_json_generation_download_permissions_and_sensitive_field_exclusion(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'export');
        $user = $this->makePortalUser('导出用户', 'export-user@example.com', 'my-login-password-123');
        $user->forceFill(['remember_token' => 'remember-secret-token-abc'])->save();

        UserIdentity::create([
            'user_id' => $user->id,
            'provider' => UserIdentity::PROVIDER_WECHAT_MP,
            'openid' => 'wx-openid-export',
            'credential' => 'wechat-session-key-secret-xyz',
        ]);

        $family = $this->createFamilyAs($user, '导出家庭');
        $otherMember = $this->makePortalUser('家庭成员', 'export-member@example.com');
        $this->addMember($family, $otherMember);
        $account = $this->createAccount($family, '银行卡', 'bank', 10000);
        $category = $this->createCategory($family, '餐饮');
        $transaction = $this->createTransaction($family, $user, 2500);
        Budget::create([
            'family_id' => $family->id,
            'period' => now()->format('Y-m'),
            'scope' => Budget::SCOPE_TOTAL,
            'category_id' => null,
            'amount_cents' => 50000,
        ]);

        $dataRequest = DataRequest::create([
            'user_id' => $user->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '导出个人数据',
        ]);

        $this->actingAs($admin, 'admin');
        Livewire::test(ListDataRequests::class)
            ->callTableAction('generate_export', $dataRequest)
            ->assertNotified();

        $dataRequest->refresh();
        $this->assertNotNull($dataRequest->file_path);
        $this->assertTrue(Storage::disk('local')->exists($dataRequest->file_path));

        $json = (string) Storage::disk('local')->get($dataRequest->file_path);
        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('export-user@example.com', $payload['user']['email']);
        $this->assertSame(
            ['id', 'name', 'email', 'phone', 'avatar', 'disabled_at', 'created_at', 'updated_at'],
            array_keys($payload['user']),
        );
        $this->assertCount(1, $payload['families']);
        $this->assertSame('导出家庭', $payload['families'][0]['name']);
        $this->assertCount(2, $payload['family_members']);
        $this->assertCount(1, $payload['accounts']);
        $this->assertSame($account->id, $payload['accounts'][0]['id']);
        $this->assertCount(1, $payload['categories']);
        $this->assertSame($category->id, $payload['categories'][0]['id']);
        $this->assertCount(1, $payload['transactions']);
        $this->assertSame($transaction->id, $payload['transactions'][0]['id']);
        $this->assertSame(2500, $payload['transactions'][0]['amount_cents']);
        $this->assertCount(1, $payload['budgets']);
        $this->assertSame(50000, $payload['budgets'][0]['amount_cents']);

        // 敏感字段排除
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('remember-secret-token-abc', $json);
        $this->assertStringNotContainsString('wechat-session-key-secret-xyz', $json);
        $this->assertStringNotContainsString('credential', $json);
        $this->assertStringNotContainsString('session_key', $json);
        $this->assertStringNotContainsString('my-login-password-123', $json);

        // 申请本人可下载
        $this->resetAuth();
        $this->actingAs($user, 'web');
        $download = $this->get(route('portal.data-requests.download', ['dataRequest' => $dataRequest->id]));
        $download->assertOk();
        $download->assertDownload(basename($dataRequest->file_path));
        $this->assertStringContainsString('export-user@example.com', (string) file_get_contents($download->getFile()->getPathname()));

        // 其他登录用户不可跨用户下载
        $this->resetAuth();
        $this->actingAs($otherMember, 'web');
        $this->get(route('portal.data-requests.download', ['dataRequest' => $dataRequest->id]))
            ->assertForbidden()
            ->assertSee('无权下载该导出文件');

        // 游客需先登录
        $this->resetAuth();
        $this->get(route('portal.data-requests.download', ['dataRequest' => $dataRequest->id]))
            ->assertRedirect(route('portal.login'));
    }

    public function test_export_generation_failure_keeps_status_and_returns_chinese_message(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'export-fail');
        $user = $this->makePortalUser('失败用户', 'export-fail-user@example.com');

        $dataRequest = DataRequest::create([
            'user_id' => $user->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '导出失败测试',
        ]);

        config(['filesystems.disks.local.root' => '/dev/null/impossible-export-root']);
        Storage::forgetDisk('local');

        try {
            DataRequestService::generateExport($dataRequest, $admin, '127.0.0.1');
            $this->fail('导出失败应抛出异常');
        } catch (BusinessException $e) {
            $this->assertSame('导出包生成失败，请稍后重试', $e->getMessage());
        }

        $dataRequest->refresh();
        $this->assertSame(DataRequest::STATUS_PENDING, $dataRequest->status);
        $this->assertNull($dataRequest->file_path);
        $this->assertNull($dataRequest->handled_by_admin_id);
        $this->assertNull($dataRequest->handled_at);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_delete_request_service_requires_note_and_complete_guards(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'service-guards');
        $user = $this->makePortalUser('服务测试用户', 'service-user@example.com');

        $deleteRequest = DataRequest::create([
            'user_id' => $user->id,
            'type' => DataRequest::TYPE_DELETE,
            'status' => DataRequest::STATUS_PROCESSING,
            'reason' => '删除申请',
        ]);

        try {
            DataRequestService::complete($deleteRequest, $admin, '   ');
            $this->fail('删除申请无备注应抛出异常');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('请填写人工处理结果备注', $e->getMessage());
        }
        $this->assertSame(DataRequest::STATUS_PROCESSING, $deleteRequest->fresh()->status);

        $exportRequest = DataRequest::create([
            'user_id' => $user->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PROCESSING,
            'reason' => '导出申请',
        ]);

        try {
            DataRequestService::complete($exportRequest, $admin, '备注');
            $this->fail('未生成导出包应抛出异常');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('请先生成导出包', $e->getMessage());
        }

        $pendingRequest = DataRequest::create([
            'user_id' => $user->id,
            'type' => DataRequest::TYPE_EXPORT,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => '驳回测试',
        ]);

        try {
            DataRequestService::reject($pendingRequest, $admin, '');
            $this->fail('无备注驳回应抛出异常');
        } catch (BusinessException $e) {
            $this->assertStringContainsString('请填写管理员备注', $e->getMessage());
        }

        // 删除申请完成后用户与家庭数据仍保留
        DataRequestService::complete($deleteRequest, $admin, '已人工处理');
        $this->assertSame(DataRequest::STATUS_COMPLETED, $deleteRequest->fresh()->status);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    private function createTransaction(Family $family, User $member, int $amountCents): Transaction
    {
        $account = $family->accounts()->first();

        if ($account === null) {
            $account = $this->createAccount($family, '默认账户');
        }

        $category = $family->categories()->first();

        if ($category === null) {
            $category = $this->createCategory($family, '默认分类');
        }

        return Transaction::create([
            'family_id' => $family->id,
            'account_id' => $account->id,
            'category_id' => $category->id,
            'member_id' => $member->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => $amountCents,
            'occurred_at' => now(),
            'note' => '数据申请测试流水',
            'created_by' => $member->id,
            'updated_by' => $member->id,
        ]);
    }
}
