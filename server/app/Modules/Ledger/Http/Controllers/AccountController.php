<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\StoreAccountRequest;
use App\Modules\Ledger\Http\Requests\UpdateAccountRequest;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Services\LedgerService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function index(Request $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        $archived = null;
        if ($request->has('archived') && in_array((string) $request->query('archived'), ['0', '1'], true)) {
            $archived = $request->query('archived') === '1';
        }

        return ApiResponse::success(LedgerService::listAccounts($family, $archived));
    }

    public function store(StoreAccountRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageAccounts', $family);

        $account = LedgerService::createAccount($family, $request->validated());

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

        $account = LedgerService::updateAccount($account, $request->validated());

        return ApiResponse::success(LedgerService::presentAccount($account));
    }

    public function destroy(Request $request, Family $family, Account $account): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureAccountInFamily($family, $account);
        Gate::authorize('manageAccounts', $family);

        LedgerService::deleteAccount($family, $account);

        return ApiResponse::success(null);
    }

    private function ensureAccountInFamily(Family $family, Account $account): void
    {
        if ((int) $account->family_id !== (int) $family->id) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '账户不存在', 404);
        }
    }
}
