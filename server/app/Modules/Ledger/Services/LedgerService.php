<?php

namespace App\Modules\Ledger\Services;

use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\File;
use App\Modules\Ledger\Models\Transaction;
use App\Support\DateHelper;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    /**
     * 账户余额 = 初始余额 + 流水汇总：
     * 收入加、支出减、转账按方向、退款加（负支出）、对账调整按差额（带符号）。
     */
    public static function accountBalance(Account $account, ?CarbonInterface $asOf = null): int
    {
        $balances = self::accountBalances((int) $account->family_id, [(int) $account->id], $asOf);

        return (int) $account->initial_balance_cents + (int) ($balances[(int) $account->id] ?? 0);
    }

    /**
     * 一次查询汇总多个账户的流水净变动（不含 initial_balance_cents）。
     *
     * @param  array<int, int|string>|null  $accountIds
     * @return array<int, int>
     */
    public static function accountBalances(Family|int $family, ?array $accountIds = null, ?CarbonInterface $asOf = null): array
    {
        $familyId = $family instanceof Family ? (int) $family->id : (int) $family;

        $ids = null;
        if ($accountIds !== null) {
            $ids = array_values(array_unique(array_filter(
                array_map(static fn ($id) => (int) $id, $accountIds),
                static fn (int $id) => $id > 0,
            )));

            if ($ids === []) {
                return [];
            }
        }

        $baseQuery = static function () use ($familyId, $asOf) {
            $query = DB::table('transactions')
                ->where('family_id', $familyId)
                ->whereNull('deleted_at');

            if ($asOf !== null) {
                $query->where('occurred_at', '<=', $asOf);
            }

            return $query;
        };

        $outRows = $baseQuery()
            ->selectRaw("account_id as account_id, SUM(CASE WHEN type IN ('income','refund','adjustment') THEN amount_cents WHEN type IN ('expense','transfer') THEN -amount_cents ELSE 0 END) as delta")
            ->when($ids !== null, static fn ($query) => $query->whereIn('account_id', $ids))
            ->groupBy('account_id')
            ->get();

        $inRows = $baseQuery()
            ->where('type', Transaction::TYPE_TRANSFER)
            ->whereNotNull('to_account_id')
            ->selectRaw('to_account_id as account_id, SUM(amount_cents) as delta')
            ->when($ids !== null, static fn ($query) => $query->whereIn('to_account_id', $ids))
            ->groupBy('to_account_id')
            ->get();

        $balances = [];
        if ($ids !== null) {
            foreach ($ids as $id) {
                $balances[$id] = 0;
            }
        }

        foreach ([$outRows, $inRows] as $rows) {
            foreach ($rows as $row) {
                $id = (int) $row->account_id;
                $balances[$id] = ($balances[$id] ?? 0) + (int) $row->delta;
            }
        }

        return $balances;
    }

    public static function presentAccount(Account $account, ?int $currentBalanceCents = null): array
    {
        return [
            'id' => (int) $account->id,
            'family_id' => (int) $account->family_id,
            'name' => $account->name,
            'type' => $account->type,
            'initial_balance_cents' => (int) $account->initial_balance_cents,
            'current_balance_cents' => $currentBalanceCents ?? self::accountBalance($account),
            'archived' => (bool) $account->archived,
            'sort' => (int) $account->sort,
            'created_at' => DateHelper::iso($account->created_at),
            'updated_at' => DateHelper::iso($account->updated_at),
        ];
    }

    public static function presentCategory(Category $category): array
    {
        return [
            'id' => (int) $category->id,
            'family_id' => (int) $category->family_id,
            'parent_id' => $category->parent_id !== null ? (int) $category->parent_id : null,
            'type' => $category->type,
            'name' => $category->name,
            'icon' => $category->icon,
            'sort' => (int) $category->sort,
            'archived' => (bool) $category->archived,
            'created_at' => DateHelper::iso($category->created_at),
            'updated_at' => DateHelper::iso($category->updated_at),
        ];
    }

    public static function presentTransaction(Transaction $transaction): array
    {
        $transaction->loadMissing(['account', 'toAccount', 'category', 'member', 'attachments']);

        return [
            'id' => (int) $transaction->id,
            'family_id' => (int) $transaction->family_id,
            'type' => $transaction->type,
            'amount_cents' => (int) $transaction->amount_cents,
            'account_id' => (int) $transaction->account_id,
            'account_name' => $transaction->account?->name,
            'to_account_id' => $transaction->to_account_id !== null ? (int) $transaction->to_account_id : null,
            'to_account_name' => $transaction->toAccount?->name,
            'category_id' => $transaction->category_id !== null ? (int) $transaction->category_id : null,
            'category_name' => $transaction->category?->name,
            'member_id' => (int) $transaction->member_id,
            'member_name' => $transaction->member?->name,
            'occurred_at' => DateHelper::iso($transaction->occurred_at),
            'note' => $transaction->note,
            'related_transaction_id' => $transaction->related_transaction_id !== null
                ? (int) $transaction->related_transaction_id
                : null,
            'created_by' => (int) $transaction->created_by,
            'updated_by' => (int) $transaction->updated_by,
            'attachments' => $transaction->attachments
                ->map(fn (File $file) => self::presentFile($file))
                ->values()
                ->all(),
            'created_at' => DateHelper::iso($transaction->created_at),
            'updated_at' => DateHelper::iso($transaction->updated_at),
        ];
    }

    public static function presentFile(File $file): array
    {
        return [
            'file_id' => (int) $file->id,
            'url' => url("/api/v1/families/{$file->family_id}/files/{$file->id}"),
            'mime' => $file->mime,
            'size' => (int) $file->size,
            'original_name' => $file->original_name,
        ];
    }
}
