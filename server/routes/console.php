<?php

use App\Modules\Ledger\Models\IdempotencyKey;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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
