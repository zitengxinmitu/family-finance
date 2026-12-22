<?php

namespace Tests\Feature;

use App\Filament\Pages\AdminBookkeeping;
use App\Filament\Resources\FamilyResource;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminBookkeepingTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $email = 'bookkeeping-admin@example.com'): Admin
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
     * @return array{owner: User, member: User, family: Family, account: Account, expense: Category, income: Category}
     */
    private function seedFamily(string $name = '张家', string $prefix = 'a'): array
    {
        $owner = $this->makeUserWithEmail($name.'创建者', "owner-{$prefix}@example.com");
        $member = $this->makeUserWithEmail($name.'成员', "member-{$prefix}@example.com");
        $family = $this->createFamilyAs($owner, $name);
        $this->addMember($family, $member, 'member');
        $account = $this->createAccount($family, $name.'现金', 'cash', 100000);
        $expense = $this->createCategory($family, $name.'餐饮', Category::TYPE_EXPENSE);
        $income = $this->createCategory($family, $name.'工资', Category::TYPE_INCOME);

        return [
            'owner' => $owner,
            'member' => $member,
            'family' => $family,
            'account' => $account,
            'expense' => $expense,
            'income' => $income,
        ];
    }

    private function validFormState(array $seed, array $overrides = []): array
    {
        return array_merge([
            'family_id' => $seed['family']->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_yuan' => '10.00',
            'account_id' => $seed['account']->id,
            'category_id' => $seed['expense']->id,
            'member_id' => $seed['owner']->id,
            'occurred_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'note' => '运营代记账',
        ], $overrides);
    }

    public function test_guest_and_non_admin_cannot_access_bookkeeping_page(): void
    {
        $loginUrl = route('filament.admin.auth.login');

        $this->get('/admin/bookkeeping')->assertRedirect($loginUrl);

        $portalUser = $this->makeUserWithEmail('普通用户', 'portal-user@example.com');
        $this->actingAs($portalUser, 'web')
            ->get('/admin/bookkeeping')
            ->assertRedirect($loginUrl);

        $this->app['auth']->forgetGuards();

        $this->actingAs($portalUser, 'admin')
            ->get('/admin/bookkeeping')
            ->assertForbidden();

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_admin_can_create_income_transaction_and_writes_audit_log(): void
    {
        $seed = $this->seedFamily('张家', 'income');
        $admin = $this->makeAdmin();

        $existing = Transaction::create([
            'family_id' => $seed['family']->id,
            'account_id' => $seed['account']->id,
            'category_id' => $seed['expense']->id,
            'member_id' => $seed['owner']->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => 5000,
            'occurred_at' => now()->subDay(),
            'note' => '既有流水',
            'created_by' => $seed['owner']->id,
            'updated_by' => $seed['owner']->id,
        ]);

        $occurredAt = now()->subMinutes(10)->startOfMinute();

        $this->actingAs($admin, 'admin');

        Livewire::test(AdminBookkeeping::class)
            ->assertFormFieldExists('family_id')
            ->assertFormFieldExists('type')
            ->assertFormFieldExists('amount_yuan')
            ->assertFormFieldExists('account_id')
            ->assertFormFieldExists('category_id')
            ->assertFormFieldExists('member_id')
            ->assertFormFieldExists('occurred_at')
            ->assertFormFieldExists('note')
            ->fillForm($this->validFormState($seed, [
                'type' => Transaction::TYPE_INCOME,
                'amount_yuan' => '123.45',
                'category_id' => $seed['income']->id,
                'member_id' => $seed['member']->id,
                'occurred_at' => $occurredAt->format('Y-m-d H:i:s'),
                'note' => '运营代记工资',
            ]))
            ->call('submit')
            ->assertHasNoFormErrors();

        $transaction = Transaction::query()
            ->where('type', Transaction::TYPE_INCOME)
            ->firstOrFail();

        $this->assertSame($seed['family']->id, $transaction->family_id);
        $this->assertSame(12345, $transaction->amount_cents);
        $this->assertSame($seed['account']->id, $transaction->account_id);
        $this->assertSame($seed['income']->id, $transaction->category_id);
        $this->assertSame($seed['member']->id, $transaction->member_id);
        $this->assertSame('运营代记工资', $transaction->note);
        $this->assertSame($occurredAt->format('Y-m-d H:i'), $transaction->occurred_at->format('Y-m-d H:i'));

        $log = AuditLog::query()->where('action', 'transaction.create_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertNull($log->user_id);
        $this->assertSame($seed['family']->id, $log->family_id);
        $this->assertSame('transaction', $log->target_type);
        $this->assertSame($transaction->id, $log->target_id);
        $this->assertSame($seed['family']->id, $log->changes['family_id']);
        $this->assertSame(Transaction::TYPE_INCOME, $log->changes['type']);
        $this->assertSame(12345, $log->changes['amount_cents']);
        $this->assertSame($seed['account']->id, $log->changes['account_id']);
        $this->assertSame($seed['income']->id, $log->changes['category_id']);
        $this->assertSame($seed['member']->id, $log->changes['member_id']);
        $this->assertSame('运营代记工资', $log->changes['note']);

        // 既有流水不被修改或删除
        $existing->refresh();
        $this->assertSame(5000, $existing->amount_cents);
        $this->assertSame('既有流水', $existing->note);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_admin_can_create_expense_transaction_with_default_owner_member(): void
    {
        $seed = $this->seedFamily('李家', 'expense');
        $admin = $this->makeAdmin();

        $occurredAt = now()->subMinutes(5)->startOfMinute();

        $this->actingAs($admin, 'admin');

        Livewire::test(AdminBookkeeping::class)
            ->fillForm([
                'family_id' => $seed['family']->id,
                'type' => Transaction::TYPE_EXPENSE,
                'amount_yuan' => '88.8',
                'account_id' => $seed['account']->id,
                'category_id' => $seed['expense']->id,
                'occurred_at' => $occurredAt->format('Y-m-d H:i:s'),
                'note' => '运营代记聚餐',
            ])
            ->call('submit')
            ->assertHasNoFormErrors();

        $transaction = Transaction::query()->firstOrFail();
        $this->assertSame(Transaction::TYPE_EXPENSE, $transaction->type);
        $this->assertSame(8880, $transaction->amount_cents);
        $this->assertSame($seed['owner']->id, $transaction->member_id);
        $this->assertSame($seed['owner']->id, $transaction->created_by);
        $this->assertSame($seed['owner']->id, $transaction->updated_by);
        $this->assertSame($seed['family']->id, $transaction->family_id);
        $this->assertSame($seed['account']->id, $transaction->account_id);
        $this->assertSame($seed['expense']->id, $transaction->category_id);
        $this->assertSame('运营代记聚餐', $transaction->note);
        $this->assertSame($occurredAt->format('Y-m-d H:i'), $transaction->occurred_at->format('Y-m-d H:i'));

        $log = AuditLog::query()->where('action', 'transaction.create_by_admin')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertNull($log->user_id);
        $this->assertSame($seed['family']->id, $log->family_id);
        $this->assertSame($transaction->id, $log->target_id);
        $this->assertSame(Transaction::TYPE_EXPENSE, $log->changes['type']);
        $this->assertSame(8880, $log->changes['amount_cents']);
        $this->assertSame($seed['owner']->id, $log->changes['member_id']);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_bookkeeping_validates_amount_cross_family_and_category_type(): void
    {
        $familyA = $this->seedFamily('甲家庭', 'a');
        $familyB = $this->seedFamily('乙家庭', 'b');
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin');

        $cases = [
            ['amount_yuan' => '0', 'field' => 'amount_yuan', 'message' => '金额必须大于 0'],
            ['amount_yuan' => '-5', 'field' => 'amount_yuan', 'message' => '金额必须大于 0'],
            ['amount_yuan' => '12.345', 'field' => 'amount_yuan', 'message' => '金额格式不正确，最多保留两位小数'],
            ['account_id' => $familyB['account']->id, 'field' => 'account_id', 'message' => '账户不存在、不属于所选家庭或已归档'],
            ['category_id' => $familyB['expense']->id, 'field' => 'category_id', 'message' => '分类不存在或不属于所选家庭'],
            ['type' => Transaction::TYPE_INCOME, 'category_id' => $familyA['expense']->id, 'field' => 'category_id', 'message' => '分类类型与收支类型不一致'],
            ['member_id' => $familyB['owner']->id, 'field' => 'member_id', 'message' => '成员不存在或不属于所选家庭'],
            ['occurred_at' => now()->addHour()->format('Y-m-d H:i:s'), 'field' => 'occurred_at', 'message' => '发生时间不能晚于当前时间'],
            ['type' => Transaction::TYPE_TRANSFER, 'field' => 'type', 'message' => '收支类型仅支持收入或支出'],
        ];

        foreach ($cases as $case) {
            $field = $case['field'];
            $message = $case['message'];
            unset($case['field'], $case['message']);

            Livewire::test(AdminBookkeeping::class)
                ->fillForm($this->validFormState($familyA, $case))
                ->call('submit')
                ->assertHasFormErrors([$field => $message]);
        }

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_bookkeeping_service_rejects_invalid_type_or_cross_family_member(): void
    {
        $familyA = $this->seedFamily('甲家庭', 'svc-a');
        $familyB = $this->seedFamily('乙家庭', 'svc-b');

        $payload = [
            'type' => Transaction::TYPE_TRANSFER,
            'amount_cents' => 1000,
            'account_id' => $familyA['account']->id,
            'category_id' => $familyA['expense']->id,
            'occurred_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'note' => '非法类型',
        ];

        try {
            TransactionService::createByAdmin($familyA['family'], $familyA['owner']->id, $payload);
            $this->fail('代记账应拒绝非收入/支出类型');
        } catch (\App\Support\BusinessException $e) {
            $this->assertSame('代记账仅支持收入或支出', $e->getMessage());
        }

        try {
            TransactionService::createByAdmin(
                $familyA['family'],
                $familyB['owner']->id,
                array_merge($payload, ['type' => Transaction::TYPE_EXPENSE]),
            );
            $this->fail('代记账应拒绝非本家庭成员');
        } catch (\App\Support\BusinessException $e) {
            $this->assertSame('成员不存在或不属于所选家庭', $e->getMessage());
        }

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_family_view_has_bookkeeping_entry_and_admin_navigation_contains_it(): void
    {
        $seed = $this->seedFamily('张家', 'nav');
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('代记账')
            ->assertSee('/admin/bookkeeping', false);

        $this->get(FamilyResource::getUrl('view', ['record' => $seed['family']]))
            ->assertOk()
            ->assertSee('代记账');

        $this->get(AdminBookkeeping::getUrl(['family_id' => $seed['family']->id]))
            ->assertOk()
            ->assertSee('代记账')
            ->assertSee('保存流水');
    }
}
