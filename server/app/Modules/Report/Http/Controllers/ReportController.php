<?php

namespace App\Modules\Report\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Report\Http\Requests\BudgetVsActualRequest;
use App\Modules\Report\Http\Requests\MonthlyReportRequest;
use App\Modules\Report\Services\ReportService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function monthly(MonthlyReportRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = Family::query()->findOrFail((int) $data['family_id']);

        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewReports', $family);

        return ApiResponse::success(ReportService::monthly($family, $data['period']));
    }

    public function budgetVsActual(BudgetVsActualRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = Family::query()->findOrFail((int) $data['family_id']);

        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewReports', $family);

        return ApiResponse::success(ReportService::budgetVsActual($family, $data['period']));
    }
}
