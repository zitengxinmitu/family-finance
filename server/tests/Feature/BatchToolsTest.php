<?php

namespace Tests\Feature;

use App\Filament\Pages\TransactionImport;
use App\Filament\Resources\FamilyResource\Pages\ViewFamily;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\CategoryMaintenanceService;
use App\Modules\Ledger\Services\TransactionImportService;
use App\Support\AdminPermissions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class BatchToolsTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('imports');
        Storage::disk('local')->deleteDirectory('import-reports');

        parent::tearDown();
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'batch'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "batch-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function makePortalUser(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'user-secret-123',
        ]);
    }

    private function resetAuth(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function csvContent(array $rows, string $encoding = 'UTF-8'): string
    {
        $lines = [implode(',', TransactionImportService::TEMPLATE_HEADERS)];

        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(fn ($value): string => $this->csvEscape((string) $value), $row));
        }

        $content = implode("\n", $lines)."\n";

        if (strtoupper($encoding) !== 'UTF-8') {
            $content = (string) mb_convert_encoding($content, $encoding, 'UTF-8');
        }

        return $content;
    }

    private function csvEscape(string $value): string
    {
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }

    private function uploadCsv(string $content, string $filename = 'import.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($filename, $content);
    }

    public function test_imports_permissions_matrix(): void
    {
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'perm-super');
        $operator = $this->makeAdmin(Admin::ROLE_OPERATOR, 'perm-operator');
        $finance = $this->makeAdmin(Admin::ROLE_FINANCE, 'perm-finance');
        $readOnly = $this->makeAdmin(Admin::ROLE_READ_ONLY, 'perm-readonly');

        $this->assertTrue(AdminPermissions::allows($super, AdminPermissions::MANAGE_IMPORTS));
        $this->assertTrue(AdminPermissions::allows($operator, AdminPermissions::MANAGE_IMPORTS));
        $this->assertFalse(AdminPermissions::allows($finance, AdminPermissions::MANAGE_IMPORTS));
        $this->assertFalse(AdminPermissions::allows($readOnly, AdminPermissions::MANAGE_IMPORTS));

        foreach ([$super, $operator] as $admin) {
            $this->resetAuth();
            $this->actingAs($admin, 'admin');
            $this->get('/admin/imports')->assertOk()->assertSee('流水批量导入');
        }

        foreach ([$finance, $readOnly] as $admin) {
            $this->resetAuth();
            $this->actingAs($admin, 'admin');
            $this->get('/admin/imports')
                ->assertForbidden()
                ->assertSee('无权限执行此操作');
            $this->get(route('admin.imports.template'))->assertForbidden();
        }

        // 模板下载
        $this->resetAuth();
        $this->actingAs($operator, 'admin');
        $templateResponse = $this->get(route('admin.imports.template'));
        $templateResponse->assertOk();
        $templateContent = $templateResponse->streamedContent();
        $this->assertStringContainsString(
            'type,amount_yuan,account_name,category_name,member_email,occurred_at,note',
            $templateContent,
        );
    }

    public function test_guest_and_portal_user_cannot_access_imports(): void
    {
        $this->get('/admin/imports')->assertRedirect(route('filament.admin.auth.login'));
        $this->get(route('admin.imports.template'))->assertRedirect(route('filament.admin.auth.login'));

        $portalUser = $this->makePortalUser('门户用户', 'batch-portal@example.com');
        $this->actingAs($portalUser, 'web');
        $this->get('/admin/imports')->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_csv_preview_validates_rows_without_writing_to_database(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'preview');
        $this->actingAs($admin, 'admin');

        $owner = $this->makePortalUser('家庭所有者', 'batch-owner@example.com');
        $family = $this->createFamilyAs($owner, '导入测试家庭');
        $this->createAccount($family, '现金账户');
        $archivedAccount = $this->createAccount($family, '旧账户');
        $archivedAccount->update(['archived' => true]);
        $this->createCategory($family, '餐饮', Category::TYPE_EXPENSE);
        $this->createCategory($family, '工资', Category::TYPE_INCOME);
        $archivedCategory = $this->createCategory($family, '旧分类', Category::TYPE_EXPENSE);
        $archivedCategory->update(['archived' => true]);

        $now = now()->subDay()->format('Y-m-d H:i:s');
        $future = now()->addDay()->format('Y-m-d H:i:s');

        $csv = $this->csvContent([
            ['expense', '25.50', '现金账户', '餐饮', $owner->email, $now, '午餐'],
            ['expense', '0', '现金账户', '餐饮', $owner->email, $now, '金额为零'],
            ['expense', '10', '旧账户', '餐饮', $owner->email, $now, '归档账户'],
            ['expense', '10', '现金账户', '工资', $owner->email, $now, '分类类型不一致'],
            ['expense', '10', '现金账户', '餐饮', 'nobody@example.com', $now, '非家庭成员'],
            ['expense', '10', '现金账户', '餐饮', $owner->email, $future, '未来时间'],
            ['expense', '10', '现金账户', '旧分类', $owner->email, $now, '归档分类'],
            ['expense', '10', '不存在账户', '餐饮', $owner->email, $now, '账户不存在'],
            ['transfer', '10', '现金账户', '餐饮', $owner->email, $now, '无效类型'],
            ['expense', '12.345', '现金账户', '餐饮', $owner->email, $now, '金额格式错误'],
            ['expense', '10', '现金账户', '不存在分类', $owner->email, $now, '分类不存在'],
        ]);

        Livewire::test(TransactionImport::class)
            ->set('data.family_id', $family->id)
            ->set('data.csv_file', $this->uploadCsv($csv))
            ->call('preview')
            ->assertHasNoErrors()
            ->assertNotified('预览完成')
            ->assertSet('preview.total', 11)
            ->assertSet('preview.valid', 1)
            ->assertSet('preview.invalid', 10)
            ->assertSee('金额必须大于 0')
            ->assertSee('账户已归档，无法使用')
            ->assertSee('分类类型与收支类型不一致')
            ->assertSee('成员不存在或不属于所选家庭')
            ->assertSee('发生时间不能晚于当前时间')
            ->assertSee('分类已归档，无法使用')
            ->assertSee('账户不存在或不属于所选家庭')
            ->assertSee('收支类型无效，仅支持 income 或 expense')
            ->assertSee('金额格式不正确，最多保留两位小数')
            ->assertSee('分类不存在或不属于所选家庭')
            ->assertSee('第 3 行')
            ->assertSee('第 10 行');

        // 预览不写业务库
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_csv_preview_supports_gbk_and_file_level_validation(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'encoding');
        $this->actingAs($admin, 'admin');

        $owner = $this->makePortalUser('编码用户', 'gbk-owner@example.com');
        $family = $this->createFamilyAs($owner, '编码家庭');
        $this->createAccount($family, '现金');
        $this->createCategory($family, '餐饮', Category::TYPE_EXPENSE);

        $gbkCsv = $this->csvContent([
            ['expense', '18.80', '现金', '餐饮', $owner->email, now()->subHour()->format('Y-m-d H:i:s'), '中文备注'],
        ], 'GBK');

        Livewire::test(TransactionImport::class)
            ->set('data.family_id', $family->id)
            ->set('data.csv_file', $this->uploadCsv($gbkCsv, 'gbk-import.csv'))
            ->call('preview')
            ->assertHasNoErrors()
            ->assertSet('preview.valid', 1)
            ->assertSet('preview.invalid', 0)
            ->assertSee('中文备注');

        // 表头缺失
        Livewire::test(TransactionImport::class)
            ->set('data.family_id', $family->id)
            ->set('data.csv_file', $this->uploadCsv("foo,bar\n1,2\n"))
            ->call('preview')
            ->assertNotified('预览失败')
            ->assertSet('preview', null);

        // 超过 1000 行上限
        $rows = [];
        for ($i = 0; $i < 1001; $i++) {
            $rows[] = ['expense', '1.00', '现金', '餐饮', $owner->email, now()->subHour()->format('Y-m-d H:i:s'), '第'.$i.'行'];
        }
        $tooManyCsv = $this->csvContent($rows);

        Livewire::test(TransactionImport::class)
            ->set('data.family_id', $family->id)
            ->set('data.csv_file', $this->uploadCsv($tooManyCsv))
            ->call('preview')
            ->assertNotified('预览失败')
            ->assertSet('preview', null);

        // 1000 行边界允许解析
        $tempFile = tempnam(sys_get_temp_dir(), 'import-csv-');
        file_put_contents($tempFile, $this->csvContent(array_slice($rows, 0, 1000)));
        $analysis = TransactionImportService::analyzeFile($tempFile, $family);
        @unlink($tempFile);
        $this->assertTrue($analysis['ok']);
        $this->assertSame(1000, $analysis['total']);

        // 超过 2MB
        $bigFile = tempnam(sys_get_temp_dir(), 'import-big-');
        file_put_contents($bigFile, str_repeat('a', TransactionImportService::MAX_FILE_SIZE + 1));
        $bigAnalysis = TransactionImportService::analyzeFile($bigFile, $family);
        @unlink($bigFile);
        $this->assertFalse($bigAnalysis['ok']);
        $this->assertStringContainsString('2MB', (string) $bigAnalysis['message']);
    }

    public function test_valid_csv_import_appends_transactions_and_writes_audit(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'import-valid');
        $this->actingAs($admin, 'admin');

        $owner = $this->makePortalUser('导入用户', 'valid-import@example.com');
        $family = $this->createFamilyAs($owner, '合法导入家庭');
        $account = $this->createAccount($family, '现金');
        $expenseCategory = $this->createCategory($family, '餐饮', Category::TYPE_EXPENSE);
        $incomeCategory = $this->createCategory($family, '工资', Category::TYPE_INCOME);
        $occurredAt = now()->subDay()->format('Y-m-d H:i:s');

        // 两行完全相同的流水，验证追加写入不去重
        $csv = $this->csvContent([
            ['expense', '10.50', '现金', '餐饮', $owner->email, $occurredAt, '午餐'],
            ['expense', '10.50', '现金', '餐饮', $owner->email, $occurredAt, '午餐'],
            ['income', '20.00', '现金', '工资', $owner->email, $occurredAt, '报销'],
        ]);

        Livewire::test(TransactionImport::class)
            ->set('data.family_id', $family->id)
            ->set('data.csv_file', $this->uploadCsv($csv))
            ->call('preview')
            ->assertSet('preview.valid', 3)
            ->call('confirmImport')
            ->assertNotified('导入完成')
            ->assertSet('importResult.success', 3)
            ->assertSet('importResult.failed', 0)
            ->assertSet('importResult.error_report_file', null);

        $this->assertDatabaseCount('transactions', 3);
        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'account_id' => $account->id,
            'category_id' => $expenseCategory->id,
            'member_id' => $owner->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => 1050,
            'note' => '午餐',
        ]);
        $this->assertDatabaseHas('transactions', [
            'family_id' => $family->id,
            'category_id' => $incomeCategory->id,
            'type' => Transaction::TYPE_INCOME,
            'amount_cents' => 2000,
            'note' => '报销',
        ]);

        $audit = \App\Modules\Family\Models\AuditLog::query()
            ->where('action', 'transaction.import_by_admin')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->admin_id);
        $this->assertSame($family->id, $audit->family_id);
        $this->assertSame($family->id, $audit->target_id);
        $this->assertSame($family->id, $audit->changes['family_id']);
        $this->assertSame(3, $audit->changes['success_count']);
        $this->assertSame(0, $audit->changes['failed_count']);
    }

    public function test_partial_import_generates_error_report_with_download_permission(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'import-partial');
        $this->actingAs($admin, 'admin');

        $owner = $this->makePortalUser('部分导入用户', 'partial-import@example.com');
        $family = $this->createFamilyAs($owner, '部分导入家庭');
        $this->createAccount($family, '现金');
        $this->createCategory($family, '餐饮', Category::TYPE_EXPENSE);
        $occurredAt = now()->subDay()->format('Y-m-d H:i:s');

        $csv = $this->csvContent([
            ['expense', '30.00', '现金', '餐饮', $owner->email, $occurredAt, '正常行'],
            ['expense', '0', '现金', '餐饮', $owner->email, $occurredAt, '零金额行'],
            ['expense', '12.00', '不存在账户', '餐饮', $owner->email, $occurredAt, '错误账户行'],
        ]);

        Livewire::test(TransactionImport::class)
            ->set('data.family_id', $family->id)
            ->set('data.csv_file', $this->uploadCsv($csv))
            ->call('preview')
            ->assertSet('preview.valid', 1)
            ->assertSet('preview.invalid', 2)
            ->call('confirmImport')
            ->assertNotified('导入完成')
            ->assertSet('importResult.success', 1)
            ->assertSet('importResult.failed', 2);

        $this->assertDatabaseCount('transactions', 1);

        $audit = \App\Modules\Family\Models\AuditLog::query()
            ->where('action', 'transaction.import_by_admin')
            ->firstOrFail();
        $this->assertSame(1, $audit->changes['success_count']);
        $this->assertSame(2, $audit->changes['failed_count']);

        $errorFile = $audit->changes['error_report_file'];
        $this->assertNotNull($errorFile);

        $relativePath = TransactionImportService::ERROR_REPORT_DIRECTORY.'/'.$errorFile;
        $this->assertTrue(Storage::disk('local')->exists($relativePath));

        $reportResponse = $this->get(route('admin.imports.error-report', ['file' => $errorFile]));
        $reportResponse->assertOk();
        $reportContent = (string) file_get_contents($reportResponse->getFile()->getPathname());
        $this->assertStringContainsString('金额必须大于 0', $reportContent);
        $this->assertStringContainsString('账户不存在或不属于所选家庭', $reportContent);
        $this->assertStringContainsString('错误账户行', $reportContent);
        $this->assertStringContainsString(',3,', $reportContent);

        // finance / read_only 无权限下载错误报告
        $finance = $this->makeAdmin(Admin::ROLE_FINANCE, 'error-report-finance');
        $this->resetAuth();
        $this->actingAs($finance, 'admin');
        $this->get(route('admin.imports.error-report', ['file' => $errorFile]))->assertForbidden();

        // 不存在的报告返回 404
        $this->resetAuth();
        $this->actingAs($admin, 'admin');
        $this->get(route('admin.imports.error-report', ['file' => 'not-exists.csv']))->assertNotFound();
    }

    public function test_batch_archive_unused_categories_preview_and_audit(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'archive');
        $this->actingAs($admin, 'admin');

        $owner = $this->makePortalUser('归档用户', 'archive-owner@example.com');
        $family = $this->createFamilyAs($owner, '归档测试家庭');
        $account = $this->createAccount($family, '现金');

        $unusedA = $this->createCategory($family, '未使用分类甲', Category::TYPE_EXPENSE);
        $unusedB = $this->createCategory($family, '未使用分类乙', Category::TYPE_INCOME);
        $usedByTransaction = $this->createCategory($family, '有流水分类', Category::TYPE_EXPENSE);
        $usedByBudget = $this->createCategory($family, '有预算分类', Category::TYPE_EXPENSE);
        $alreadyArchived = $this->createCategory($family, '已归档分类', Category::TYPE_EXPENSE);
        $alreadyArchived->update(['archived' => true]);

        Transaction::create([
            'family_id' => $family->id,
            'account_id' => $account->id,
            'category_id' => $usedByTransaction->id,
            'member_id' => $owner->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_cents' => 1000,
            'occurred_at' => now()->subDay(),
            'note' => '已有流水',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        Budget::create([
            'family_id' => $family->id,
            'period' => now()->format('Y-m'),
            'scope' => Budget::SCOPE_CATEGORY,
            'category_id' => $usedByBudget->id,
            'amount_cents' => 50000,
        ]);

        // 其他家庭的未使用分类不受影响
        $otherOwner = $this->makePortalUser('其他用户', 'archive-other@example.com');
        $otherFamily = $this->createFamilyAs($otherOwner, '其他家庭');
        $otherUnused = $this->createCategory($otherFamily, '其他家庭分类', Category::TYPE_EXPENSE);

        $unusedNames = CategoryMaintenanceService::unusedCategories($family)
            ->pluck('name')
            ->all();
        $this->assertSame(['未使用分类甲', '未使用分类乙'], $unusedNames);

        // 预览弹窗显示待归档分类，不写库
        Livewire::test(ViewFamily::class, ['record' => $family->getRouteKey()])
            ->mountAction('archiveUnusedCategories')
            ->assertSee('未使用分类甲')
            ->assertSee('未使用分类乙')
            ->assertSee('共 2 个分类将被归档')
            ->assertDontSee('有流水分类')
            ->assertDontSee('有预算分类');

        $this->assertFalse((bool) $unusedA->fresh()->archived);
        $this->assertSame(0, \App\Modules\Family\Models\AuditLog::query()->where('action', CategoryMaintenanceService::AUDIT_ACTION)->count());

        $totalCategoriesBefore = Category::query()->count();

        // 确认批量归档
        Livewire::test(ViewFamily::class, ['record' => $family->getRouteKey()])
            ->callAction('archiveUnusedCategories')
            ->assertNotified();

        $this->assertTrue((bool) $unusedA->fresh()->archived);
        $this->assertTrue((bool) $unusedB->fresh()->archived);
        $this->assertFalse((bool) $usedByTransaction->fresh()->archived);
        $this->assertFalse((bool) $usedByBudget->fresh()->archived);
        $this->assertTrue((bool) $alreadyArchived->fresh()->archived);
        $this->assertFalse((bool) $otherUnused->fresh()->archived);

        // 不删除分类
        $this->assertSame($totalCategoriesBefore, Category::query()->count());
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('budgets', 1);

        $audit = \App\Modules\Family\Models\AuditLog::query()
            ->where('action', CategoryMaintenanceService::AUDIT_ACTION)
            ->firstOrFail();
        $this->assertSame($admin->id, $audit->admin_id);
        $this->assertSame($family->id, $audit->family_id);
        $this->assertSame($family->id, $audit->target_id);
        $this->assertSame(2, $audit->changes['archived_count']);
        $this->assertEqualsCanonicalizing(
            [$unusedA->id, $unusedB->id],
            $audit->changes['category_ids'],
        );
    }
}
