<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\StoreCategoryRequest;
use App\Modules\Ledger\Http\Requests\UpdateCategoryRequest;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Services\LedgerService;
use App\Support\FamilyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        $categories = LedgerService::listCategories($family, null, true);

        $parentNames = [];
        foreach ($categories as $category) {
            $parentNames[(int) $category['id']] = $category['name'];
        }

        return view('portal.categories.index', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'categories' => $categories,
            'parentNames' => $parentNames,
            'canManage' => Gate::forUser($user)->allows('manageCategories', $family),
        ]);
    }

    public function store(StoreCategoryRequest $request, Family $family): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageCategories', $family);

        LedgerService::createCategory($family, $request->validated());

        return redirect()
            ->route('portal.categories.index', ['family' => $family])
            ->with('success', '分类已创建');
    }

    public function update(UpdateCategoryRequest $request, Family $family, Category $category): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureCategoryInFamily($family, $category);
        Gate::authorize('manageCategories', $family);

        LedgerService::updateCategory($family, $category, $request->validated());

        return redirect()
            ->route('portal.categories.index', ['family' => $family])
            ->with('success', '分类已更新');
    }

    public function destroy(Request $request, Family $family, Category $category): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureCategoryInFamily($family, $category);
        Gate::authorize('manageCategories', $family);

        LedgerService::deleteCategory($family, $category);

        return redirect()
            ->route('portal.categories.index', ['family' => $family])
            ->with('success', '分类已删除');
    }

    private function ensureCategoryInFamily(Family $family, Category $category): void
    {
        if ((int) $category->family_id !== (int) $family->id) {
            abort(404);
        }
    }
}
