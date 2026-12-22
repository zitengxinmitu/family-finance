<?php

namespace App\Modules\Report\Services;

use App\Modules\Budget\Models\Budget;
use App\Modules\Budget\Services\BudgetService;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Transaction;
use App\Support\DateHelper;

class ReportService
{
    /**
     * 月度报表：收入、支出（退款按负支出冲减）、结余、按分类、按成员。
     * 转账与对账调整不计入收支统计。
     */
    public static function monthly(Family $family, string $period): array
    {
        [$start, $end] = DateHelper::monthRange($period);

        $transactions = Transaction::query()
            ->with(['category', 'member', 'related.category', 'related.member'])
            ->where('family_id', $family->id)
            ->whereBetween('occurred_at', [$start, $end])
            ->whereIn('type', [
                Transaction::TYPE_INCOME,
                Transaction::TYPE_EXPENSE,
                Transaction::TYPE_REFUND,
            ])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        $income = 0;
        $expense = 0;
        $byCategory = [];
        $byMember = [];

        foreach ($transactions as $transaction) {
            $amount = (int) $transaction->amount_cents;
            $isIncome = $transaction->type === Transaction::TYPE_INCOME;
            $isRefund = $transaction->type === Transaction::TYPE_REFUND;
            $related = $isRefund ? $transaction->related : null;

            if ($isIncome) {
                $income += $amount;
            } elseif ($transaction->type === Transaction::TYPE_EXPENSE) {
                $expense += $amount;
            } else {
                $expense -= $amount;
            }

            $effectiveCategoryId = $isRefund
                ? ($related?->category_id ?? $transaction->category_id)
                : $transaction->category_id;
            $effectiveCategory = $isRefund
                ? ($related?->category ?? $transaction->category)
                : $transaction->category;

            $categoryId = $effectiveCategoryId !== null ? (int) $effectiveCategoryId : 0;
            $categoryType = $isIncome ? 'income' : 'expense';
            $categoryKey = $categoryType.'_'.$categoryId;

            if (! isset($byCategory[$categoryKey])) {
                $byCategory[$categoryKey] = [
                    'category_id' => $categoryId > 0 ? $categoryId : null,
                    'name' => $effectiveCategory?->name ?? '未分类',
                    'type' => $effectiveCategory?->type ?? $categoryType,
                    'amount_cents' => 0,
                ];
            }

            if ($isIncome) {
                $byCategory[$categoryKey]['amount_cents'] += $amount;
            } elseif ($transaction->type === Transaction::TYPE_EXPENSE) {
                $byCategory[$categoryKey]['amount_cents'] += $amount;
            } else {
                $byCategory[$categoryKey]['amount_cents'] -= $amount;
            }

            $effectiveMember = $isRefund ? ($related?->member ?? $transaction->member) : $transaction->member;
            $memberId = $isRefund
                ? (int) ($related?->member_id ?? $transaction->member_id)
                : (int) $transaction->member_id;

            if (! isset($byMember[$memberId])) {
                $byMember[$memberId] = [
                    'member_id' => $memberId,
                    'name' => $effectiveMember?->name,
                    'income_cents' => 0,
                    'expense_cents' => 0,
                ];
            }

            if ($isIncome) {
                $byMember[$memberId]['income_cents'] += $amount;
            } elseif ($transaction->type === Transaction::TYPE_EXPENSE) {
                $byMember[$memberId]['expense_cents'] += $amount;
            } else {
                $byMember[$memberId]['expense_cents'] -= $amount;
            }
        }

        return [
            'period' => $period,
            'start_at' => DateHelper::iso($start),
            'end_at' => DateHelper::iso($end),
            'income_cents' => $income,
            'expense_cents' => $expense,
            'balance_cents' => $income - $expense,
            'by_category' => array_values($byCategory),
            'by_member' => array_values($byMember),
        ];
    }

    /**
     * 预算对比：逐条预算返回 amount_cents / actual_cents / used_cents / usage。
     */
    public static function budgetVsActual(Family $family, string $period): array
    {
        $budgets = Budget::query()
            ->with('category')
            ->where('family_id', $family->id)
            ->where('period', $period)
            ->orderByRaw("CASE WHEN scope = 'total' THEN 0 ELSE 1 END")
            ->orderBy('category_id')
            ->orderBy('id')
            ->get();

        $usage = BudgetService::usageForPeriod((int) $family->id, $period);

        $items = $budgets->map(function (Budget $budget) use ($usage) {
            $used = $budget->scope === Budget::SCOPE_TOTAL
                ? $usage['total']
                : (int) ($usage['categories'][(int) $budget->category_id] ?? 0);
            $presented = BudgetService::present($budget, $used);
            $presented['actual_cents'] = $used;

            return $presented;
        })->values()->all();

        return [
            'period' => $period,
            'items' => $items,
        ];
    }
}
