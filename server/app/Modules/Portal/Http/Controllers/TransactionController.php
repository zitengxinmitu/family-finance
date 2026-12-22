<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Ledger\Http\Requests\IndexTransactionRequest;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Portal\Http\Requests\StoreTransactionRequest;
use App\Modules\Portal\Http\Requests\UpdateTransactionRequest;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(IndexTransactionRequest $request, Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewAny', [Transaction::class, $family]);

        $filters = $request->validated();
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 15)));

        $paginator = TransactionService::queryForFamily($family, $filters)
            ->with(['account', 'toAccount', 'category', 'member', 'attachments'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $items = collect($paginator->items())
            ->map(function (Transaction $transaction) use ($user) {
                $data = LedgerService::presentTransaction($transaction);
                $editable = $transaction->type !== Transaction::TYPE_ADJUSTMENT;
                $data['can_update'] = $editable && Gate::forUser($user)->allows('update', $transaction);
                $data['can_delete'] = $editable && Gate::forUser($user)->allows('delete', $transaction);

                return $data;
            })
            ->all();

        return view('portal.transactions.index', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'filters' => $filters,
            'items' => $items,
            'paginator' => $paginator,
            'accounts' => LedgerService::listAccounts($family),
            'categories' => LedgerService::listCategories($family, null, true),
            'members' => FamilyService::members($family),
        ]);
    }

    public function create(Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('create', [Transaction::class, $family]);

        return view('portal.transactions.form', $this->formData($family, $user, null) + [
            'transaction' => null,
            'txType' => 'expense',
        ]);
    }

    public function store(StoreTransactionRequest $request, Family $family): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('create', [Transaction::class, $family]);

        $data = collect($request->validated())->except(['amount_yuan'])->all();

        TransactionService::create($family, $user, $data, null, $request->ip());

        return redirect()
            ->route('portal.transactions.index', ['family' => $family])
            ->with('success', '流水已创建');
    }

    public function edit(Family $family, Transaction $transaction): View|RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureTransactionInFamily($family, $transaction);
        Gate::authorize('update', $transaction);

        if ($transaction->type === Transaction::TYPE_ADJUSTMENT) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '对账调整流水不可编辑', 409);
        }

        return view('portal.transactions.form', $this->formData($family, $user, $transaction) + [
            'transaction' => LedgerService::presentTransaction($transaction),
            'txType' => $transaction->type,
        ]);
    }

    public function update(UpdateTransactionRequest $request, Family $family, Transaction $transaction): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureTransactionInFamily($family, $transaction);
        Gate::authorize('update', $transaction);

        $data = collect($request->validated())->except(['amount_yuan'])->all();

        TransactionService::update($transaction, $user, $data, $request->ip());

        return redirect()
            ->route('portal.transactions.index', ['family' => $family])
            ->with('success', '流水已更新');
    }

    public function destroy(Request $request, Family $family, Transaction $transaction): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureTransactionInFamily($family, $transaction);
        Gate::authorize('delete', $transaction);

        TransactionService::delete($transaction, $user, $request->ip());

        return redirect()
            ->route('portal.transactions.index', ['family' => $family])
            ->with('success', '流水已删除');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Family $family, User $user, ?Transaction $transaction): array
    {
        $expenseOptions = Transaction::query()
            ->with(['account', 'category'])
            ->where('family_id', $family->id)
            ->where('type', Transaction::TYPE_EXPENSE)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (Transaction $expense) => [
                'id' => (int) $expense->id,
                'label' => $expense->occurred_at->format('Y-m-d').' · '.Money::format((int) $expense->amount_cents)
                    .' · '.($expense->category?->name ?? '未分类')
                    .($expense->note ? ' · '.$expense->note : ''),
            ])
            ->all();

        return [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'accounts' => LedgerService::listAccounts($family, false),
            'categories' => LedgerService::listCategories($family, null, false),
            'members' => FamilyService::members($family),
            'expenseOptions' => $expenseOptions,
            'currentUserId' => (int) $user->id,
        ];
    }

    private function ensureTransactionInFamily(Family $family, Transaction $transaction): void
    {
        if ((int) $transaction->family_id !== (int) $family->id) {
            abort(404);
        }
    }
}
