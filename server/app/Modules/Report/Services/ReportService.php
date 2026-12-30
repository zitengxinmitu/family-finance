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
            ->with(['category', 'member', 'account', 'related.category', 'related.member', 'related.account'])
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
        $byAccount = [];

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

            $effectiveAccount = $isRefund ? ($related?->account ?? $transaction->account) : $transaction->account;
            $accountId = $isRefund
                ? (int) ($related?->account_id ?? $transaction->account_id)
                : (int) $transaction->account_id;

            if (! isset($byAccount[$accountId])) {
                $byAccount[$accountId] = [
                    'account_id' => $accountId,
                    'name' => $effectiveAccount?->name,
                    'income_cents' => 0,
                    'expense_cents' => 0,
                ];
            }

            if ($isIncome) {
                $byAccount[$accountId]['income_cents'] += $amount;
            } elseif ($transaction->type === Transaction::TYPE_EXPENSE) {
                $byAccount[$accountId]['expense_cents'] += $amount;
            } else {
                $byAccount[$accountId]['expense_cents'] -= $amount;
            }
        }

        $byAccount = array_values($byAccount);
        usort($byAccount, fn (array $a, array $b) => ($b['income_cents'] + $b['expense_cents'])
            <=> ($a['income_cents'] + $a['expense_cents']));

        $count = Transaction::query()
            ->where('family_id', $family->id)
            ->whereBetween('occurred_at', [$start, $end])
            ->whereIn('type', [
                Transaction::TYPE_INCOME,
                Transaction::TYPE_EXPENSE,
                Transaction::TYPE_TRANSFER,
                Transaction::TYPE_REFUND,
            ])
            ->count();

        return [
            'period' => $period,
            'start_at' => DateHelper::iso($start),
            'end_at' => DateHelper::iso($end),
            'income_cents' => $income,
            'expense_cents' => $expense,
            'balance_cents' => $income - $expense,
            'count' => $count,
            'by_category' => array_values($byCategory),
            'by_member' => array_values($byMember),
            'by_account' => $byAccount,
            'trend' => self::trend($family, $period),
        ];
    }

    /**
     * 含所选月份在内近 6 个月收支趋势（按时间升序，空月补 0）。
     *
     * @return array<int, array{period: string, income_cents: int, expense_cents: int}>
     */
    private static function trend(Family $family, string $period): array
    {
        [$start, $end] = DateHelper::monthRange($period);
        $firstMonth = $start->copy()->subMonths(5)->startOfMonth();

        $months = [];
        $cursor = $firstMonth->copy();

        for ($i = 0; $i < 6; $i++) {
            $key = $cursor->format('Y-m');
            $months[$key] = [
                'period' => $key,
                'income_cents' => 0,
                'expense_cents' => 0,
            ];
            $cursor->addMonth();
        }

        $rows = Transaction::query()
            ->where('family_id', $family->id)
            ->whereBetween('occurred_at', [$firstMonth, $end])
            ->whereIn('type', [
                Transaction::TYPE_INCOME,
                Transaction::TYPE_EXPENSE,
                Transaction::TYPE_REFUND,
            ])
            ->get(['type', 'amount_cents', 'occurred_at']);

        foreach ($rows as $row) {
            $key = $row->occurred_at
                ->copy()
                ->setTimezone(config('app.timezone', 'Asia/Shanghai'))
                ->format('Y-m');

            if (! isset($months[$key])) {
                continue;
            }

            $amount = (int) $row->amount_cents;

            if ($row->type === Transaction::TYPE_INCOME) {
                $months[$key]['income_cents'] += $amount;
            } elseif ($row->type === Transaction::TYPE_EXPENSE) {
                $months[$key]['expense_cents'] += $amount;
            } else {
                $months[$key]['expense_cents'] -= $amount;
            }
        }

        return array_values($months);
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
