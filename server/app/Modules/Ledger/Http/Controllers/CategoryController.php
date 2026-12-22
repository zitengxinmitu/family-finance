<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\StoreCategoryRequest;
use App\Modules\Ledger\Http\Requests\UpdateCategoryRequest;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\LedgerService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(Request $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        $query = Category::query()
            ->where('family_id', $family->id)
            ->orderBy('sort')
            ->orderBy('id');

        $type = $request->query('type');
        if (in_array($type, Category::TYPES, true)) {
            $query->where('type', $type);
        }

        if (! $request->boolean('include_archived')) {
            $query->where('archived', false);
        }

        $items = $query->get()
            ->map(fn (Category $category) => LedgerService::presentCategory($category))
            ->all();

        return ApiResponse::success($items);
    }

    public function store(StoreCategoryRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('manageCategories', $family);

        $data = $request->validated();

        $category = Category::create([
            'family_id' => $family->id,
            'parent_id' => isset($data['parent_id']) ? (int) $data['parent_id'] : null,
            'type' => $data['type'],
            'name' => $data['name'],
            'icon' => $data['icon'] ?? null,
            'sort' => (int) ($data['sort'] ?? 0),
            'archived' => (bool) ($data['archived'] ?? false),
        ]);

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

        $data = $request->validated();

        $category = DB::transaction(function () use ($family, $category, $data) {
            Family::query()->whereKey($family->id)->lockForUpdate()->first();

            $locked = Category::query()
                ->where('family_id', $family->id)
                ->whereKey($category->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->fill($data);
            $locked->save();

            return $locked;
        });

        return ApiResponse::success(LedgerService::presentCategory($category));
    }

    public function destroy(Request $request, Family $family, Category $category): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        $this->ensureCategoryInFamily($family, $category);
        Gate::authorize('manageCategories', $family);

        DB::transaction(function () use ($family, $category) {
            Family::query()->whereKey($family->id)->lockForUpdate()->first();

            $locked = Category::query()
                ->where('family_id', $family->id)
                ->whereKey($category->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasChildren = Category::query()
                ->where('family_id', $family->id)
                ->where('parent_id', $locked->id)
                ->exists();

            if ($hasChildren) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '该分类存在子分类，无法删除，请改为归档',
                    409,
                );
            }

            $referencedByTransactions = Transaction::withTrashed()
                ->where('family_id', $family->id)
                ->where('category_id', $locked->id)
                ->exists();

            if ($referencedByTransactions) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '该分类存在关联流水，无法删除，请改为归档',
                    409,
                );
            }

            $referencedByBudgets = Budget::query()
                ->where('family_id', $family->id)
                ->where('category_id', $locked->id)
                ->exists();

            if ($referencedByBudgets) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '该分类存在关联预算，无法删除，请改为归档',
                    409,
                );
            }

            $locked->delete();
        });

        return ApiResponse::success(null);
    }

    private function ensureCategoryInFamily(Family $family, Category $category): void
    {
        if ((int) $category->family_id !== (int) $family->id) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '分类不存在', 404);
        }
    }
}
