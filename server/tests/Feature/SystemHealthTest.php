<?php

namespace Tests\Feature;

use App\Filament\Pages\SystemHealth;
use App\Models\Admin;
use App\Models\FailedJob;
use App\Models\User;
use App\Modules\Admin\Services\SystemHealthService;
use App\Support\AdminPermissions;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    private ?string $tempLogPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        if ($this->tempLogPath !== null && is_file($this->tempLogPath)) {
            @unlink($this->tempLogPath);
        }

        parent::tearDown();
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'system'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "system-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function createFailedJobsTable(): void
    {
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    private function createJobsTable(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserve_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    public function test_system_page_permissions_matrix(): void
    {
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'perm-super');
        $this->actingAs($super, 'admin');

        $this->assertTrue(AdminPermissions::allows($super, AdminPermissions::VIEW_SYSTEM));
        $this->assertTrue(AdminPermissions::allows($super, AdminPermissions::MANAGE_FAILED_JOBS));
        $this->assertTrue(SystemHealth::canAccess());

        $this->get('/admin/system')
            ->assertOk()
            ->assertSee('系统健康')
            ->assertSee('系统运行状态');

        foreach ([Admin::ROLE_OPERATOR, Admin::ROLE_FINANCE, Admin::ROLE_READ_ONLY] as $index => $role) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $admin = $this->makeAdmin($role, 'perm-deny-'.$index);
            $this->actingAs($admin, 'admin');

            $this->assertFalse(AdminPermissions::allows($admin, AdminPermissions::VIEW_SYSTEM));
            $this->assertFalse(AdminPermissions::allows($admin, AdminPermissions::MANAGE_FAILED_JOBS));
            $this->assertFalse(SystemHealth::canAccess());

            $this->get('/admin/system')
                ->assertForbidden()
                ->assertSee('无权限执行此操作');
        }
    }

    public function test_guest_and_portal_user_cannot_access_system_page(): void
    {
        // 游客被重定向到运营端登录页
        $this->get('/admin/system')->assertRedirect(route('filament.admin.auth.login'));

        $portalUser = User::create([
            'name' => '门户用户',
            'email' => 'system-portal@example.com',
            'password' => 'secret123',
        ]);
        $this->actingAs($portalUser, 'web');
        $this->get('/admin/system')->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_app_database_storage_and_version_sections_render(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'info');
        $this->actingAs($admin, 'admin');

        $dbInfo = SystemHealthService::databaseInfo();
        $this->assertNotSame('', $dbInfo['driver']);
        $this->assertNotSame('', $dbInfo['version']);

        $storageInfo = SystemHealthService::storageInfo();
        $this->assertCount(2, $storageInfo['checks']);
        $this->assertSame('storage 目录', $storageInfo['checks'][0]['label']);
        $this->assertSame('public 上传目录', $storageInfo['checks'][1]['label']);

        $gitCommit = SystemHealthService::gitCommit();
        $this->assertTrue($gitCommit === '未知' || preg_match('/^[0-9a-f]{7,40}$/i', $gitCommit) === 1);

        $response = $this->get('/admin/system')->assertOk();
        $response
            ->assertSee('应用信息')
            ->assertSee('PHP 版本')
            ->assertSee(PHP_VERSION)
            ->assertSee('Laravel 版本')
            ->assertSee(app()->version())
            ->assertSee('APP_ENV')
            ->assertSee((string) config('app.env'))
            ->assertSee('APP_DEBUG')
            ->assertSee('时区')
            ->assertSee((string) config('app.timezone'))
            ->assertSee('缓存驱动')
            ->assertSee((string) config('cache.default'))
            ->assertSee('队列驱动')
            ->assertSee((string) config('queue.default'))
            ->assertSee('会话驱动')
            ->assertSee((string) config('session.driver'))
            ->assertSee('数据库')
            ->assertSee('连接名')
            ->assertSee((string) config('database.default'))
            ->assertSee((string) $dbInfo['driver'])
            ->assertSee((string) $dbInfo['version'])
            ->assertSee('存储')
            ->assertSee('磁盘总计')
            ->assertSee('storage 目录')
            ->assertSee('public 上传目录')
            ->assertSee($storageInfo['checks'][0]['status'])
            ->assertSee('版本')
            ->assertSee($gitCommit);
    }

    public function test_backup_unconfigured_status_is_shown_truthfully(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'backup');
        $this->actingAs($admin, 'admin');

        $backup = SystemHealthService::backupInfo();
        $this->assertFalse($backup['configured']);
        $this->assertSame('未配置', $backup['status']);
        $this->assertStringContainsString('未配置', $backup['detail']);

        $this->get('/admin/system')
            ->assertOk()
            ->assertSee('备份')
            ->assertSee('备份状态')
            ->assertSee('未配置')
            ->assertSee('当前未配置备份方案')
            ->assertDontSee('备份成功')
            ->assertDontSee('最近备份时间');
    }

    public function test_failed_jobs_stats_retry_and_delete_with_audit(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'failed-jobs');
        $this->actingAs($admin, 'admin');

        $this->createJobsTable();
        $this->createFailedJobsTable();

        // jobs 表中已有一条待处理任务
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{"displayName":"ExistingJob"}',
            'attempts' => 0,
            'reserve_at' => null,
            'available_at' => now()->timestamp,
            'created_at' => now()->timestamp,
        ]);

        $failedAtA = now()->subMinutes(10);
        $failedAtB = now()->subMinutes(5);

        $jobAId = DB::table('failed_jobs')->insertGetId([
            'uuid' => 'uuid-failed-a',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{"displayName":"App\\\\Jobs\\\\FirstJob"}',
            'exception' => "RuntimeException: first boom\n#0 trace",
            'failed_at' => $failedAtA,
        ]);
        $jobBId = DB::table('failed_jobs')->insertGetId([
            'uuid' => 'uuid-failed-b',
            'connection' => 'database',
            'queue' => 'emails',
            'payload' => '{"displayName":"App\\\\Jobs\\\\SecondJob"}',
            'exception' => "LogicException: second boom\n#0 trace",
            'failed_at' => $failedAtB,
        ]);

        $queue = SystemHealthService::queueInfo();
        $this->assertTrue($queue['jobs_available']);
        $this->assertSame(1, $queue['pending']);
        $this->assertTrue($queue['failed_available']);
        $this->assertSame(2, $queue['failed_count']);
        $this->assertCount(2, $queue['recent']);
        $this->assertSame('uuid-failed-b', $queue['recent'][0]['uuid']);
        $this->assertSame('LogicException: second boom', $queue['recent'][0]['exception_summary']);

        $this->get('/admin/system')
            ->assertOk()
            ->assertSee('待处理任务：1')
            ->assertSee('失败任务：2')
            ->assertSee('uuid-failed-a')
            ->assertSee('uuid-failed-b')
            ->assertSee('RuntimeException: first boom')
            ->assertSee('LogicException: second boom')
            ->assertSee('重试')
            ->assertSee('删除');

        // 重试：重新入队并移除失败记录，写审计
        $jobA = FailedJob::query()->findOrFail($jobAId);
        Livewire::test(SystemHealth::class)
            ->callTableAction('retry', $jobA);

        $this->assertDatabaseMissing('failed_jobs', ['id' => $jobAId]);
        $this->assertDatabaseHas('failed_jobs', ['id' => $jobBId]);
        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertDatabaseHas('jobs', [
            'queue' => 'default',
            'payload' => '{"displayName":"App\\\\Jobs\\\\FirstJob"}',
            'attempts' => 0,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'system.failed_job.retry',
            'target_type' => 'failed_job',
            'target_id' => $jobAId,
            'family_id' => null,
        ]);

        // 删除：移除失败记录，写审计
        $jobB = FailedJob::query()->findOrFail($jobBId);
        Livewire::test(SystemHealth::class)
            ->callTableAction('delete', $jobB);

        $this->assertDatabaseMissing('failed_jobs', ['id' => $jobBId]);
        $this->assertSame(2, DB::table('jobs')->count());
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'system.failed_job.delete',
            'target_type' => 'failed_job',
            'target_id' => $jobBId,
            'family_id' => null,
        ]);
    }

    public function test_jobs_and_failed_jobs_tables_missing_degrade_gracefully(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'missing-tables');
        $this->actingAs($admin, 'admin');

        $this->assertFalse(Schema::hasTable('jobs'));
        $this->assertFalse(Schema::hasTable('failed_jobs'));

        $queue = SystemHealthService::queueInfo();
        $this->assertFalse($queue['jobs_available']);
        $this->assertSame(0, $queue['pending']);
        $this->assertStringContainsString('jobs', (string) $queue['jobs_message']);
        $this->assertFalse($queue['failed_available']);
        $this->assertSame(0, $queue['failed_count']);
        $this->assertSame([], $queue['recent']);
        $this->assertStringContainsString('failed_jobs', (string) $queue['failed_message']);

        $this->get('/admin/system')
            ->assertOk()
            ->assertSee('待处理任务：0')
            ->assertSee('失败任务：0')
            ->assertSee('未检测到 jobs 队列表')
            ->assertSee('未检测到 failed_jobs 表')
            ->assertSee('系统运行状态');

        $this->assertFalse(SystemHealthService::retryFailedJob(1)['ok']);
        $this->assertStringContainsString('失败任务表不存在', SystemHealthService::retryFailedJob(1)['message']);
        $this->assertFalse(SystemHealthService::deleteFailedJob(1)['ok']);
        $this->assertStringContainsString('失败任务表不存在', SystemHealthService::deleteFailedJob(1)['message']);

        // 只有 failed_jobs 表、没有 jobs 表时重试优雅失败且不删除记录
        $this->createFailedJobsTable();
        $id = DB::table('failed_jobs')->insertGetId([
            'uuid' => 'uuid-orphan',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{"displayName":"OrphanJob"}',
            'exception' => 'RuntimeException: orphan',
            'failed_at' => now(),
        ]);

        $result = SystemHealthService::retryFailedJob($id);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('jobs', $result['message']);
        $this->assertDatabaseHas('failed_jobs', ['id' => $id]);
    }

    public function test_logs_listing_tail_limit_and_redaction(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'logs');
        $this->actingAs($admin, 'admin');

        $name = 'feature-system-test-'.uniqid().'.log';
        $path = storage_path('logs/'.$name);
        $this->tempLogPath = $path;

        $lines = [];
        for ($i = 1; $i <= 250; $i++) {
            if ($i === 1) {
                $lines[] = '2026-12-22 00:00:00 local.INFO OLD_LINE_MARKER first line';
            } elseif ($i === 246) {
                $lines[] = '2026-12-22 23:59:55 local.ERROR api_key=raw-api-key';
            } elseif ($i === 247) {
                $lines[] = '2026-12-22 23:59:56 local.ERROR client_secret: raw-client-secret';
            } elseif ($i === 248) {
                $lines[] = '2026-12-22 23:59:57 local.ERROR Authorization: Bearer raw-bearer-token';
            } elseif ($i === 249) {
                $lines[] = '2026-12-22 23:59:58 local.ERROR {"token": "tok-raw-123"}';
            } elseif ($i === 250) {
                $lines[] = '2026-12-22 23:59:59 local.ERROR password=super-secret-pass';
            } else {
                $lines[] = '2026-12-22 12:00:00 local.INFO filler line '.$i;
            }
        }
        file_put_contents($path, implode("\n", $lines)."\n");

        // 服务层：仅返回最近 200 行且脱敏
        $logs = SystemHealthService::logsInfo($name);
        $this->assertNotNull($logs['selected']);
        $this->assertSame($name, $logs['selected']['name']);
        $this->assertCount(200, $logs['lines']);
        $this->assertStringNotContainsString('OLD_LINE_MARKER', implode("\n", $logs['lines']));

        $joined = implode("\n", $logs['lines']);
        $this->assertStringContainsString('***', $joined);
        $this->assertStringNotContainsString('super-secret-pass', $joined);
        $this->assertStringNotContainsString('tok-raw-123', $joined);
        $this->assertStringNotContainsString('raw-bearer-token', $joined);
        $this->assertStringNotContainsString('raw-client-secret', $joined);
        $this->assertStringNotContainsString('raw-api-key', $joined);

        // 页面展示日志列表与脱敏后的最后 200 行
        $this->get('/admin/system?log='.urlencode($name))
            ->assertOk()
            ->assertSee($name)
            ->assertSee('敏感信息已脱敏')
            ->assertSee('filler line 60')
            ->assertSee('***')
            ->assertDontSee('OLD_LINE_MARKER')
            ->assertDontSee('super-secret-pass')
            ->assertDontSee('tok-raw-123')
            ->assertDontSee('raw-bearer-token')
            ->assertDontSee('raw-client-secret')
            ->assertDontSee('raw-api-key');

        // 路径穿越/不存在的日志名安全提示，不读取其他文件
        $this->get('/admin/system?log='.urlencode('../../.env'))
            ->assertOk()
            ->assertSee('所选日志文件不存在或已被移除');

        // 直接测试脱敏规则
        $redacted = SystemHealthService::redact(
            'password=abc123 token: xyz Authorization: Bearer eyJhbGciOi secret="my secret value" "api_key": "raw-key"'
        );
        $this->assertStringContainsString('***', $redacted);
        $this->assertStringNotContainsString('abc123', $redacted);
        $this->assertStringNotContainsString('xyz', $redacted);
        $this->assertStringNotContainsString('eyJhbGciOi', $redacted);
        $this->assertStringNotContainsString('my secret value', $redacted);
        $this->assertStringNotContainsString('raw-key', $redacted);
    }

    public function test_schedule_list_failure_degrades_with_chinese_message(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'schedule');
        $this->actingAs($admin, 'admin');

        Artisan::shouldReceive('call')
            ->andThrow(new RuntimeException('schedule failed'));

        $result = SystemHealthService::scheduleList();
        $this->assertFalse($result['ok']);
        $this->assertSame('获取定时任务列表失败，请稍后重试', $result['message']);

        Livewire::test(SystemHealth::class)
            ->assertOk()
            ->assertSee('定时任务')
            ->assertSee('获取定时任务列表失败，请稍后重试')
            ->assertSee('应用信息')
            ->assertSee('备份');
    }
}
