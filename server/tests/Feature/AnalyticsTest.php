<?php

namespace Tests\Feature;

use App\Filament\Pages\Analytics;
use App\Filament\Widgets\AnalyticsOverview;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Admin\Services\AnalyticsService;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Models\AnnouncementRead;
use App\Modules\Notification\Models\UserMessage;
use App\Support\AdminPermissions;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'analytics'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "analytics-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function makePortalUser(string $name, string $email, ?Carbon $createdAt = null): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'secret123',
        ]);

        if ($createdAt !== null) {
            $user->forceFill(['created_at' => $createdAt])->save();
        }

        return $user;
    }

    private function createFamilyAt(User $owner, string $name, ?Carbon $createdAt = null): Family
    {
        $family = $this->createFamilyAs($owner, $name);

        if ($createdAt !== null) {
            $family->forceFill(['created_at' => $createdAt])->save();
        }

        return $family;
    }

    private function addTransaction(Family $family, Carbon $occurredAt, string $type = Transaction::TYPE_EXPENSE, int $amountCents = 1000): Transaction
    {
        $owner = User::query()->findOrFail($family->owner_id);
        $account = $this->createAccount($family, '账户-'.uniqid(), 'cash');

        return Transaction::create([
            'family_id' => $family->id,
            'account_id' => $account->id,
            'member_id' => $owner->id,
            'type' => $type,
            'amount_cents' => $amountCents,
            'occurred_at' => $occurredAt,
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);
    }

    public function test_analytics_page_permissions_and_read_only_access(): void
    {
        foreach ([
            Admin::ROLE_SUPER_ADMIN,
            Admin::ROLE_OPERATOR,
            Admin::ROLE_FINANCE,
            Admin::ROLE_READ_ONLY,
        ] as $index => $role) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $admin = $this->makeAdmin($role, 'allow-'.$index);
            $this->actingAs($admin, 'admin');

            $this->assertTrue(AdminPermissions::allows($admin, AdminPermissions::VIEW_ANALYTICS));
            $this->assertTrue(Analytics::canAccess());
            $this->assertTrue(AnalyticsOverview::canView());

            $this->get('/admin/analytics')
                ->assertOk()
                ->assertSee('运营看板')
                ->assertSee('统计周期')
                ->assertSee('新增用户趋势')
                ->assertSee('新增家庭趋势')
                ->assertSee('活跃家庭')
                ->assertSee('记账留存')
                ->assertSee('功能使用')
                ->assertSee('队列健康')
                ->assertSee('近 30 天注册');
        }

        // 游客被重定向到运营端登录页
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/admin/analytics')->assertRedirect(route('filament.admin.auth.login'));

        // 门户用户无法访问运营看板
        $portalUser = $this->makePortalUser('门户用户', 'analytics-portal@example.com');
        $this->actingAs($portalUser, 'web');
        $this->get('/admin/analytics')->assertRedirect(route('filament.admin.auth.login'));
        $this->assertFalse(AdminPermissions::allows(null, AdminPermissions::VIEW_ANALYTICS));
    }

    public function test_analytics_date_range_switch_and_invalid_fallback(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_FINANCE, 'range');
        $this->actingAs($admin, 'admin');

        $this->get('/admin/analytics')
            ->assertOk()
            ->assertSee('近 30 天注册')
            ->assertSee('按天聚合');

        $this->get('/admin/analytics?days=7')
            ->assertOk()
            ->assertSee('近 7 天注册')
            ->assertSee('近 7 天')
            ->assertSee('按天聚合');

        $this->get('/admin/analytics?days=90')
            ->assertOk()
            ->assertSee('近 90 天注册')
            ->assertSee('按周聚合');

        // 非法范围回退为 30 天
        $this->get('/admin/analytics?days=999')
            ->assertOk()
            ->assertSee('近 30 天注册')
            ->assertSee('按天聚合');

        $this->assertSame(7, AnalyticsService::normalizeDays(7));
        $this->assertSame(30, AnalyticsService::normalizeDays(30));
        $this->assertSame(90, AnalyticsService::normalizeDays(90));
        $this->assertSame(30, AnalyticsService::normalizeDays(15));

        Livewire::test(Analytics::class)
            ->assertSet('days', 30)
            ->assertSee('运营看板');
    }

    public function test_new_users_and_families_trend_by_day_and_week(): void
    {
        $today = now()->startOfDay()->addHours(12);

        $todayUser = $this->makePortalUser('今日用户', 'trend-u0@example.com', $today);
        $d3User = $this->makePortalUser('三天前用户', 'trend-u3@example.com', $today->copy()->subDays(3));
        $d10User = $this->makePortalUser('十天前用户', 'trend-u10@example.com', $today->copy()->subDays(10));
        $d40User = $this->makePortalUser('四十天前用户', 'trend-u40@example.com', $today->copy()->subDays(40));

        $this->createFamilyAt($todayUser, '今日家庭', $today);
        $this->createFamilyAt($d3User, '三天前家庭', $today->copy()->subDays(3));
        $this->createFamilyAt($d10User, '十天前家庭', $today->copy()->subDays(10));
        $this->createFamilyAt($d40User, '四十天前家庭', $today->copy()->subDays(40));

        // 7 天：按天聚合
        $r7 = AnalyticsService::dashboard(7);
        $this->assertSame('day', $r7['granularity']);
        $this->assertSame(7, count($r7['new_users']['trend']));
        $this->assertSame(2, $r7['new_users']['total']);
        $this->assertSame(2, $r7['new_families']['total']);

        $userByStart = collect($r7['new_users']['trend'])->keyBy('start');
        $this->assertSame(1, $userByStart[$today->format('Y-m-d')]['value']);
        $this->assertSame(1, $userByStart[$today->copy()->subDays(3)->format('Y-m-d')]['value']);
        $this->assertSame(0, $userByStart[$today->copy()->subDays(1)->format('Y-m-d')]['value']);

        $familyByStart = collect($r7['new_families']['trend'])->keyBy('start');
        $this->assertSame(1, $familyByStart[$today->format('Y-m-d')]['value']);
        $this->assertSame(1, $familyByStart[$today->copy()->subDays(3)->format('Y-m-d')]['value']);

        // 30 天：按天聚合，包含 10 天前数据
        $r30 = AnalyticsService::dashboard(30);
        $this->assertSame('day', $r30['granularity']);
        $this->assertSame(30, count($r30['new_users']['trend']));
        $this->assertSame(3, $r30['new_users']['total']);
        $this->assertSame(3, $r30['new_families']['total']);

        // 90 天：按周聚合，包含 40 天前数据，总量与 buckets 之和一致
        $r90 = AnalyticsService::dashboard(90);
        $this->assertSame('week', $r90['granularity']);
        $this->assertSame(4, $r90['new_users']['total']);
        $this->assertSame(4, $r90['new_families']['total']);
        $this->assertSame(13, count($r90['new_users']['trend']));
        $this->assertSame(4, array_sum(array_column($r90['new_users']['trend'], 'value')));
        $this->assertSame(4, array_sum(array_column($r90['new_families']['trend'], 'value')));
    }

    public function test_active_families_and_active_rate_ignore_soft_deleted_transactions(): void
    {
        $owner = $this->makePortalUser('活跃家庭主', 'active-owner@example.com');
        $today = now()->startOfDay()->addHours(12);

        $familyA = $this->createFamilyAs($owner, '活跃家庭A');
        $familyB = $this->createFamilyAs($owner, '活跃家庭B');
        $familyC = $this->createFamilyAs($owner, '沉默家庭C');

        $this->addTransaction($familyA, $today);
        $this->addTransaction($familyB, $today->copy()->subDays(40));
        $deleted = $this->addTransaction($familyC, $today);
        $deleted->delete();

        $r7 = AnalyticsService::dashboard(7);
        $this->assertSame(1, $r7['active_families']['count']);
        $this->assertSame(3, $r7['active_families']['total_families']);
        $this->assertSame(33.3, $r7['active_families']['rate']);
        $this->assertSame('33.3%', $r7['active_families']['rate_label']);

        $r90 = AnalyticsService::dashboard(90);
        $this->assertSame(2, $r90['active_families']['count']);
        $this->assertSame(3, $r90['active_families']['total_families']);
        $this->assertSame(66.7, $r90['active_families']['rate']);
        $this->assertSame('66.7%', $r90['active_families']['rate_label']);

        // 无家庭时活跃率安全为 0%
        Family::query()->delete();
        Transaction::withTrashed()->forceDelete();
        $empty = AnalyticsService::dashboard(7);
        $this->assertSame(0, $empty['active_families']['count']);
        $this->assertSame(0, $empty['active_families']['total_families']);
        $this->assertSame(0.0, $empty['active_families']['rate']);
        $this->assertSame('0%', $empty['active_families']['rate_label']);
    }

    public function test_monthly_bookkeeping_retention_intersection_rate(): void
    {
        $owner = $this->makePortalUser('留存用户', 'retention-owner@example.com');
        $familyA = $this->createFamilyAs($owner, '留存家庭A');
        $familyB = $this->createFamilyAs($owner, '留存家庭B');
        $familyC = $this->createFamilyAs($owner, '留存家庭C');
        $familyD = $this->createFamilyAs($owner, '留存家庭D');

        $currentMonth = now()->startOfMonth();
        $lastMonth = $currentMonth->copy()->subMonth();
        $twoMonthsAgo = $currentMonth->copy()->subMonths(2);

        // 上上月：D 活跃
        $this->addTransaction($familyD, $twoMonthsAgo->copy()->addDays(2)->addHours(10));
        // 上月：A、B 活跃，其中 A 本月继续活跃
        $this->addTransaction($familyA, $lastMonth->copy()->addDays(2)->addHours(10));
        $this->addTransaction($familyB, $lastMonth->copy()->addDays(3)->addHours(10));
        // 本月：A、C 活跃
        $this->addTransaction($familyA, now()->copy()->startOfDay()->addHours(10));
        $this->addTransaction($familyC, now()->copy()->startOfDay()->addHours(11));

        $rows = AnalyticsService::monthlyRetention(6);
        $this->assertCount(6, $rows);

        $byMonth = collect($rows)->keyBy('month');

        $twoAgoRow = $byMonth[$twoMonthsAgo->format('Y-m')];
        $this->assertSame(1, $twoAgoRow['active_count']);
        $this->assertSame(0, $twoAgoRow['previous_active_count']);
        $this->assertNull($twoAgoRow['retention_rate']);
        $this->assertSame('—', $twoAgoRow['retention_label']);

        // 上月：当前活跃 {A,B}，上月活跃 {D}，交集 0 => 0%
        $lastRow = $byMonth[$lastMonth->format('Y-m')];
        $this->assertSame(2, $lastRow['active_count']);
        $this->assertSame(1, $lastRow['previous_active_count']);
        $this->assertSame(0, $lastRow['retained_count']);
        $this->assertSame(0.0, $lastRow['retention_rate']);
        $this->assertSame('0%', $lastRow['retention_label']);

        // 本月：当前活跃 {A,C}，上月活跃 {A,B}，交集 {A} => 1/2 = 50%
        $currentRow = $byMonth[$currentMonth->format('Y-m')];
        $this->assertSame(2, $currentRow['active_count']);
        $this->assertSame(2, $currentRow['previous_active_count']);
        $this->assertSame(1, $currentRow['retained_count']);
        $this->assertSame(50.0, $currentRow['retention_rate']);
        $this->assertSame('50%', $currentRow['retention_label']);
    }

    public function test_feature_usage_counts_within_selected_range(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'usage');
        $today = now()->startOfDay()->addHours(12);

        $u1 = $this->makePortalUser('功能用户甲', 'usage-u1@example.com');
        $u2 = $this->makePortalUser('功能用户乙', 'usage-u2@example.com');
        $u3 = $this->makePortalUser('功能用户丙', 'usage-u3@example.com');

        $familyA = $this->createFamilyAs($u1, '功能家庭A');
        $familyB = $this->createFamilyAs($u2, '功能家庭B');
        $familyC = $this->createFamilyAs($u3, '功能家庭C');

        // 流水：7 天内 2 条，30 天内 3 条
        $this->addTransaction($familyA, $today);
        $this->addTransaction($familyA, $today->copy()->subDays(5));
        $this->addTransaction($familyB, $today->copy()->subDays(20));

        // 预算：7 天内设置家庭 2 个（A、B），30 天内 3 个（含 C）
        $budgetA = Budget::create([
            'family_id' => $familyA->id,
            'period' => now()->format('Y-m'),
            'scope' => Budget::SCOPE_TOTAL,
            'category_id' => null,
            'amount_cents' => 100000,
        ]);
        $budgetA->forceFill(['created_at' => $today])->save();

        $budgetB = Budget::create([
            'family_id' => $familyB->id,
            'period' => now()->format('Y-m'),
            'scope' => Budget::SCOPE_TOTAL,
            'category_id' => null,
            'amount_cents' => 100000,
        ]);
        $budgetB->forceFill(['created_at' => $today->copy()->subDays(2)])->save();

        $budgetC = Budget::create([
            'family_id' => $familyC->id,
            'period' => now()->subMonth()->format('Y-m'),
            'scope' => Budget::SCOPE_TOTAL,
            'category_id' => null,
            'amount_cents' => 100000,
        ]);
        $budgetC->forceFill(['created_at' => $today->copy()->subDays(20)])->save();

        // 公告已读：7 天内 2 条，30 天内 3 条
        $announcement = Announcement::create([
            'family_id' => null,
            'title' => '功能统计公告',
            'content' => '<p>正文</p>',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now(),
            'admin_id' => $admin->id,
        ]);

        foreach ([
            [$u1, $today],
            [$u2, $today->copy()->subDays(2)],
            [$u3, $today->copy()->subDays(20)],
        ] as [$user, $readAt]) {
            AnnouncementRead::create([
                'announcement_id' => $announcement->id,
                'user_id' => $user->id,
                'read_at' => $readAt,
            ]);
        }

        // 消息已读：7 天内 1 条，30 天内 2 条（未读消息不计）
        UserMessage::create([
            'message_id' => null,
            'user_id' => $u1->id,
            'title' => '消息一',
            'content' => '内容一',
            'read_at' => $today,
        ]);
        UserMessage::create([
            'message_id' => null,
            'user_id' => $u2->id,
            'title' => '消息二',
            'content' => '内容二',
            'read_at' => $today->copy()->subDays(20),
        ]);
        UserMessage::create([
            'message_id' => null,
            'user_id' => $u3->id,
            'title' => '未读消息',
            'content' => '内容三',
            'read_at' => null,
        ]);

        $r7 = AnalyticsService::dashboard(7)['feature_usage'];
        $this->assertSame(2, $r7['transactions']);
        $this->assertSame(2, $r7['budget_families']);
        $this->assertSame(2, $r7['announcement_reads']);
        $this->assertSame(1, $r7['message_reads']);

        $r30 = AnalyticsService::dashboard(30)['feature_usage'];
        $this->assertSame(3, $r30['transactions']);
        $this->assertSame(3, $r30['budget_families']);
        $this->assertSame(3, $r30['announcement_reads']);
        $this->assertSame(2, $r30['message_reads']);
    }

    public function test_queue_health_degrades_without_failed_jobs_table_and_counts_when_present(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'queue');
        $this->actingAs($admin, 'admin');

        $this->assertFalse(Schema::hasTable('failed_jobs'));

        // 无 failed_jobs 表：安全降级为 0 和空列表
        $empty = AnalyticsService::dashboard(7)['queue'];
        $this->assertFalse($empty['available']);
        $this->assertSame(0, $empty['total']);
        $this->assertSame(0, $empty['recent_count']);
        $this->assertSame([], $empty['latest']);
        $this->assertCount(7, $empty['buckets']);
        $this->assertSame(0, array_sum(array_column($empty['buckets'], 'value')));

        $this->get('/admin/analytics?days=7')
            ->assertOk()
            ->assertSee('队列健康')
            ->assertSee('未检测到 failed_jobs 队列表');

        // 创建 failed_jobs 表并写入数据
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        $today = now()->startOfDay()->addHours(10);
        $rows = [
            ['uuid' => 'uuid-today-a', 'failed_at' => $today->copy()->format('Y-m-d H:i:s'), 'exception' => "RuntimeException: first failure\n#0 trace"],
            ['uuid' => 'uuid-today-b', 'failed_at' => $today->copy()->addHour()->format('Y-m-d H:i:s'), 'exception' => "RuntimeException: second failure\n#0 trace"],
            ['uuid' => 'uuid-d3', 'failed_at' => $today->copy()->subDays(3)->format('Y-m-d H:i:s'), 'exception' => "LogicException: three days ago\n#0 trace"],
            ['uuid' => 'uuid-d20', 'failed_at' => $today->copy()->subDays(20)->format('Y-m-d H:i:s'), 'exception' => "LogicException: twenty days ago\n#0 trace"],
        ];

        foreach ($rows as $row) {
            DB::table('failed_jobs')->insert([
                'uuid' => $row['uuid'],
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => $row['exception'],
                'failed_at' => $row['failed_at'],
            ]);
        }

        $q7 = AnalyticsService::dashboard(7)['queue'];
        $this->assertTrue($q7['available']);
        // 7 天内：今日 2 条 + 3 天前 1 条
        $this->assertSame(3, $q7['total']);
        $this->assertSame(3, $q7['recent_count']);
        $byStart = collect($q7['buckets'])->keyBy('start');
        $this->assertSame(2, $byStart[$today->format('Y-m-d')]['value']);
        $this->assertSame(1, $byStart[$today->copy()->subDays(3)->format('Y-m-d')]['value']);
        $this->assertSame(0, $byStart[$today->copy()->subDays(1)->format('Y-m-d')]['value']);
        $this->assertCount(4, $q7['latest']);
        $this->assertSame('uuid-today-b', $q7['latest'][0]['uuid']);
        $this->assertSame('RuntimeException: second failure', $q7['latest'][0]['exception_summary']);
        $this->assertSame('default', $q7['latest'][0]['queue']);

        // 30 天：包含 20 天前 1 条
        $q30 = AnalyticsService::dashboard(30)['queue'];
        $this->assertSame(4, $q30['total']);
        $this->assertCount(30, $q30['buckets']);

        $this->get('/admin/analytics?days=7')
            ->assertOk()
            ->assertSee('队列健康')
            ->assertSee('最近 7 天失败：3')
            ->assertSee('周期内失败总数：3')
            ->assertSee('RuntimeException: second failure');
    }

    public function test_dashboard_widget_cards_render_and_respect_permission(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_READ_ONLY, 'widget');
        $this->actingAs($admin, 'admin');

        $owner = $this->makePortalUser('卡片用户', 'widget-owner@example.com');
        $family = $this->createFamilyAs($owner, '卡片家庭');
        $this->addTransaction($family, now()->startOfDay()->addHours(12));

        $this->assertTrue(AnalyticsOverview::canView());

        $this->get('/admin')
            ->assertOk()
            ->assertSee('新增家庭（近 30 天）')
            ->assertSee('活跃家庭（近 30 天）')
            ->assertSee('失败任务（近 7 天）');

        Livewire::test(AnalyticsOverview::class)
            ->assertSee('新增家庭（近 30 天）')
            ->assertSee('活跃家庭（近 30 天）')
            ->assertSee('失败任务（近 7 天）')
            ->assertSee('队列未启用或暂无数据');

        // 原有 StatsOverview 不受影响
        Livewire::test(\App\Filament\Widgets\StatsOverview::class)
            ->assertSee('用户数')
            ->assertSee('家庭数');
    }
}
