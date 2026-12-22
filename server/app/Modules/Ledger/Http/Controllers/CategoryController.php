<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\StoreCategoryRequest;
use App\Modules\Ledger\Http\Requests\UpdateCategoryRequest;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Services\LedgerService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(Request $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        $type = $request->query('type');
        $type = is_string($type) && in_array($type, Category::TYPES, true) ? $type : null;

        return ApiResponse::success(
            LedgerService::listCategories($family, $type, $request->boolean('include_archived')),
        );
    }

    public function store(StoreCategoryRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageCategories', $family);

        $category = LedgerService::createCategory($family, $request->validated());

        return ApiResponse::success(LedgerService::presentCategory($category), 'ok', 201);
    }

    public function show(Request $request, Family $family, Category $category): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureCategoryInFamily($family, $category);
        Gate::authorize('view', $family);

        return ApiResponse::success(LedgerService::presentCategory($category));
    }

    public function update(UpdateCategoryRequest $request, Family $family, Category $category): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureCategoryInFamily($family, $category);
        Gate::authorize('manageCategories', $family);

        $category = LedgerService::updateCategory($family, $category, $request->validated());

        return ApiResponse::success(LedgerService::presentCategory($category));
    }

    public function destroy(Request $request, Family $family, Category $category): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureCategoryInFamily($family, $category);
        Gate::authorize('manageCategories', $family);

        LedgerService::deleteCategory($family, $category);

        return ApiResponse::success(null);
    }

    private function ensureCategoryInFamily(Family $family, Category $category): void
    {
        if ((int) $category->family_id !== (int) $family->id) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '分类不存在', 404);
        }
    }
}
