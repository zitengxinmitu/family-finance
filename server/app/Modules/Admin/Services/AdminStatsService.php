<?php

namespace App\Modules\Admin\Services;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Transaction;
use App\Support\DateHelper;

class AdminStatsService
{
    /**
     * 运营端看板只读统计：用户数、家庭数、流水数、本月收支。
     *
     * @return array{period: string, users_count: int, families_count: int, transactions_count: int, income_cents: int, expense_cents: int, balance_cents: int}
     */
    public static function dashboard(): array
    {
        $period = now()->format('Y-m');
        [$start, $end] = DateHelper::monthRange($period);

        $totals = Transaction::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->whereIn('type', [
                Transaction::TYPE_INCOME,
                Transaction::TYPE_EXPENSE,
                Transaction::TYPE_REFUND,
            ])
            ->selectRaw('type, SUM(amount_cents) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = (int) ($totals[Transaction::TYPE_INCOME] ?? 0);
        $expense = (int) ($totals[Transaction::TYPE_EXPENSE] ?? 0)
            - (int) ($totals[Transaction::TYPE_REFUND] ?? 0);

        return [
            'period' => $period,
            'users_count' => User::query()->count(),
            'families_count' => Family::query()->count(),
            'transactions_count' => Transaction::query()->count(),
            'income_cents' => $income,
            'expense_cents' => $expense,
            'balance_cents' => $income - $expense,
        ];
    }
}
