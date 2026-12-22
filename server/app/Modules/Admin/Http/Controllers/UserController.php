<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $keyword = trim((string) $request->query('q', ''));
        if (mb_strlen($keyword) > 100) {
            $keyword = mb_substr($keyword, 0, 100);
        }

        $query = User::query()
            ->withCount('memberships')
            ->orderByDesc('id');

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', '%'.$keyword.'%')
                    ->orWhere('email', 'like', '%'.$keyword.'%')
                    ->orWhere('phone', 'like', '%'.$keyword.'%');
            });
        }

        $users = $query->paginate(20)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'keyword' => $keyword,
        ]);
    }

    public function show(User $user): View
    {
        $memberships = FamilyMember::query()
            ->with('family')
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();

        $recentModels = Transaction::query()
            ->with(['family', 'account', 'category'])
            ->where('member_id', $user->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('admin.users.show', [
            'user' => $user,
            'identities' => $user->identities()->get(),
            'memberships' => $memberships,
            'createdTransactionsCount' => Transaction::query()->where('created_by', $user->id)->count(),
            'memberTransactionsCount' => Transaction::query()->where('member_id', $user->id)->count(),
            'recent' => $recentModels
                ->map(fn (Transaction $transaction) => LedgerService::presentTransaction($transaction) + [
                    'family_name' => $transaction->family?->name,
                ])
                ->all(),
        ]);
    }
}
