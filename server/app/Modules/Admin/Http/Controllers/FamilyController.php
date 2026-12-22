<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyInvite;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FamilyController extends Controller
{
    public function index(Request $request): View
    {
        $keyword = trim((string) $request->query('q', ''));
        if (mb_strlen($keyword) > 100) {
            $keyword = mb_substr($keyword, 0, 100);
        }

        $query = Family::query()
            ->with('owner')
            ->withCount(['members', 'transactions', 'accounts'])
            ->orderByDesc('id');

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%'.$keyword.'%')
                    ->orWhereHas('owner', function ($owner) use ($keyword) {
                        $owner->where('name', 'like', '%'.$keyword.'%')
                            ->orWhere('email', 'like', '%'.$keyword.'%');
                    });
            });
        }

        $families = $query->paginate(20)->withQueryString();

        return view('admin.families.index', [
            'families' => $families,
            'keyword' => $keyword,
        ]);
    }

    public function show(Family $family): View
    {
        $family->load('owner');

        $recentModels = Transaction::query()
            ->where('family_id', $family->id)
            ->with(['account', 'toAccount', 'category', 'member', 'attachments'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return view('admin.families.show', [
            'family' => $family,
            'members' => FamilyService::members($family),
            'counts' => [
                'members' => $family->members()->count(),
                'accounts' => Account::query()->where('family_id', $family->id)->count(),
                'categories' => Category::query()->where('family_id', $family->id)->count(),
                'transactions' => Transaction::query()->where('family_id', $family->id)->count(),
                'budgets' => Budget::query()->where('family_id', $family->id)->count(),
                'invites' => FamilyInvite::query()->where('family_id', $family->id)->count(),
            ],
            'accounts' => LedgerService::listAccounts($family),
            'recent' => $recentModels
                ->map(fn (Transaction $transaction) => LedgerService::presentTransaction($transaction))
                ->all(),
        ]);
    }
}
