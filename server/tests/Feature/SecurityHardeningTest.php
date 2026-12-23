<?php

namespace Tests\Feature;

use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Filament\Resources\AnnouncementResource\Pages\ListAnnouncements;
use App\Filament\Resources\CategoryTemplateResource\Pages\ListCategoryTemplates;
use App\Filament\Resources\FamilyResource\Pages\ListFamilies;
use App\Filament\Resources\HelpArticleResource\Pages\ListHelpArticles;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Http\Middleware\RestrictAdminIp;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Ledger\Models\CategoryTemplate;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Models\HelpArticle;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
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
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'security'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "security-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function createAuditLog(string $action, Carbon $createdAt): AuditLog
    {
        $log = AuditLog::create([
            'family_id' => null,
            'user_id' => null,
            'admin_id' => null,
            'action' => $action,
            'target_type' => 'test',
            'target_id' => 1,
            'changes' => null,
            'ip' => '127.0.0.1',
        ]);

        $log->forceFill(['created_at' => $createdAt])->save();

        return $log;
    }

    public function test_ip_whitelist_allows_all_when_config_is_empty(): void
    {
        config(['admin.allowed_ips' => []]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->get('/admin/login')
            ->assertOk();

        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->get('/admin')
            ->assertOk();
    }

    public function test_ip_whitelist_allows_listed_ip_and_denies_other_ips_with_warning_log(): void
    {
        config(['admin.allowed_ips' => ['203.0.113.10']]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->get('/admin/login')
            ->assertOk();

        Log::spy();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->withHeader('User-Agent', 'SecurityTestAgent/1.0')
            ->get('/admin/login')
            ->assertForbidden()
            ->assertSee('403')
            ->assertSee('当前 IP 不在后台访问白名单内，无法访问运营后台');

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context): bool {
                return $message === '后台访问被 IP 白名单拒绝'
                    && ($context['ip'] ?? null) === '203.0.113.99'
                    && ($context['path'] ?? null) === 'admin/login'
                    && ($context['user_agent'] ?? null) === 'SecurityTestAgent/1.0';
            })
            ->once();

        // 拒绝访问不写业务库
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_ip_whitelist_denies_logged_in_admin_page_and_blocks_login_page(): void
    {
        config(['admin.allowed_ips' => ['203.0.113.10']]);

        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'blocked-login');
        $this->actingAs($admin, 'admin');

        // 已登录页面同样受白名单限制
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8'])
            ->get('/admin')
            ->assertForbidden()
            ->assertSee('当前 IP 不在后台访问白名单内，无法访问运营后台');

        // 登录页同样受白名单限制
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8'])
            ->get('/admin/login')
            ->assertForbidden()
            ->assertSee('当前 IP 不在后台访问白名单内，无法访问运营后台');
    }

    public function test_ip_whitelist_supports_cidr_matching(): void
    {
        config(['admin.allowed_ips' => ['10.0.0.0/8', '2001:db8::/32']]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.24.5.6'])
            ->get('/admin/login')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::5'])
            ->get('/admin/login')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '11.0.0.1'])
            ->get('/admin/login')
            ->assertForbidden()
            ->assertSee('当前 IP 不在后台访问白名单内');

        // IPv4 / IPv6 CIDR 与单 IP 匹配逻辑
        $this->assertTrue(RestrictAdminIp::ipMatches('192.168.1.77', '192.168.1.0/24'));
        $this->assertFalse(RestrictAdminIp::ipMatches('192.168.2.10', '192.168.1.0/24'));
        $this->assertTrue(RestrictAdminIp::ipMatches('172.16.5.4', '172.16.0.0/12'));
        $this->assertFalse(RestrictAdminIp::ipMatches('172.32.0.1', '172.16.0.0/12'));
        $this->assertTrue(RestrictAdminIp::ipMatches('203.0.113.10', '203.0.113.10'));
        $this->assertFalse(RestrictAdminIp::ipMatches('203.0.113.11', '203.0.113.10'));
        $this->assertTrue(RestrictAdminIp::ipMatches('2001:db8:abcd::1', '2001:db8:abcd::/48'));
        $this->assertFalse(RestrictAdminIp::ipMatches('2001:db8:abce::1', '2001:db8:abcd::/48'));
        $this->assertTrue(RestrictAdminIp::ipMatches('::1', '::1'));
        $this->assertFalse(RestrictAdminIp::ipMatches('::2', '::1'));
    }

    public function test_ip_whitelist_does_not_affect_portal_and_api_routes(): void
    {
        config(['admin.allowed_ips' => ['203.0.113.10']]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->get('/')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->get('/portal/login')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->getJson('/api/v1/health')
            ->assertOk()
            ->assertJson(['code' => 0]);
    }

    public function test_admin_and_audit_retention_config_defaults(): void
    {
        $this->assertSame([], config('admin.allowed_ips'));
        $this->assertSame(365, config('admin.audit_retention_days'));
    }

    public function test_audit_prune_default_days_and_boundary(): void
    {
        Carbon::setTestNow('2026-12-22 12:00:00');

        $tooOld = $this->createAuditLog('test.too_old', now()->subDays(365)->subSecond());
        $boundary = $this->createAuditLog('test.boundary', now()->subDays(365));
        $recent = $this->createAuditLog('test.recent', now()->subDays(10));

        $exitCode = Artisan::call('audit:prune');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('已删除 1 条过期审计日志', $output);
        $this->assertStringContainsString('保留最近 365 天', $output);

        $this->assertDatabaseMissing('audit_logs', ['id' => $tooOld->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $boundary->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recent->id]);
    }

    public function test_audit_prune_custom_days_option(): void
    {
        Carbon::setTestNow('2026-12-22 12:00:00');

        $old = $this->createAuditLog('test.100days', now()->subDays(100));
        $kept = $this->createAuditLog('test.50days', now()->subDays(50));

        $exitCode = Artisan::call('audit:prune', ['--days' => 90]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('已删除 1 条过期审计日志', $output);
        $this->assertStringContainsString('保留最近 90 天', $output);

        $this->assertDatabaseMissing('audit_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $kept->id]);
    }

    public function test_audit_prune_uses_config_days_when_option_absent(): void
    {
        Carbon::setTestNow('2026-12-22 12:00:00');
        config(['admin.audit_retention_days' => 30]);

        $old = $this->createAuditLog('test.40days', now()->subDays(40));
        $kept = $this->createAuditLog('test.20days', now()->subDays(20));

        Artisan::call('audit:prune');
        $output = Artisan::output();

        $this->assertStringContainsString('已删除 1 条过期审计日志', $output);
        $this->assertStringContainsString('保留最近 30 天', $output);
        $this->assertDatabaseMissing('audit_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $kept->id]);
    }

    public function test_audit_prune_dry_run_does_not_delete(): void
    {
        Carbon::setTestNow('2026-12-22 12:00:00');

        $old = $this->createAuditLog('test.dry_old', now()->subDays(400));
        $boundary = $this->createAuditLog('test.dry_boundary', now()->subDays(365));
        $recent = $this->createAuditLog('test.dry_recent', now()->subDays(1));

        $exitCode = Artisan::call('audit:prune', ['--dry-run' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('预览模式：将删除 1 条过期审计日志', $output);
        $this->assertStringContainsString('保留最近 365 天', $output);

        $this->assertDatabaseCount('audit_logs', 3);
        $this->assertDatabaseHas('audit_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $boundary->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recent->id]);
    }

    public function test_audit_prune_is_scheduled_daily(): void
    {
        Artisan::call('schedule:list');
        $output = Artisan::output();

        $this->assertStringContainsString('audit:prune', $output);
    }

    public function test_destructive_actions_require_confirmation_with_chinese_description(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'confirm');
        $this->actingAs($admin, 'admin');

        $user = User::create([
            'name' => '确认测试用户',
            'email' => 'confirm-user@example.com',
            'password' => 'secret123',
        ]);
        $family = $this->createFamilyAs($user, '确认测试家庭');

        $otherAdmin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'confirm-target');

        $announcement = Announcement::create([
            'family_id' => null,
            'title' => '确认测试公告',
            'content' => '<p>正文</p>',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now(),
            'admin_id' => $admin->id,
        ]);

        $template = CategoryTemplate::create([
            'name' => '确认测试模板',
            'type' => CategoryTemplate::TYPE_EXPENSE,
            'sort' => 1,
            'is_active' => true,
        ]);

        $article = HelpArticle::create([
            'category' => '测试',
            'title' => '确认测试文章',
            'content' => '<p>正文</p>',
            'sort' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);

        // 仅打开确认弹窗，不应直接执行破坏性操作
        Livewire::test(ListUsers::class)->mountTableAction('disable', $user);
        $this->assertNull($user->fresh()->disabled_at);

        Livewire::test(ListFamilies::class)->mountTableAction('dissolve', $family);
        $this->assertDatabaseHas('families', ['id' => $family->id]);

        Livewire::test(ListAdmins::class)->mountTableAction('delete', $otherAdmin);
        $this->assertDatabaseHas('admins', ['id' => $otherAdmin->id]);

        Livewire::test(ListAnnouncements::class)->mountTableAction('delete', $announcement);
        $this->assertDatabaseHas('announcements', ['id' => $announcement->id]);

        Livewire::test(ListCategoryTemplates::class)->mountTableAction('delete', $template);
        $this->assertDatabaseHas('category_templates', ['id' => $template->id]);

        Livewire::test(ListHelpArticles::class)->mountTableAction('delete', $article);
        $this->assertDatabaseHas('help_articles', ['id' => $article->id]);

        // 中文确认文案
        Livewire::test(ListUsers::class)
            ->mountTableAction('resetPassword', $user)
            ->assertSee('重置后将撤销该用户的全部登录令牌');
        Livewire::test(ListFamilies::class)
            ->mountTableAction('transfer', $family)
            ->assertSee('原创建者保留管理员角色');
        Livewire::test(ListAnnouncements::class)
            ->mountTableAction('delete', $announcement)
            ->assertSee('删除后该公告将无法恢复');
        Livewire::test(ListCategoryTemplates::class)
            ->mountTableAction('delete', $template)
            ->assertSee('不影响已有家庭分类');
        Livewire::test(ListHelpArticles::class)
            ->mountTableAction('delete', $article)
            ->assertSee('删除后该帮助文章将无法恢复');
    }
}
