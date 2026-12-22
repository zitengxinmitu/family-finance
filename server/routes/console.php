<?php

use App\Modules\Family\Models\AuditLog;
use App\Modules\Ledger\Models\IdempotencyKey;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('idempotency:prune {--days=7}', function () {
    $days = max(1, (int) $this->option('days'));
    $deleted = IdempotencyKey::query()
        ->where('created_at', '<', now()->subDays($days))
        ->delete();

    $this->info("已清理 {$deleted} 条过期幂等记录");
})->purpose('清理过期的 Idempotency-Key 记录');

Artisan::command('audit:prune {--days= : 保留天数，默认读取 config/admin.php} {--dry-run : 仅统计不删除}', function () {
    $optionDays = $this->option('days');
    $days = $optionDays !== null && $optionDays !== ''
        ? (int) $optionDays
        : (int) config('admin.audit_retention_days', 365);
    $days = max(1, $days);
    $cutoff = now()->subDays($days);
    $dryRun = (bool) $this->option('dry-run');

    if ($dryRun) {
        $count = AuditLog::query()->where('created_at', '<', $cutoff)->count();
        $this->info("预览模式：将删除 {$count} 条过期审计日志（保留最近 {$days} 天）");

        return 0;
    }

    $deleted = 0;

    do {
        $ids = AuditLog::query()
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->limit(500)
            ->pluck('id')
            ->all();

        if ($ids === []) {
            break;
        }

        $deleted += AuditLog::query()->whereIn('id', $ids)->delete();
    } while (count($ids) === 500);

    $this->info("已删除 {$deleted} 条过期审计日志（保留最近 {$days} 天）");

    return 0;
})->purpose('按保留天数清理过期审计日志');

Schedule::command('audit:prune')->daily();
