<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Services\AdminStatsService;
use App\Modules\Family\Models\AuditLog;
use App\Modules\Family\Models\Family;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = AdminStatsService::dashboard();

        $recentFamilies = Family::query()
            ->with('owner')
            ->withCount('members')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $recentLogs = AuditLog::query()
            ->with(['family', 'user', 'admin'])
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return view('admin.dashboard', [
            'stats' => $stats,
            'recentFamilies' => $recentFamilies,
            'recentLogs' => $recentLogs,
        ]);
    }
}
