<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $familyIdRaw = (string) $request->query('family_id', '');
        $userIdRaw = (string) $request->query('user_id', '');
        $actionRaw = trim((string) $request->query('action', ''));
        $dateFromRaw = (string) $request->query('date_from', '');
        $dateToRaw = (string) $request->query('date_to', '');

        $filters = [
            'family_id' => ctype_digit($familyIdRaw) ? (int) $familyIdRaw : null,
            'user_id' => ctype_digit($userIdRaw) ? (int) $userIdRaw : null,
            'action' => $actionRaw !== '' ? mb_substr($actionRaw, 0, 64) : null,
            'date_from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFromRaw) ? $dateFromRaw : null,
            'date_to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateToRaw) ? $dateToRaw : null,
        ];

        $query = AuditLog::query()
            ->with(['family', 'user', 'admin'])
            ->orderByDesc('id');

        if ($filters['family_id'] !== null) {
            $query->where('family_id', $filters['family_id']);
        }

        if ($filters['user_id'] !== null) {
            $query->where('user_id', $filters['user_id']);
        }

        if ($filters['action'] !== null) {
            $query->where('action', $filters['action']);
        }

        if ($filters['date_from'] !== null) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== null) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $logs = $query->paginate(20)->withQueryString();

        $actions = AuditLog::query()
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->all();

        return view('admin.audit_logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'actions' => $actions,
        ]);
    }
}
