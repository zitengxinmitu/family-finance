<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budget\Models\Budget;
use App\Modules\Budget\Services\BudgetService;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Portal\Http\Requests\CopyBudgetRequest;
use App\Modules\Portal\Http\Requests\UpdateBudgetRequest;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BudgetController extends Controller
{
    public function index(Request $request, Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewBudgets', $family);

        $period = DateHelper::resolvePeriod($request->query('period'));
        $items = BudgetService::listForPeriod($family, $period);

        $totalAmountCents = null;
        $categoryAmounts = [];
        foreach ($items as $item) {
            if ($item['scope'] === Budget::SCOPE_TOTAL) {
                $totalAmountCents = (int) $item['amount_cents'];
            } else {
                $categoryAmounts[(int) $item['category_id']] = (int) $item['amount_cents'];
            }
        }

        $categories = LedgerService::listCategories($family, Category::TYPE_EXPENSE, false);

        return view('portal.budgets.index', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'period' => $period,
            'items' => $items,
            'categories' => $categories,
            'totalAmountCents' => $totalAmountCents,
            'categoryAmounts' => $categoryAmounts,
            'canManage' => Gate::forUser($user)->allows('manageBudgets', $family),
        ]);
    }

    public function update(UpdateBudgetRequest $request, Family $family): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageBudgets', $family);

        $data = $request->validated();
        BudgetService::upsert($family, $data['period'], $data['items']);

        return redirect()
            ->route('portal.budgets.index', ['family' => $family, 'period' => $data['period']])
            ->with('success', '预算已保存');
    }

    public function copy(CopyBudgetRequest $request, Family $family): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('copyBudgets', $family);

        $data = $request->validated();
        BudgetService::copy($family, $data['from_period'], $data['to_period']);

        return redirect()
            ->route('portal.budgets.index', ['family' => $family, 'period' => $data['to_period']])
            ->with('success', '预算已复制到 '.$data['to_period']);
    }
}
