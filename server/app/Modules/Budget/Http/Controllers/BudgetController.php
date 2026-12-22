<?php

namespace App\Modules\Budget\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budget\Http\Requests\BudgetIndexRequest;
use App\Modules\Budget\Http\Requests\CopyBudgetRequest;
use App\Modules\Budget\Http\Requests\UpdateBudgetRequest;
use App\Modules\Budget\Services\BudgetService;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\AuditLogService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class BudgetController extends Controller
{
    public function index(BudgetIndexRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = Family::query()->findOrFail((int) $data['family_id']);

        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewBudgets', $family);

        return ApiResponse::success([
            'period' => $data['period'],
            'items' => BudgetService::listForPeriod($family, $data['period']),
        ]);
    }

    public function update(UpdateBudgetRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = Family::query()->findOrFail((int) $data['family_id']);

        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageBudgets', $family);

        $items = BudgetService::upsert($family, $data['period'], $data['items']);

        AuditLogService::record(
            (int) $family->id,
            (int) $user->id,
            'budget.update',
            'budget',
            null,
            ['period' => $data['period'], 'items' => $data['items']],
            $request->ip(),
        );

        return ApiResponse::success([
            'period' => $data['period'],
            'items' => $items,
        ]);
    }

    public function copy(CopyBudgetRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = Family::query()->findOrFail((int) $data['family_id']);

        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('copyBudgets', $family);

        $overwrite = (bool) ($data['overwrite'] ?? false);
        $items = BudgetService::copy($family, $data['from_period'], $data['to_period'], $overwrite);

        AuditLogService::record(
            (int) $family->id,
            (int) $user->id,
            'budget.copy',
            'budget',
            null,
            [
                'from_period' => $data['from_period'],
                'to_period' => $data['to_period'],
                'overwrite' => $overwrite,
            ],
            $request->ip(),
        );

        return ApiResponse::success([
            'from_period' => $data['from_period'],
            'to_period' => $data['to_period'],
            'items' => $items,
        ]);
    }
}
