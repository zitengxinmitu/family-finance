<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Report\Services\ReportService;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function monthly(Request $request, Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewReports', $family);

        $period = DateHelper::resolvePeriod($request->query('period'));

        return view('portal.reports.monthly', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'period' => $period,
            'report' => ReportService::monthly($family, $period),
        ]);
    }

    public function budgetVsActual(Request $request, Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewReports', $family);

        $period = DateHelper::resolvePeriod($request->query('period'));

        return view('portal.reports.budget_vs_actual', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'period' => $period,
            'report' => ReportService::budgetVsActual($family, $period),
        ]);
    }
}
