<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\StoreAccountRequest;
use App\Modules\Ledger\Http\Requests\UpdateAccountRequest;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\LedgerService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function index(Request $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        $query = Account::query()
            ->where('family_id', $family->id)
            ->orderBy('sort')
            ->orderBy('id');

        if ($request->has('archived') && in_array((string) $request->query('archived'), ['0', '1'], true)) {
            $query->where('archived', $request->query('archived') === '1');
        }

        $accounts = $query->get();
        $balances = LedgerService::accountBalances($family, $accounts->pluck('id')->all());

        $items = $accounts
            ->map(function (Account $account) use ($balances) {
                $currentBalance = (int) $account->initial_balance_cents
                    + (int) ($balances[(int) $account->id] ?? 0);

                return LedgerService::presentAccount($account, $currentBalance);
            })
            ->all();

        return ApiResponse::success($items);
    }

    public function store(StoreAccountRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageAccounts', $family);

        $data = $request->validated();

        $account = Account::create([
            'family_id' => $family->id,
            'name' => $data['name'],
            'type' => $data['type'],
            'initial_balance_cents' => (int) ($data['initial_balance_cents'] ?? 0),
            'archived' => (bool) ($data['archived'] ?? false),
            'sort' => (int) ($data['sort'] ?? 0),
        ]);

        return ApiResponse::success(LedgerService::presentAccount($account), 'ok', 201);
    }

    public function show(Request $request, Family $family, Account $account): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureAccountInFamily($family, $account);
        Gate::authorize('view', $family);

        return ApiResponse::success(LedgerService::presentAccount($account));
    }

    public function update(UpdateAccountRequest $request, Family $family, Account $account): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureAccountInFamily($family, $account);
        Gate::authorize('manageAccounts', $family);

        $account->fill($request->validated());
        $account->save();

        return ApiResponse::success(LedgerService::presentAccount($account));
    }

    public function destroy(Request $request, Family $family, Account $account): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureAccountInFamily($family, $account);
        Gate::authorize('manageAccounts', $family);

        DB::transaction(function () use ($family, $account) {
            Family::query()->whereKey($family->id)->lockForUpdate()->first();

            $locked = Account::query()
                ->where('family_id', $family->id)
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $referenced = Transaction::withTrashed()
                ->where('family_id', $family->id)
                ->where(function ($query) use ($locked) {
                    $query->where('account_id', $locked->id)
                        ->orWhere('to_account_id', $locked->id);
                })
                ->exists();

            if ($referenced) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '该账户存在关联流水，无法删除，请改为归档',
                    409,
                );
            }

            $locked->delete();
        });

        return ApiResponse::success(null);
    }

    private function ensureAccountInFamily(Family $family, Account $account): void
    {
        if ((int) $account->family_id !== (int) $family->id) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '账户不存在', 404);
        }
    }
}
