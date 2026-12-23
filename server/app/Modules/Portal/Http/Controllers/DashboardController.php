<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budget\Services\BudgetService;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Notification\Services\AnnouncementService;
use App\Modules\Report\Services\ReportService;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $families = FamilyService::familiesOf($user);
        $hadFamilies = $families !== [];

        if ($families !== []) {
            $familyIds = collect($families)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $disabledIds = Family::query()
                ->whereIn('id', $familyIds)
                ->whereNotNull('disabled_at')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($disabledIds !== []) {
                $families = array_values(array_filter(
                    $families,
                    fn (array $family): bool => ! in_array((int) $family['id'], $disabledIds, true),
                ));
            }
        }

        if ($families === []) {
            if ($hadFamilies) {
                $request->session()->now('error', '当前家庭已被停用，暂无法访问');
            }

            return view('portal.dashboard', [
                'family' => null,
                'role' => null,
                'period' => now()->format('Y-m'),
                'report' => null,
                'budgets' => [],
                'accounts' => [],
                'recent' => [],
                'announcements' => AnnouncementService::globalPublished(3),
            ]);
        }

        $preferred = (int) $request->session()->get('portal_family_id', 0);
        $chosen = collect($families)->firstWhere('id', $preferred) ?? $families[0];

        return redirect()->route('portal.families.dashboard', ['family' => $chosen['id']]);
    }

    public function show(Request $request, Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        $request->session()->put('portal_family_id', (int) $family->id);

        $period = DateHelper::resolvePeriod($request->query('period'));

        $recentModels = Transaction::query()
            ->where('family_id', $family->id)
            ->with(['account', 'toAccount', 'category', 'member', 'attachments'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return view('portal.dashboard', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'period' => $period,
            'report' => ReportService::monthly($family, $period),
            'budgets' => BudgetService::listForPeriod($family, $period),
            'accounts' => LedgerService::listAccounts($family, false),
            'recent' => $recentModels
                ->map(fn (Transaction $transaction) => LedgerService::presentTransaction($transaction))
                ->all(),
            'announcements' => AnnouncementService::forFamily((int) $family->id, 3),
        ]);
    }
}
