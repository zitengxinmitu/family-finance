<?php

namespace App\Modules\Ledger\Services;

use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\File;
use App\Modules\Ledger\Models\Transaction;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class LedgerService
{
    /**
     * 账户列表（含按流水计算的当前余额），API 与 Web 门户共用。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listAccounts(Family $family, ?bool $archived = null): array
    {
        $query = Account::query()
            ->where('family_id', $family->id)
            ->orderBy('sort')
            ->orderBy('id');

        if ($archived !== null) {
            $query->where('archived', $archived);
        }

        $accounts = $query->get();
        $balances = self::accountBalances($family, $accounts->pluck('id')->all());

        return $accounts
            ->map(function (Account $account) use ($balances) {
                $currentBalance = (int) $account->initial_balance_cents
                    + (int) ($balances[(int) $account->id] ?? 0);

                return self::presentAccount($account, $currentBalance);
            })
            ->all();
    }

    /**
     * 分类列表，API 与 Web 门户共用。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listCategories(Family $family, ?string $type = null, bool $includeArchived = false): array
    {
        $query = Category::query()
            ->where('family_id', $family->id)
            ->orderBy('sort')
            ->orderBy('id');

        if ($type !== null && in_array($type, Category::TYPES, true)) {
            $query->where('type', $type);
        }

        if (! $includeArchived) {
            $query->where('archived', false);
        }

        return $query->get()
            ->map(fn (Category $category) => self::presentCategory($category))
            ->all();
    }

    public static function createAccount(Family $family, array $data): Account
    {
        return Account::create([
            'family_id' => $family->id,
            'name' => $data['name'],
            'type' => $data['type'],
            'initial_balance_cents' => (int) ($data['initial_balance_cents'] ?? 0),
            'archived' => (bool) ($data['archived'] ?? false),
            'sort' => (int) ($data['sort'] ?? 0),
        ]);
    }

    public static function updateAccount(Account $account, array $data): Account
    {
        $account->fill($data);
        $account->save();

        return $account;
    }

    public static function deleteAccount(Family $family, Account $account): void
    {
        DB::transaction(function () use ($family, $account) {
            Family::query()->whereKey($family->id)->lockForUpdate()->first();

            $locked = Account::query()
                ->where('family_id', $family->id)
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            $referenced = Transaction::withTrashed()
                ->where('family_id', $family->id)
                ->where(function ($query) use ($locked) {
                    $query->where('account_id', $locked->id)
                        ->orWhere('to_account_id', $locked->id);
                })
                ->exists();

            if ($referenced) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '该账户存在关联流水，无法删除，请改为归档',
                    409,
                );
            }

            $locked->delete();
        });
    }

    public static function createCategory(Family $family, array $data): Category
    {
        return Category::create([
            'family_id' => $family->id,
            'parent_id' => isset($data['parent_id']) ? (int) $data['parent_id'] : null,
            'type' => $data['type'],
            'name' => $data['name'],
            'icon' => $data['icon'] ?? null,
            'sort' => (int) ($data['sort'] ?? 0),
            'archived' => (bool) ($data['archived'] ?? false),
        ]);
    }

    public static function updateCategory(Family $family, Category $category, array $data): Category
    {
        return DB::transaction(function () use ($family, $category, $data) {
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
    }

    public static function deleteCategory(Family $family, Category $category): void
    {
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
    }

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
