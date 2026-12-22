<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\IndexTransactionRequest;
use App\Modules\Ledger\Http\Requests\StoreTransactionRequest;
use App\Modules\Ledger\Http\Requests\UpdateTransactionRequest;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Ledger\Services\TransactionService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TransactionController extends Controller
{
    public function index(IndexTransactionRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewAny', [Transaction::class, $family]);

        $filters = $request->validated();

        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);

        $paginator = TransactionService::queryForFamily($family, $filters)
            ->with(['account', 'toAccount', 'category', 'member', 'attachments'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $items = collect($paginator->items())
            ->map(fn (Transaction $transaction) => LedgerService::presentTransaction($transaction))
            ->all();

        return ApiResponse::success([
            'items' => $items,
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public function store(StoreTransactionRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('create', [Transaction::class, $family]);

        $result = TransactionService::create(
            $family,
            $user,
            $request->validated(),
            $request->header('Idempotency-Key'),
            $request->ip(),
        );

        return ApiResponse::success(
            $result['transaction'],
            'ok',
            $result['replayed'] ? 200 : 201,
        );
    }

    public function show(Request $request, Family $family, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureTransactionInFamily($family, $transaction);
        Gate::authorize('view', $transaction);

        return ApiResponse::success(LedgerService::presentTransaction($transaction));
    }

    public function update(UpdateTransactionRequest $request, Family $family, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureTransactionInFamily($family, $transaction);
        Gate::authorize('update', $transaction);

        $updated = TransactionService::update(
            $transaction,
            $user,
            $request->validated(),
            $request->ip(),
        );

        return ApiResponse::success($updated);
    }

    public function destroy(Request $request, Family $family, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureTransactionInFamily($family, $transaction);
        Gate::authorize('delete', $transaction);

        TransactionService::delete($transaction, $user, $request->ip());

        return ApiResponse::success(null);
    }

    private function ensureTransactionInFamily(Family $family, Transaction $transaction): void
    {
        if ((int) $transaction->family_id !== (int) $family->id) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '流水不存在', 404);
        }
    }
}
