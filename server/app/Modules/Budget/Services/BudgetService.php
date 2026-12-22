<?php

namespace App\Modules\Budget\Services;

use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use Illuminate\Support\Facades\DB;

class BudgetService
{
    /**
     * 预算已用金额（整数分）：
     * - 总预算：全部支出 - 全部退款（转账、对账调整不计）
     * - 分类预算：该分类支出 - 该分类退款（退款按负支出计入原支出分类）
     * 已用金额最低为 0，跨月退款不会产生负数预算用量。
     */
    public static function usedCents(int $familyId, string $period, string $scope, ?int $categoryId = 0): int
    {
        $usage = self::usageForPeriod($familyId, $period);

        if ($scope === Budget::SCOPE_CATEGORY) {
            return (int) ($usage['categories'][(int) $categoryId] ?? 0);
        }

        return (int) $usage['total'];
    }

    /**
     * 一次聚合查询计算周期内总已用与各分类已用，避免逐条预算查询。
     * 退款按关联原支出的分类归属统计，原支出缺失时回退到退款自身分类。
     *
     * @return array{total: int, categories: array<int, int>}
     */
    public static function usageForPeriod(int $familyId, string $period): array
    {
        [$start, $end] = DateHelper::monthRange($period);

        $categoryExpression = "CASE WHEN t.type = 'refund' THEN COALESCE(r.category_id, t.category_id) ELSE t.category_id END";

        $rows = DB::table('transactions as t')
            ->leftJoin('transactions as r', function ($join) {
                $join->on('r.id', '=', 't.related_transaction_id')
                    ->on('r.family_id', '=', 't.family_id')
                    ->whereNull('r.deleted_at');
            })
            ->whereNull('t.deleted_at')
            ->where('t.family_id', $familyId)
            ->whereBetween('t.occurred_at', [$start, $end])
            ->whereIn('t.type', [Transaction::TYPE_EXPENSE, Transaction::TYPE_REFUND])
            ->selectRaw("{$categoryExpression} as effective_category_id")
            ->selectRaw('t.type as type, SUM(t.amount_cents) as total')
            ->groupByRaw("{$categoryExpression}, t.type")
            ->get();

        $total = 0;
        $categories = [];

        foreach ($rows as $row) {
            $amount = (int) $row->total;
            $delta = $row->type === Transaction::TYPE_EXPENSE ? $amount : -$amount;
            $total += $delta;

            if ($row->effective_category_id !== null) {
                $categoryId = (int) $row->effective_category_id;
                $categories[$categoryId] = ($categories[$categoryId] ?? 0) + $delta;
            }
        }

        $total = max(0, $total);
        foreach ($categories as $categoryId => $used) {
            $categories[$categoryId] = max(0, $used);
        }

        return ['total' => $total, 'categories' => $categories];
    }

    public static function present(Budget $budget, ?int $usedCents = null): array
    {
        $budget->loadMissing('category');

        $used = $usedCents ?? self::usedCents(
            (int) $budget->family_id,
            $budget->period,
            $budget->scope,
            (int) $budget->category_id,
        );

        $amount = (int) $budget->amount_cents;

        return [
            'id' => (int) $budget->id,
            'family_id' => (int) $budget->family_id,
            'period' => $budget->period,
            'scope' => $budget->scope,
            'category_id' => $budget->scope === Budget::SCOPE_TOTAL ? 0 : (int) $budget->category_id,
            'category_name' => $budget->scope === Budget::SCOPE_TOTAL
                ? '总预算'
                : $budget->category?->name,
            'amount_cents' => $amount,
            'used_cents' => $used,
            'remaining_cents' => $amount - $used,
            'usage' => $amount > 0 ? round($used / $amount, 4) : null,
            'exceeded' => $used > $amount,
            'created_at' => DateHelper::iso($budget->created_at),
            'updated_at' => DateHelper::iso($budget->updated_at),
        ];
    }

    public static function listForPeriod(Family $family, string $period): array
    {
        $budgets = Budget::query()
            ->with('category')
            ->where('family_id', $family->id)
            ->where('period', $period)
            ->orderByRaw("CASE WHEN scope = 'total' THEN 0 ELSE 1 END")
            ->orderBy('category_id')
            ->orderBy('id')
            ->get();

        $usage = self::usageForPeriod((int) $family->id, $period);

        return $budgets
            ->map(function (Budget $budget) use ($usage) {
                $used = $budget->scope === Budget::SCOPE_TOTAL
                    ? $usage['total']
                    : (int) ($usage['categories'][(int) $budget->category_id] ?? 0);

                return self::present($budget, $used);
            })
            ->all();
    }

    /**
     * @param array<int, array{scope: string, category_id?: int|null, amount_cents: int}> $items
     */
    public static function upsert(Family $family, string $period, array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            $scope = (string) $item['scope'];
            $categoryId = $scope === Budget::SCOPE_TOTAL ? null : (int) ($item['category_id'] ?? 0);
            $normalized[$scope.'_'.($categoryId ?? 0)] = [
                'scope' => $scope,
                'category_id' => $categoryId,
                'amount_cents' => (int) $item['amount_cents'],
            ];
        }

        DB::transaction(function () use ($family, $period, $normalized): void {
            Family::query()->whereKey($family->id)->lockForUpdate()->first();

            foreach ($normalized as $item) {
                if ($item['scope'] === Budget::SCOPE_CATEGORY) {
                    $category = Category::query()
                        ->where('family_id', $family->id)
                        ->whereKey($item['category_id'])
                        ->first();

                    if ($category === null || $category->type !== Category::TYPE_EXPENSE || $category->archived) {
                        throw new BusinessException(
                            ApiResponse::CODE_CONFLICT,
                            '分类不存在、不是支出分类或已归档，无法设置预算',
                            409,
                        );
                    }
                }

                Budget::updateOrCreate(
                    [
                        'family_id' => $family->id,
                        'period' => $period,
                        'scope' => $item['scope'],
                        'category_id' => $item['category_id'],
                    ],
                    [
                        'amount_cents' => $item['amount_cents'],
                    ],
                );
            }
        });

        return self::listForPeriod($family, $period);
    }

    /**
     * 复制预算：
     * - 源周期无预算时返回 409/40001；
     * - 目标周期已有预算且 overwrite=false 时返回 409/40001；
     * - overwrite=true 时以源周期预算整体覆盖目标周期（移除目标周期多余预算项）。
     */
    public static function copy(Family $family, string $fromPeriod, string $toPeriod, bool $overwrite = false): array
    {
        DB::transaction(function () use ($family, $fromPeriod, $toPeriod, $overwrite): void {
            Family::query()->whereKey($family->id)->lockForUpdate()->first();

            $source = Budget::query()
                ->where('family_id', $family->id)
                ->where('period', $fromPeriod)
                ->get();

            if ($source->isEmpty()) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '源周期没有可复制的预算',
                    409,
                );
            }

            $targetQuery = Budget::query()
                ->where('family_id', $family->id)
                ->where('period', $toPeriod);

            if ($targetQuery->exists() && ! $overwrite) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '目标周期已存在预算，如需覆盖请传 overwrite=true',
                    409,
                );
            }

            if ($overwrite) {
                Budget::query()
                    ->where('family_id', $family->id)
                    ->where('period', $toPeriod)
                    ->delete();
            }

            foreach ($source as $budget) {
                Budget::updateOrCreate(
                    [
                        'family_id' => $family->id,
                        'period' => $toPeriod,
                        'scope' => $budget->scope,
                        'category_id' => $budget->scope === Budget::SCOPE_TOTAL ? null : (int) $budget->category_id,
                    ],
                    [
                        'amount_cents' => (int) $budget->amount_cents,
                    ],
                );
            }
        });

        return self::listForPeriod($family, $toPeriod);
    }

    public static function categoryBelongsToFamily(Family $family, int $categoryId): ?Category
    {
        return Category::query()
            ->where('family_id', $family->id)
            ->where('id', $categoryId)
            ->first();
    }
}
