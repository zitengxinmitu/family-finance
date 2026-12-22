<?php

namespace Tests\Feature;

use App\Filament\Pages\ReportExport;
use App\Filament\Resources\FamilyResource\Pages\ListFamilies;
use App\Filament\Resources\ReconciliationResource;
use App\Filament\Resources\ReconciliationResource\Pages\ListReconciliations;
use App\Filament\Resources\ReconciliationResource\Pages\ViewReconciliation;
use App\Filament\Resources\TransactionResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Support\AdminPermissions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminReportReconciliationTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'report'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "report-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function makeUser(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'secret123',
        ]);
    }

    /**
     * @return array{owner: User, member: User, family: Family, account: Account, expense: Category, income: Category}
     */
    private function seedFamily(string $name, string $prefix): array
    {
        $owner = $this->makeUser($name.'创建者', "{$prefix}-owner@example.com");
        $member = $this->makeUser($name.'成员', "{$prefix}-member@example.com");
        $family = $this->createFamilyAs($owner, $name);
        $this->addMember($family, $member, 'member');

        $account = $this->createAccount($family, '现金', 'cash', 100000);
        $expense = $this->createCategory($family, '餐饮', Category::TYPE_EXPENSE);
        $income = $this->createCategory($family, '工资', Category::TYPE_INCOME);

        return compact('owner', 'member', 'family', 'account', 'expense', 'income');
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
            'occurred_at' => '2026-12-10 12:00:00',
            'note' => '示例流水',
            'created_by' => $seed['owner']->id,
            'updated_by' => $seed['owner']->id,
        ], $overrides));
    }

    /**
     * @return array{download: array, content: string, without_bom: string, headers: array, rows: array}
     */
    private function decodeDownload(object $component): array
    {
        $component->assertFileDownloaded();

        $download = data_get($component->effects, 'download');
        $this->assertIsArray($download);
        $this->assertStringStartsWith('text/csv', (string) $download['contentType']);

        $content = base64_decode((string) $download['content']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $withoutBom = substr($content, 3);
        $lines = array_values(array_filter(explode("\n", $withoutBom), fn (string $line): bool => $line !== ''));
        $parsed = array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), $lines);

        return [
            'download' => $download,
            'content' => $content,
            'without_bom' => $withoutBom,
            'headers' => $parsed[0] ?? [],
            'rows' => array_slice($parsed, 1),
        ];
    }

    public function test_report_export_page_exports_monthly_csv_with_summary_category_and_member_details(): void
    {
        $familyA = $this->seedFamily('甲家庭', 'monthly-a');
        $familyB = $this->seedFamily('乙家庭', 'monthly-b');
        $admin = $this->makeAdmin(Admin::ROLE_FINANCE, 'monthly');

        $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_INCOME,
            'category_id' => $familyA['income']->id,
            'member_id' => $familyA['owner']->id,
            'amount_cents' => 20000,
            'occurred_at' => '2026-12-05 10:00:00',
            'note' => '工资入账',
        ]);
        $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $familyA['expense']->id,
            'member_id' => $familyA['member']->id,
            'amount_cents' => 8000,
            'occurred_at' => '2026-12-10 12:00:00',
            'note' => '聚餐支出',
        ]);
        $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $familyA['expense']->id,
            'member_id' => $familyA['owner']->id,
            'amount_cents' => 2000,
            'occurred_at' => '2026-12-11 09:00:00',
            'note' => '早餐支出',
        ]);
        // 周期外与其他家庭的数据不应出现在导出中
        $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_INCOME,
            'category_id' => $familyA['income']->id,
            'amount_cents' => 99900,
            'occurred_at' => '2026-11-20 10:00:00',
            'note' => '上月收入',
        ]);
        $this->makeTransaction($familyB, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $familyB['expense']->id,
            'member_id' => $familyB['owner']->id,
            'amount_cents' => 12345,
            'occurred_at' => '2026-12-10 12:00:00',
            'note' => '乙家庭支出',
        ]);

        $this->actingAs($admin, 'admin');

        $this->get('/admin/reports/export')
            ->assertOk()
            ->assertSee('报表导出')
            ->assertSee('导出 CSV');

        $component = Livewire::test(ReportExport::class)
            ->fillForm([
                'family_id' => $familyA['family']->id,
                'period' => '2026-12',
                'report_type' => 'monthly',
            ])
            ->call('export');

        $csv = $this->decodeDownload($component);
        $this->assertSame(
            'monthly-report-'.$familyA['family']->id.'-2026-12.csv',
            $csv['download']['name'],
        );
        $this->assertSame(
            ['报表类型', '家庭', '周期', '区块', '分类/成员', '类型', '收入（元）', '支出（元）', '结余（元）'],
            $csv['headers'],
        );

        $this->assertContains(
            ['月度报表', '甲家庭', '2026-12', '汇总', '合计', '', '200.00', '100.00', '100.00'],
            $csv['rows'],
        );
        $this->assertContains(
            ['月度报表', '甲家庭', '2026-12', '按分类', '工资', '收入', '200.00', '', ''],
            $csv['rows'],
        );
        $this->assertContains(
            ['月度报表', '甲家庭', '2026-12', '按分类', '餐饮', '支出', '', '100.00', ''],
            $csv['rows'],
        );
        $this->assertContains(
            ['月度报表', '甲家庭', '2026-12', '按成员', '甲家庭创建者', '', '200.00', '20.00', '180.00'],
            $csv['rows'],
        );
        $this->assertContains(
            ['月度报表', '甲家庭', '2026-12', '按成员', '甲家庭成员', '', '0.00', '80.00', '-80.00'],
            $csv['rows'],
        );

        $this->assertStringNotContainsString('乙家庭', $csv['without_bom']);
        $this->assertStringNotContainsString('999.00', $csv['without_bom']);
        $this->assertStringNotContainsString('上月收入', $csv['without_bom']);

        // 非法周期返回中文校验错误
        Livewire::test(ReportExport::class)
            ->fillForm([
                'family_id' => $familyA['family']->id,
                'period' => '2026-13',
                'report_type' => 'monthly',
            ])
            ->call('export')
            ->assertHasFormErrors(['period' => '周期格式应为 YYYY-MM，例如 2026-12']);
    }

    public function test_report_export_page_exports_budget_vs_actual_csv(): void
    {
        $family = $this->seedFamily('预算家庭', 'budget');
        $otherFamily = $this->seedFamily('其他预算家庭', 'budget-other');
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'budget');

        Budget::create([
            'family_id' => $family['family']->id,
            'period' => '2026-12',
            'scope' => Budget::SCOPE_TOTAL,
            'category_id' => null,
            'amount_cents' => 50000,
        ]);
        Budget::create([
            'family_id' => $family['family']->id,
            'period' => '2026-12',
            'scope' => Budget::SCOPE_CATEGORY,
            'category_id' => $family['expense']->id,
            'amount_cents' => 30000,
        ]);
        Budget::create([
            'family_id' => $otherFamily['family']->id,
            'period' => '2026-12',
            'scope' => Budget::SCOPE_TOTAL,
            'category_id' => null,
            'amount_cents' => 99900,
        ]);
        $this->makeTransaction($family, [
            'type' => Transaction::TYPE_EXPENSE,
            'category_id' => $family['expense']->id,
            'amount_cents' => 12000,
            'occurred_at' => '2026-12-08 12:00:00',
            'note' => '餐饮支出',
        ]);

        $this->actingAs($admin, 'admin');

        $component = Livewire::test(ReportExport::class)
            ->fillForm([
                'family_id' => $family['family']->id,
                'period' => '2026-12',
                'report_type' => 'budget_vs_actual',
            ])
            ->call('export');

        $csv = $this->decodeDownload($component);
        $this->assertSame(
            'budget-vs-actual-'.$family['family']->id.'-2026-12.csv',
            $csv['download']['name'],
        );
        $this->assertSame(
            ['报表类型', '家庭', '周期', '预算范围', '分类', '预算金额（元）', '实际支出（元）', '执行率'],
            $csv['headers'],
        );
        $this->assertSame([
            ['预算 vs 实际', '预算家庭', '2026-12', '总预算', '总预算', '500.00', '120.00', '24.00%'],
            ['预算 vs 实际', '预算家庭', '2026-12', '分类预算', '餐饮', '300.00', '120.00', '40.00%'],
        ], $csv['rows']);
        $this->assertStringNotContainsString('其他预算家庭', $csv['without_bom']);
        $this->assertStringNotContainsString('999.00', $csv['without_bom']);
    }

    public function test_family_and_user_csv_exports_respect_search_and_exclude_sensitive_fields(): void
    {
        $ownerA = $this->makeUser('张三', 'zhangsan@example.com');
        $ownerB = $this->makeUser('李四', 'lisi@example.com');
        $familyA = $this->createFamilyAs($ownerA, '张家');
        $familyB = $this->createFamilyAs($ownerB, '李家');
        $this->addMember($familyA, $ownerB, 'member');
        $this->createAccount($familyA, '现金', 'cash', 10000);
        $this->createCategory($familyA, '餐饮', Category::TYPE_EXPENSE);

        $token = $ownerA->createToken('mobile')->plainTextToken;
        $tokenSecret = explode('|', $token, 2)[1] ?? $token;
        $ownerA->forceFill(['remember_token' => 'remember-secret-value'])->save();
        $passwordHash = $ownerA->fresh()->password;

        $admin = $this->makeAdmin(Admin::ROLE_READ_ONLY, 'family-user');
        $this->actingAs($admin, 'admin');

        $familyComponent = Livewire::test(ListFamilies::class)
            ->searchTable('张')
            ->callTableAction('exportCsv');

        $familyCsv = $this->decodeDownload($familyComponent);
        $this->assertStringStartsWith('families-', $familyCsv['download']['name']);
        $this->assertSame(
            ['ID', '家庭名称', '创建者', '创建者邮箱', '成员数', '账户数', '流水数', '状态', '创建时间'],
            $familyCsv['headers'],
        );
        $this->assertCount(1, $familyCsv['rows']);
        $this->assertSame('张家', $familyCsv['rows'][0][1]);
        $this->assertSame('张三', $familyCsv['rows'][0][2]);
        $this->assertSame('zhangsan@example.com', $familyCsv['rows'][0][3]);
        $this->assertSame('正常', $familyCsv['rows'][0][7]);
        $this->assertStringNotContainsString('李家', $familyCsv['without_bom']);
        $this->assertStringNotContainsString('李四', $familyCsv['without_bom']);

        $userComponent = Livewire::test(ListUsers::class)
            ->searchTable('张三')
            ->callTableAction('exportCsv');

        $userCsv = $this->decodeDownload($userComponent);
        $this->assertStringStartsWith('users-', $userCsv['download']['name']);
        $this->assertSame(
            ['ID', '姓名', '邮箱', '手机号', '所属家庭数', '状态', '注册时间'],
            $userCsv['headers'],
        );
        $this->assertCount(1, $userCsv['rows']);
        $this->assertSame('张三', $userCsv['rows'][0][1]);
        $this->assertSame('zhangsan@example.com', $userCsv['rows'][0][2]);
        $this->assertStringNotContainsString('李四', $userCsv['without_bom']);

        foreach ([$familyCsv['without_bom'], $userCsv['without_bom']] as $content) {
            $this->assertStringNotContainsString('password', strtolower($content));
            $this->assertStringNotContainsString('remember_token', strtolower($content));
            $this->assertStringNotContainsString('secret123', $content);
            $this->assertStringNotContainsString('remember-secret-value', $content);
            $this->assertStringNotContainsString($passwordHash, $content);
            $this->assertStringNotContainsString($tokenSecret, $content);
        }
    }

    public function test_reconciliation_resource_lists_filters_and_shows_readonly_detail(): void
    {
        $familyA = $this->seedFamily('甲对账家庭', 'recon-a');
        $familyB = $this->seedFamily('乙对账家庭', 'recon-b');
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'recon');

        $adjustmentA1 = $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_ADJUSTMENT,
            'category_id' => null,
            'amount_cents' => 10000,
            'occurred_at' => '2026-12-05 09:00:00',
            'note' => '甲对账调整一',
        ]);
        $adjustmentA2 = $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_ADJUSTMENT,
            'category_id' => null,
            'amount_cents' => 20000,
            'occurred_at' => '2026-12-20 09:00:00',
            'note' => '甲对账调整二',
        ]);
        $adjustmentB = $this->makeTransaction($familyB, [
            'type' => Transaction::TYPE_ADJUSTMENT,
            'category_id' => null,
            'amount_cents' => 8000,
            'occurred_at' => '2026-12-08 09:00:00',
            'note' => '乙对账调整',
        ]);
        $expense = $this->makeTransaction($familyA, [
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => 5000,
            'occurred_at' => '2026-12-06 09:00:00',
            'note' => '普通支出不属于对账',
        ]);

        $this->actingAs($admin, 'admin');

        $this->get('/admin/reconciliations')
            ->assertOk()
            ->assertSee('对账记录')
            ->assertSee('甲对账调整一')
            ->assertDontSee('普通支出不属于对账');

        $component = Livewire::test(ListReconciliations::class)
            ->assertCanSeeTableRecords([$adjustmentA1, $adjustmentA2, $adjustmentB])
            ->assertCanNotSeeTableRecords([$expense])
            ->filterTable('family_id', $familyA['family']->id)
            ->assertCanSeeTableRecords([$adjustmentA1, $adjustmentA2])
            ->assertCanNotSeeTableRecords([$adjustmentB])
            ->resetTableFilters()
            ->filterTable('occurred_range', ['from' => '2026-12-01', 'until' => '2026-12-15'])
            ->assertCanSeeTableRecords([$adjustmentA1, $adjustmentB])
            ->assertCanNotSeeTableRecords([$adjustmentA2])
            ->resetTableFilters()
            ->filterTable('amount_range', ['min' => '50', 'max' => '150'])
            ->assertCanSeeTableRecords([$adjustmentA1, $adjustmentB])
            ->assertCanNotSeeTableRecords([$adjustmentA2])
            ->resetTableFilters()
            ->filterTable('family_id', $familyA['family']->id)
            ->callTableAction('exportCsv');

        $csv = $this->decodeDownload($component);
        $this->assertStringStartsWith('reconciliations-', $csv['download']['name']);
        $this->assertSame(ReconciliationResource::csvHeaders(), $csv['headers']);
        $this->assertCount(2, $csv['rows']);
        $this->assertStringContainsString('甲对账调整一', $csv['without_bom']);
        $this->assertStringContainsString('100.00', $csv['without_bom']);
        $this->assertStringContainsString('对账调整', $csv['without_bom']);
        $this->assertStringContainsString('甲对账调整二', $csv['without_bom']);
        $this->assertStringNotContainsString('乙对账调整', $csv['without_bom']);
        $this->assertStringNotContainsString('普通支出不属于对账', $csv['without_bom']);

        $this->get("/admin/reconciliations/{$adjustmentA1->id}")
            ->assertOk()
            ->assertSee('对账调整信息')
            ->assertSee('甲对账家庭')
            ->assertSee('甲对账调整一')
            ->assertSee('¥100.00')
            ->assertSee('关联附件（只读）')
            ->assertDontSee('编辑');

        Livewire::test(ViewReconciliation::class, ['record' => $adjustmentA1->getRouteKey()])
            ->assertOk()
            ->assertSee('甲对账调整一');

        $this->assertFalse(ReconciliationResource::canEdit($adjustmentA1));
        $this->assertFalse(ReconciliationResource::canDelete($adjustmentA1));
        $this->assertFalse(TransactionResource::canEdit($adjustmentA1));
        $this->assertFalse(TransactionResource::canDelete($adjustmentA1));
        $this->get("/admin/reconciliations/{$adjustmentA1->id}/edit")->assertNotFound();
        $this->get("/admin/reconciliations/{$expense->id}")->assertNotFound();
    }

    public function test_report_and_reconciliation_permission_matrix_includes_read_only_export(): void
    {
        $family = $this->seedFamily('权限报表家庭', 'perm');
        $adjustment = $this->makeTransaction($family, [
            'type' => Transaction::TYPE_ADJUSTMENT,
            'category_id' => null,
            'amount_cents' => 10000,
            'occurred_at' => '2026-12-05 09:00:00',
            'note' => '权限对账记录',
        ]);

        $roles = [
            Admin::ROLE_SUPER_ADMIN,
            Admin::ROLE_OPERATOR,
            Admin::ROLE_FINANCE,
            Admin::ROLE_READ_ONLY,
        ];

        foreach ($roles as $index => $role) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();

            $admin = $this->makeAdmin($role, 'perm-'.$index);
            $this->actingAs($admin, 'admin');

            $this->get('/admin/reports/export')->assertOk()->assertSee('导出 CSV');
            $this->get('/admin/reconciliations')->assertOk();
            $this->get("/admin/reconciliations/{$adjustment->id}")->assertOk();

            $this->assertTrue(AdminPermissions::can(AdminPermissions::VIEW_REPORTS));
            $this->assertTrue(AdminPermissions::can(AdminPermissions::EXPORT_REPORTS));
            $this->assertTrue(AdminPermissions::can(AdminPermissions::VIEW_RECONCILIATION));
            $this->assertTrue(AdminPermissions::can(AdminPermissions::EXPORT_RECONCILIATION));

            Livewire::test(ListReconciliations::class)
                ->assertTableActionVisible('exportCsv');
            Livewire::test(ListFamilies::class)
                ->assertTableActionVisible('exportCsv');
            Livewire::test(ListUsers::class)
                ->assertTableActionVisible('exportCsv');

            $reportComponent = Livewire::test(ReportExport::class)
                ->fillForm([
                    'family_id' => $family['family']->id,
                    'period' => '2026-12',
                    'report_type' => 'monthly',
                ])
                ->call('export');
            $reportComponent->assertFileDownloaded();

            $this->assertFalse(ReconciliationResource::canCreate());
            $this->assertFalse(ReconciliationResource::canEdit($adjustment));
            $this->assertFalse(ReconciliationResource::canDelete($adjustment));
            $this->get("/admin/reconciliations/{$adjustment->id}/edit")->assertNotFound();
        }
    }
}
