<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Portal\Http\Requests\StoreAccountRequest;
use App\Modules\Portal\Http\Requests\UpdateAccountRequest;
use App\Support\FamilyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        return view('portal.accounts.index', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'accounts' => LedgerService::listAccounts($family),
            'canManage' => Gate::forUser($user)->allows('manageAccounts', $family),
        ]);
    }

    public function store(StoreAccountRequest $request, Family $family): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageAccounts', $family);

        $data = collect($request->validated())->except(['initial_balance_yuan'])->all();
        LedgerService::createAccount($family, $data);

        return redirect()
            ->route('portal.accounts.index', ['family' => $family])
            ->with('success', '账户已创建');
    }

    public function update(UpdateAccountRequest $request, Family $family, Account $account): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureAccountInFamily($family, $account);
        Gate::authorize('manageAccounts', $family);

        $data = collect($request->validated())->except(['initial_balance_yuan'])->all();
        LedgerService::updateAccount($account, $data);

        return redirect()
            ->route('portal.accounts.index', ['family' => $family])
            ->with('success', '账户已更新');
    }

    public function destroy(Request $request, Family $family, Account $account): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureAccountInFamily($family, $account);
        Gate::authorize('manageAccounts', $family);

        LedgerService::deleteAccount($family, $account);

        return redirect()
            ->route('portal.accounts.index', ['family' => $family])
            ->with('success', '账户已删除');
    }

    private function ensureAccountInFamily(Family $family, Account $account): void
    {
        if ((int) $account->family_id !== (int) $family->id) {
            abort(404);
        }
    }
}
