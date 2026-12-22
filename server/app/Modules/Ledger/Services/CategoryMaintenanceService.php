<?php

namespace App\Modules\Ledger\Services;

use App\Models\Admin;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CategoryMaintenanceService
{
    public const AUDIT_ACTION = 'category.batch_archive_by_admin';

    /**
     * 查询家庭中未使用（无流水、无预算）且未归档的分类。
     *
     * @return Collection<int, Category>
     */
    public static function unusedCategories(Family $family): Collection
    {
        $usedCategoryIds = Transaction::withTrashed()
            ->where('family_id', (int) $family->id)
            ->whereNotNull('category_id')
            ->distinct()
            ->pluck('category_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $budgetCategoryIds = Budget::query()
            ->where('family_id', (int) $family->id)
            ->whereNotNull('category_id')
            ->distinct()
            ->pluck('category_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $excludedIds = array_values(array_unique(array_merge($usedCategoryIds, $budgetCategoryIds)));

        $query = Category::query()
            ->where('family_id', (int) $family->id)
            ->where('archived', false)
            ->orderBy('sort')
            ->orderBy('id');

        if ($excludedIds !== []) {
            $query->whereNotIn('id', $excludedIds);
        }

        return $query->get();
    }

    /**
     * 批量归档未使用分类（不删除分类，不触碰有流水/预算的分类）。
     *
     * @return array{count: int, category_ids: array<int, int>, categories: array<int, array{id: int, name: string, type: string}>}
     */
    public static function archiveUnused(Family $family, Admin $admin, ?string $ip = null): array
    {
        return DB::transaction(function () use ($family, $admin, $ip): array {
            $categories = self::unusedCategories($family);
            $ids = [];
            $summary = [];

            foreach ($categories as $category) {
                $ids[] = (int) $category->id;
                $summary[] = [
                    'id' => (int) $category->id,
                    'name' => (string) $category->name,
                    'type' => (string) $category->type,
                ];
            }

            if ($ids !== []) {
                Category::query()
                    ->where('family_id', (int) $family->id)
                    ->whereIn('id', $ids)
                    ->where('archived', false)
                    ->update(['archived' => true]);
            }

            AuditLogService::recordAdmin(
                $admin,
                self::AUDIT_ACTION,
                'family',
                (int) $family->id,
                [
                    'family_id' => (int) $family->id,
                    'archived_count' => count($ids),
                    'category_ids' => $ids,
                    'categories' => $summary,
                ],
                (int) $family->id,
                $ip,
            );

            return [
                'count' => count($ids),
                'category_ids' => $ids,
                'categories' => $summary,
            ];
        });
    }
}
