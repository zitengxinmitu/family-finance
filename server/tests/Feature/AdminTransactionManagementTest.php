<?php

namespace Tests\Feature;

use App\Filament\Resources\TransactionResource;
use App\Filament\Resources\TransactionResource\Pages\EditTransaction;
use App\Filament\Resources\TransactionResource\Pages\ListTransactions;
use App\Filament\Resources\TransactionResource\Pages\ViewTransaction;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\File;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Support\BusinessException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminTransactionManagementTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $email = 'tx-admin@example.com'): Admin
    {
        return Admin::create([
            'name' => '运营管理员',
            'email' => $email,
            'password' => 'admin-secret-123',
        ]);
    }

    private function makeUserWithEmail(string $name, string $email, string $password = 'secret123'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
    }

    /**
     * @return array{owner: User, member: User, family: Family, account: Account, account2: Account, expense: Category, expense2: Category, income: Category}
     */
    private function seedFamily(string $name = '张家', string $prefix = 'a'): array
    {
        $owner = $this->makeUserWithEmail($name.'创建者', "tx-owner-{$prefix}@example.com");
        $member = $this->makeUserWithEmail($name.'成员', "tx-member-{$prefix}@example.com");
        $family = $this->createFamilyAs($owner, $name);
        $this->addMember($family, $member, 'member');

        $account = $this->createAccount($family, $name.'现金', 'cash', 100000);
        $account2 = $this->createAccount($family, $name.'银行卡', 'bank', 50000);
        $expense = $this->createCategory($family, $name.'餐饮', Category::TYPE_EXPENSE);
        $expense2 = $this->createCategory($family, $name.'交通', Category::TYPE_EXPENSE);
        $income = $this->createCategory($family, $name.'工资', Category::TYPE_INCOME);

        return [
            'owner' => $owner,
            'member' => $member,
            'family' => $family,
            'account' => $account,
            'account2' => $account2,
            'expense' => $expense,
            'expense2' => $expense2,
            'income' => $income,
        ];
    }

    private function makeTransaction(array $seed, array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'family_id' => $seed['family']->id,
            'account_id' => $seed['account']->id,
            'to_account_id' => null,
            'category_id' => $seed['expense']->id,
            'member_id' => $seed['owner']->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => 5000,
            'occurred_at' => now()->subDay(),
            'note' => '示例流水',
            'created_by' => $seed['owner']->id,
            'updated_by' => $seed['owner']->id,
        ], $overrides));
    }

    public function test_admin_can_list_and_filter_transactions_across_families(): void
    {
        $familyA = $this->seedFamily('甲家庭', 'list-a');
        $familyB = $this->seedFamily('乙家庭', 'list-b');
        $admin = $this->makeAdmin();

        $income = $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_INCOME,
            'category_id' => $familyA['income']->id,
            'member_id' => $familyA['owner']->id,
            'amount_cents' => 15000,
            'occurred_at' => '2026-12-01 10:00:00',
            'note' => '甲工资入账',
        ]);
        $expense = $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $familyA['expense']->id,
            'member_id' => $familyA['member']->id,
            'amount_cents' => 5000,
            'occurred_at' => '2026-12-10 12:00:00',
            'note' => '甲聚餐支出',
        ]);
        $transfer = $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_TRANSFER,
            'account_id' => $familyA['account']->id,
            'to_account_id' => $familyA['account2']->id,
            'category_id' => null,
            'amount_cents' => 20000,
            'occurred_at' => '2026-12-15 09:00:00',
            'note' => '甲内部转账',
        ]);
        $otherFamily = $this->makeTransaction($familyB, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $familyB['expense']->id,
            'member_id' => $familyB['owner']->id,
            'amount_cents' => 8000,
            'occurred_at' => '2026-12-05 08:00:00',
            'note' => '乙家庭支出',
        ]);

        $this->actingAs($admin, 'admin');

        $this->get('/admin/transactions')
            ->assertOk()
            ->assertSee('流水管理')
            ->assertSee('导出 CSV');

        Livewire::test(ListTransactions::class)
            ->assertCanSeeTableRecords([$income, $expense, $transfer, $otherFamily])
            ->filterTable('family_id', $familyA['family']->id)
            ->assertCanSeeTableRecords([$income, $expense, $transfer])
            ->assertCanNotSeeTableRecords([$otherFamily])
            ->resetTableFilters()
            ->filterTable('member_id', $familyA['member']->id)
            ->assertCanSeeTableRecords([$expense])
            ->assertCanNotSeeTableRecords([$income, $otherFamily])
            ->resetTableFilters()
            ->filterTable('type', Transaction::TYPE_INCOME)
            ->assertCanSeeTableRecords([$income])
            ->assertCanNotSeeTableRecords([$expense, $transfer, $otherFamily])
            ->resetTableFilters()
            ->filterTable('category_id', $familyA['expense']->id)
            ->assertCanSeeTableRecords([$expense])
            ->assertCanNotSeeTableRecords([$income, $otherFamily])
            ->resetTableFilters()
            ->filterTable('account_id', $familyA['account2']->id)
            ->assertCanSeeTableRecords([$transfer])
            ->assertCanNotSeeTableRecords([$income, $expense, $otherFamily])
            ->resetTableFilters()
            ->filterTable('occurred_range', ['from' => '2026-12-09', 'until' => '2026-12-11'])
            ->assertCanSeeTableRecords([$expense])
            ->assertCanNotSeeTableRecords([$income, $transfer, $otherFamily])
            ->resetTableFilters()
            ->filterTable('amount_range', ['min' => '100', 'max' => '160'])
            ->assertCanSeeTableRecords([$income])
            ->assertCanNotSeeTableRecords([$expense, $transfer, $otherFamily])
            ->resetTableFilters()
            ->filterTable('keyword', ['q' => '聚餐'])
            ->assertCanSeeTableRecords([$expense])
            ->assertCanNotSeeTableRecords([$income, $transfer, $otherFamily])
            ->resetTableFilters()
            ->filterTable('keyword', ['q' => '乙家庭'])
            ->assertCanSeeTableRecords([$otherFamily])
            ->assertCanNotSeeTableRecords([$income, $expense, $transfer]);
    }

    public function test_admin_can_view_transaction_detail_with_readonly_attachments(): void
    {
        $seed = $this->seedFamily('张家', 'detail');
        $admin = $this->makeAdmin();
        $transaction = $this->makeTransaction($seed, [
            'amount_cents' => 12345,
            'occurred_at' => '2026-12-10 12:30:00',
            'note' => '详情备注',
        ]);

        $file = File::create([
            'family_id' => $seed['family']->id,
            'user_id' => $seed['owner']->id,
            'disk' => 'local',
            'path' => 'attachments/detail.txt',
            'mime' => 'text/plain',
            'size' => 2048,
            'original_name' => '消费凭证.txt',
        ]);
        $transaction->attachments()->attach($file->id);

        $this->actingAs($admin, 'admin');

        $this->get("/admin/transactions/{$transaction->id}")
            ->assertOk()
            ->assertSee('流水信息')
            ->assertSee('详情备注')
            ->assertSee('张家')
            ->assertSee('张家现金')
            ->assertSee('张家餐饮')
            ->assertSee('¥123.45')
            ->assertSee('关联附件（只读）')
            ->assertSee('消费凭证.txt');

        Livewire::test(ViewTransaction::class, ['record' => $transaction->getRouteKey()])
            ->assertOk()
            ->assertSee('详情备注')
            ->assertSee('消费凭证.txt')
            ->assertDontSee('上传附件');
    }

    public function test_admin_can_correct_transaction_and_writes_audit_log(): void
    {
        $seed = $this->seedFamily('张家', 'correct');
        $admin = $this->makeAdmin();
        $transaction = $this->makeTransaction($seed, [
            'amount_cents' => 5000,
            'note' => '旧备注',
            'occurred_at' => '2026-12-10 12:00:00',
        ]);

        $this->actingAs($admin, 'admin');

        Livewire::test(EditTransaction::class, ['record' => $transaction->getRouteKey()])
            ->assertFormSet(['amount_yuan' => '50.00', 'note' => '旧备注'])
            ->fillForm([
                'amount_yuan' => '66.60',
                'account_id' => $seed['account2']->id,
                'category_id' => $seed['expense2']->id,
                'member_id' => $seed['member']->id,
                'occurred_at' => '2026-12-12 08:30:00',
                'note' => '更正后备注',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $transaction->refresh();
        $this->assertSame(6660, $transaction->amount_cents);
        $this->assertSame($seed['account2']->id, $transaction->account_id);
        $this->assertSame($seed['expense2']->id, $transaction->category_id);
        $this->assertSame($seed['member']->id, $transaction->member_id);
        $this->assertSame(Transaction::TYPE_EXPENSE, $transaction->type);
        $this->assertSame('更正后备注', $transaction->note);
        $this->assertSame('2026-12-12 08:30', $transaction->occurred_at->format('Y-m-d H:i'));
        $this->assertSame($seed['member']->id, $transaction->updated_by);

        $log = AuditLog::query()->where('action', 'transaction.update_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertNull($log->user_id);
        $this->assertSame($seed['family']->id, $log->family_id);
        $this->assertSame('transaction', $log->target_type);
        $this->assertSame($transaction->id, $log->target_id);
        $this->assertSame($seed['family']->id, $log->changes['family_id']);
        $this->assertSame(5000, $log->changes['before']['amount_cents']);
        $this->assertSame(6660, $log->changes['after']['amount_cents']);
        $this->assertSame('旧备注', $log->changes['before']['note']);
        $this->assertSame('更正后备注', $log->changes['after']['note']);
        $this->assertSame($seed['account']->id, $log->changes['before']['account_id']);
        $this->assertSame($seed['account2']->id, $log->changes['after']['account_id']);
        $this->assertSame($seed['owner']->id, $log->changes['before']['member_id']);
        $this->assertSame($seed['member']->id, $log->changes['after']['member_id']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'transaction.update']);
    }

    public function test_admin_correction_validation_failures_and_cross_family_ownership(): void
    {
        $familyA = $this->seedFamily('甲家庭', 'valid-a');
        $familyB = $this->seedFamily('乙家庭', 'valid-b');
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin');

        $expense = $this->makeTransaction($familyA, [
            'amount_cents' => 10000,
            'note' => '待更正支出',
        ]);

        $refund = $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_REFUND,
            'related_transaction_id' => $expense->id,
            'amount_cents' => 6000,
            'note' => '退款',
        ]);

        // 退款金额超过原支出可退金额
        Livewire::test(EditTransaction::class, ['record' => $refund->getRouteKey()])
            ->fillForm([
                'amount_yuan' => '120.00',
                'account_id' => $familyA['account']->id,
                'member_id' => $familyA['owner']->id,
                'occurred_at' => '2026-12-10 12:00:00',
                'note' => '超额退款',
            ])
            ->call('save')
            ->assertNotified('更正失败');

        $this->assertSame(6000, $refund->fresh()->amount_cents);
        $this->assertSame('退款', $refund->fresh()->note);

        // 原支出金额不能小于已退款金额
        Livewire::test(EditTransaction::class, ['record' => $expense->getRouteKey()])
            ->fillForm([
                'amount_yuan' => '50.00',
                'account_id' => $familyA['account']->id,
                'category_id' => $familyA['expense']->id,
                'member_id' => $familyA['owner']->id,
                'occurred_at' => '2026-12-10 12:00:00',
                'note' => '待更正支出',
            ])
            ->call('save')
            ->assertNotified('更正失败');

        $this->assertSame(10000, $expense->fresh()->amount_cents);

        // 跨家庭账户/分类/成员校验（表单层）
        Livewire::test(EditTransaction::class, ['record' => $expense->getRouteKey()])
            ->fillForm(['account_id' => $familyB['account']->id])
            ->call('save')
            ->assertHasFormErrors(['account_id' => '账户不存在或不属于所选家庭']);

        Livewire::test(EditTransaction::class, ['record' => $expense->getRouteKey()])
            ->fillForm(['category_id' => $familyB['expense']->id])
            ->call('save')
            ->assertHasFormErrors(['category_id' => '分类不存在、不属于所选家庭或与流水类型不匹配']);

        Livewire::test(EditTransaction::class, ['record' => $expense->getRouteKey()])
            ->fillForm(['member_id' => $familyB['owner']->id])
            ->call('save')
            ->assertHasFormErrors(['member_id' => '成员不存在或不属于所选家庭']);

        // 跨家庭归属校验（Service 层）
        try {
            TransactionService::updateByAdmin($expense, $admin, ['account_id' => $familyB['account']->id]);
            $this->fail('Service 应拒绝跨家庭账户');
        } catch (BusinessException $e) {
            $this->assertSame('账户不存在或不属于所选家庭', $e->getMessage());
        }

        try {
            TransactionService::updateByAdmin($expense, $admin, ['category_id' => $familyB['expense']->id]);
            $this->fail('Service 应拒绝跨家庭分类');
        } catch (BusinessException $e) {
            $this->assertSame('分类不存在或不属于所选家庭', $e->getMessage());
        }

        try {
            TransactionService::updateByAdmin($expense, $admin, ['member_id' => $familyB['owner']->id]);
            $this->fail('Service 应拒绝跨家庭成员');
        } catch (BusinessException $e) {
            $this->assertSame('成员不存在或不属于所选家庭', $e->getMessage());
        }

        $this->assertSame(10000, $expense->fresh()->amount_cents);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_adjustment_transaction_cannot_be_edited_or_deleted(): void
    {
        $seed = $this->seedFamily('张家', 'adjust');
        $admin = $this->makeAdmin();
        $adjustment = $this->makeTransaction($seed, [
            'type' => Transaction::TYPE_ADJUSTMENT,
            'category_id' => null,
            'amount_cents' => 2500,
            'note' => '对账调整',
        ]);
        $normal = $this->makeTransaction($seed, [
            'amount_cents' => 3000,
            'note' => '普通支出',
        ]);

        $this->actingAs($admin, 'admin');

        $this->assertFalse(TransactionResource::canEdit($adjustment));
        $this->assertFalse(TransactionResource::canDelete($adjustment));
        $this->assertTrue(TransactionResource::canEdit($normal));
        $this->assertTrue(TransactionResource::canDelete($normal));

        $this->get("/admin/transactions/{$adjustment->id}/edit")->assertForbidden();

        Livewire::test(ListTransactions::class)
            ->assertTableActionHidden('edit', $adjustment)
            ->assertTableActionHidden('delete', $adjustment)
            ->assertTableActionVisible('edit', $normal)
            ->assertTableActionVisible('delete', $normal);

        try {
            TransactionService::updateByAdmin($adjustment, $admin, ['note' => '尝试修改']);
            $this->fail('对账调整流水不应允许修改');
        } catch (BusinessException $e) {
            $this->assertSame('对账调整流水不可通过此接口修改', $e->getMessage());
        }

        try {
            TransactionService::deleteByAdmin($adjustment, $admin);
            $this->fail('对账调整流水不应允许删除');
        } catch (BusinessException $e) {
            $this->assertSame('对账调整流水不可通过此接口删除', $e->getMessage());
        }

        $this->assertSame('对账调整', $adjustment->fresh()->note);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_admin_can_soft_delete_transaction_and_writes_audit_log(): void
    {
        $seed = $this->seedFamily('张家', 'delete');
        $admin = $this->makeAdmin();
        $transaction = $this->makeTransaction($seed, [
            'amount_cents' => 4200,
            'note' => '待删除流水',
        ]);

        $this->actingAs($admin, 'admin');

        Livewire::test(ListTransactions::class)
            ->callTableAction('delete', $transaction)
            ->assertNotified('流水已删除')
            ->assertCanNotSeeTableRecords([$transaction]);

        $this->assertSoftDeleted('transactions', ['id' => $transaction->id]);

        $log = AuditLog::query()->where('action', 'transaction.delete_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertNull($log->user_id);
        $this->assertSame($seed['family']->id, $log->family_id);
        $this->assertSame('transaction', $log->target_type);
        $this->assertSame($transaction->id, $log->target_id);
        $this->assertSame(4200, $log->changes['before']['amount_cents']);
        $this->assertSame('待删除流水', $log->changes['before']['note']);
        $this->assertSame(Transaction::TYPE_EXPENSE, $log->changes['before']['type']);
    }

    public function test_admin_cannot_delete_expense_with_refunds(): void
    {
        $seed = $this->seedFamily('张家', 'delete-refund');
        $admin = $this->makeAdmin();

        $expense = $this->makeTransaction($seed, ['amount_cents' => 10000]);
        $this->makeTransaction($seed, [
            'type' => Transaction::TYPE_REFUND,
            'related_transaction_id' => $expense->id,
            'amount_cents' => 3000,
        ]);

        $this->actingAs($admin, 'admin');

        Livewire::test(ListTransactions::class)
            ->callTableAction('delete', $expense)
            ->assertNotified('删除失败');

        $this->assertNotSoftDeleted('transactions', ['id' => $expense->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'transaction.delete_by_admin']);
    }

    public function test_admin_can_export_filtered_transactions_as_csv(): void
    {
        $familyA = $this->seedFamily('甲家庭', 'csv-a');
        $familyB = $this->seedFamily('乙家庭', 'csv-b');
        $admin = $this->makeAdmin();

        $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $familyA['expense']->id,
            'member_id' => $familyA['member']->id,
            'amount_cents' => 5000,
            'occurred_at' => '2026-12-10 12:00:00',
            'note' => '甲聚餐支出',
        ]);
        $this->makeTransaction($familyB, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $familyB['expense']->id,
            'amount_cents' => 8000,
            'occurred_at' => '2026-12-05 08:00:00',
            'note' => '乙家庭支出',
        ]);

        $this->actingAs($admin, 'admin');

        $component = Livewire::test(ListTransactions::class)
            ->filterTable('family_id', $familyA['family']->id)
            ->callTableAction('exportCsv');

        $component->assertFileDownloaded();

        $download = data_get($component->effects, 'download');
        $this->assertStringStartsWith('transactions-', $download['name']);
        $this->assertStringEndsWith('.csv', $download['name']);
        $this->assertStringStartsWith('text/csv', $download['contentType']);

        $content = base64_decode($download['content']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $withoutBom = substr($content, 3);
        $lines = array_values(array_filter(explode("\n", $withoutBom), fn ($line) => $line !== ''));
        $this->assertCount(2, $lines);

        $headers = str_getcsv($lines[0], ',', '"', '');
        $this->assertSame(
            ['ID', '家庭', '成员', '类型', '金额（元）', '分类', '账户', '备注', '发生时间', '创建时间'],
            $headers,
        );

        $row = str_getcsv($lines[1], ',', '"', '');
        $this->assertSame('甲家庭', $row[1]);
        $this->assertSame('甲家庭成员', $row[2]);
        $this->assertSame('支出', $row[3]);
        $this->assertSame('50.00', $row[4]);
        $this->assertSame('甲家庭餐饮', $row[5]);
        $this->assertSame('甲家庭现金', $row[6]);
        $this->assertSame('甲聚餐支出', $row[7]);
        $this->assertStringContainsString('2026-12-10 12:00:00', $row[8]);

        $this->assertStringNotContainsString('乙家庭', $withoutBom);
        $this->assertStringNotContainsString('乙家庭支出', $withoutBom);
    }

    public function test_guest_and_non_admin_cannot_access_transaction_management(): void
    {
        $seed = $this->seedFamily('张家', 'access');
        $transaction = $this->makeTransaction($seed);
        $loginUrl = route('filament.admin.auth.login');

        $this->get('/admin/transactions')->assertRedirect($loginUrl);
        $this->get("/admin/transactions/{$transaction->id}")->assertRedirect($loginUrl);
        $this->get("/admin/transactions/{$transaction->id}/edit")->assertRedirect($loginUrl);

        $portalUser = $this->makeUserWithEmail('普通用户', 'tx-portal-user@example.com');
        $this->actingAs($portalUser, 'web')
            ->get('/admin/transactions')
            ->assertRedirect($loginUrl);

        $this->app['auth']->forgetGuards();

        $this->actingAs($portalUser, 'admin')
            ->get('/admin/transactions')
            ->assertForbidden();
    }
}
