<?php

namespace App\Modules\Ledger\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\File;
use App\Modules\Ledger\Models\IdempotencyKey;
use App\Modules\Ledger\Models\Transaction;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class TransactionService
{
    /**
     * 按筛选条件构建家庭流水查询（API 与 Web 门户共用）。
     *
     * @param  array<string, mixed>  $filters
     */
    public static function queryForFamily(Family $family, array $filters = []): Builder
    {
        $query = Transaction::query()->where('family_id', $family->id);

        if (! empty($filters['period'])) {
            [$start, $end] = DateHelper::monthRange((string) $filters['period']);
            $query->whereBetween('occurred_at', [$start, $end]);
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['account_id'])) {
            $accountId = (int) $filters['account_id'];
            $query->where(function ($q) use ($accountId) {
                $q->where('account_id', $accountId)
                    ->orWhere('to_account_id', $accountId);
            });
        }

        if (! empty($filters['member_id'])) {
            $query->where('member_id', (int) $filters['member_id']);
        }

        if (! empty($filters['keyword'])) {
            $escaped = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                (string) $filters['keyword'],
            );
            $query->whereRaw("note LIKE ? ESCAPE '!'", ['%'.$escaped.'%']);
        }

        return $query;
    }

    /**
     * @return array{transaction: array, replayed: bool}
     */
    public static function create(
        Family $family,
        User $actor,
        array $data,
        ?string $idempotencyKey = null,
        ?string $ip = null,
    ): array {
        $payload = self::normalizeForCreate($family, $actor, $data);
        $key = $idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;

        if ($key !== null && mb_strlen($key) > 128) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, 'Idempotency-Key 长度不能超过 128 个字符', 422);
        }

        $hash = self::requestHash($family, $actor, $data);

        $run = function () use ($family, $actor, $payload, $key, $hash): array {
            return DB::transaction(function () use ($family, $actor, $payload, $key, $hash): array {
                $placeholder = null;

                if ($key !== null) {
                    $existing = IdempotencyKey::query()
                        ->where('family_id', $family->id)
                        ->where('user_id', $actor->id)
                        ->where('key', $key)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return self::replayIdempotent($existing, $hash);
                    }

                    $placeholder = IdempotencyKey::create([
                        'family_id' => $family->id,
                        'user_id' => $actor->id,
                        'key' => $key,
                        'request_hash' => $hash,
                        'response' => null,
                    ]);
                }

                self::lockAccounts([$payload['account_id'], $payload['to_account_id']]);
                if ($payload['category_id'] !== null) {
                    self::lockCategories((int) $family->id, [(int) $payload['category_id']]);
                }

                if ($payload['type'] === Transaction::TYPE_REFUND) {
                    $related = self::assertRefundValid(
                        (int) $family->id,
                        $payload['related_transaction_id'] !== null ? (int) $payload['related_transaction_id'] : null,
                        (int) $payload['amount_cents'],
                        null,
                    );
                    $payload['category_id'] = $related->category_id !== null ? (int) $related->category_id : null;
                }

                $transaction = Transaction::create([
                    'family_id' => $family->id,
                    'account_id' => $payload['account_id'],
                    'to_account_id' => $payload['to_account_id'],
                    'category_id' => $payload['category_id'],
                    'member_id' => $payload['member_id'],
                    'type' => $payload['type'],
                    'amount_cents' => $payload['amount_cents'],
                    'occurred_at' => $payload['occurred_at'],
                    'note' => $payload['note'],
                    'related_transaction_id' => $payload['related_transaction_id'],
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                if (! empty($payload['attachment_ids'])) {
                    $transaction->attachments()->sync($payload['attachment_ids']);
                }

                $presented = LedgerService::presentTransaction($transaction->fresh());

                if ($placeholder !== null) {
                    $placeholder->response = $presented;
                    $placeholder->save();
                }

                return ['transaction' => $presented, 'replayed' => false];
            });
        };

        if ($key === null) {
            return $run();
        }

        try {
            return $run();
        } catch (UniqueConstraintViolationException $e) {
            $existing = IdempotencyKey::query()
                ->where('family_id', $family->id)
                ->where('user_id', $actor->id)
                ->where('key', $key)
                ->first();

            if ($existing === null) {
                throw $e;
            }

            return self::replayIdempotent($existing, $hash);
        }
    }

    /**
     * 运营后台代记账：显式指定归属成员，仅支持新增收入/支出流水，不依赖当前登录用户。
     *
     * 后台登录的是 Admin（admins 表），不存在于 users 表；流水创建人/更新人字段
     * 以归属成员落库，管理员身份通过 audit_logs.admin_id 留痕。
     *
     * @param  array<string, mixed>  $data
     * @return array{transaction: array, replayed: bool}
     */
    public static function createByAdmin(Family $family, int $memberId, array $data, ?string $ip = null): array
    {
        $type = (string) ($data['type'] ?? '');

        if (! in_array($type, [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], true)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '代记账仅支持收入或支出', 422);
        }

        $amountCents = (int) ($data['amount_cents'] ?? 0);

        if ($amountCents <= 0) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '金额必须大于 0', 422);
        }

        $occurredAtRaw = $data['occurred_at'] ?? null;
        $occurredAt = $occurredAtRaw instanceof \DateTimeInterface
            ? Carbon::instance($occurredAtRaw)
            : ($occurredAtRaw !== null && $occurredAtRaw !== '' ? DateHelper::parse((string) $occurredAtRaw) : now());

        if ($occurredAt->gt(now())) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '发生时间不能晚于当前时间', 422);
        }

        $member = User::query()
            ->whereKey($memberId)
            ->whereHas('memberships', fn (Builder $query) => $query->where('family_id', $family->id))
            ->first();

        if ($member === null) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '成员不存在或不属于所选家庭', 422);
        }

        $account = Account::query()
            ->where('family_id', $family->id)
            ->find((int) ($data['account_id'] ?? 0));

        if ($account === null) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '账户不存在或不属于所选家庭', 422);
        }

        if ($account->archived) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '账户已归档，无法记账', 409);
        }

        $categoryId = isset($data['category_id']) && $data['category_id'] !== null
            ? (int) $data['category_id']
            : null;

        if ($categoryId === null) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请选择分类', 422);
        }

        $category = Category::query()
            ->where('family_id', $family->id)
            ->find($categoryId);

        if ($category === null) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '分类不存在或不属于所选家庭', 422);
        }

        if ($category->type !== $type) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '分类类型与收支类型不一致', 422);
        }

        if ($category->archived) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '分类已归档，无法使用', 409);
        }

        return self::create($family, $member, [
            'type' => $type,
            'amount_cents' => $amountCents,
            'account_id' => (int) $account->id,
            'to_account_id' => null,
            'category_id' => $categoryId,
            'member_id' => (int) $member->id,
            'occurred_at' => $occurredAt->format('Y-m-d H:i:s'),
            'note' => $data['note'] ?? null,
            'related_transaction_id' => null,
            'attachment_ids' => [],
        ], null, $ip);
    }

    public static function update(Transaction $transaction, User $actor, array $data, ?string $ip = null): array
    {
        return self::updateInternal($transaction, $actor, null, $data, $ip);
    }

    /**
     * 运营后台更正流水：复用 Ledger 校验与更新逻辑，管理员操作写入 admin 审计日志。
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function updateByAdmin(Transaction $transaction, Admin $admin, array $data, ?string $ip = null): array
    {
        unset($data['attachment_ids']);

        self::validateAdminUpdate($transaction, $data);

        return self::updateInternal($transaction, null, $admin, $data, $ip);
    }

    private static function updateInternal(
        Transaction $transaction,
        ?User $actor,
        ?Admin $admin,
        array $data,
        ?string $ip = null,
    ): array {
        $filesToDelete = [];

        $result = DB::transaction(function () use ($transaction, $actor, $admin, $data, $ip, &$filesToDelete): array {
            $accountIds = [
                $transaction->account_id,
                $transaction->to_account_id,
                $data['account_id'] ?? null,
                $data['to_account_id'] ?? null,
            ];
            self::lockAccounts($accountIds);

            $categoryIds = [];
            if ($transaction->category_id !== null) {
                $categoryIds[] = (int) $transaction->category_id;
            }
            if (array_key_exists('category_id', $data) && $data['category_id'] !== null) {
                $categoryIds[] = (int) $data['category_id'];
            }
            if ($categoryIds !== []) {
                self::lockCategories((int) $transaction->family_id, $categoryIds);
            }

            $locked = Transaction::query()
                ->where('family_id', $transaction->family_id)
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->type === Transaction::TYPE_ADJUSTMENT) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '对账调整流水不可通过此接口修改', 409);
            }

            $before = self::snapshot($locked);

            foreach (['amount_cents', 'account_id', 'to_account_id', 'category_id', 'note', 'related_transaction_id'] as $field) {
                if (array_key_exists($field, $data)) {
                    $locked->{$field} = $data[$field];
                }
            }

            if (array_key_exists('member_id', $data) && $data['member_id'] !== null) {
                $locked->member_id = (int) $data['member_id'];
            }

            if (array_key_exists('occurred_at', $data) && $data['occurred_at'] !== null) {
                $locked->occurred_at = DateHelper::parse((string) $data['occurred_at']);
            }

            if ($locked->type === Transaction::TYPE_TRANSFER) {
                $locked->category_id = null;
            } else {
                $locked->to_account_id = null;
            }

            if ($locked->type === Transaction::TYPE_REFUND) {
                $related = self::assertRefundValid(
                    (int) $locked->family_id,
                    $locked->related_transaction_id !== null ? (int) $locked->related_transaction_id : null,
                    (int) $locked->amount_cents,
                    (int) $locked->id,
                );
                $locked->category_id = $related->category_id !== null ? (int) $related->category_id : null;
            }

            if ($locked->type === Transaction::TYPE_EXPENSE) {
                $refunded = (int) Transaction::query()
                    ->where('family_id', $locked->family_id)
                    ->where('type', Transaction::TYPE_REFUND)
                    ->where('related_transaction_id', $locked->id)
                    ->sum('amount_cents');

                if ($refunded > 0 && (int) $locked->amount_cents < $refunded) {
                    throw new BusinessException(ApiResponse::CODE_CONFLICT, '原支出金额不能小于已退款金额', 409);
                }
            }

            $attachmentsProvided = array_key_exists('attachment_ids', $data) && is_array($data['attachment_ids']);
            $newAttachmentIds = $attachmentsProvided
                ? array_values(array_unique(array_map('intval', $data['attachment_ids'])))
                : [];
            sort($newAttachmentIds);
            $sortedBeforeAttachments = $before['attachment_ids'];
            sort($sortedBeforeAttachments);
            $attachmentsChanged = $attachmentsProvided && $newAttachmentIds !== $sortedBeforeAttachments;

            if (! $locked->isDirty() && ! $attachmentsChanged) {
                return LedgerService::presentTransaction($locked);
            }

            $locked->updated_by = $actor !== null ? (int) $actor->id : (int) $locked->member_id;
            $locked->save();

            if ($attachmentsChanged) {
                $locked->attachments()->sync($newAttachmentIds);
                $removedIds = array_values(array_diff($before['attachment_ids'], $newAttachmentIds));
                if ($removedIds !== []) {
                    $filesToDelete = array_merge($filesToDelete, self::deleteOrphanFileRecords($removedIds));
                }
            }

            $locked->refresh();
            $locked->unsetRelation('attachments');
            $after = self::snapshot($locked);

            if ($admin !== null) {
                AuditLogService::recordAdmin(
                    $admin,
                    'transaction.update_by_admin',
                    'transaction',
                    (int) $locked->id,
                    [
                        'family_id' => (int) $locked->family_id,
                        'before' => $before,
                        'after' => $after,
                    ],
                    (int) $locked->family_id,
                    $ip,
                );
            } elseif ($actor !== null
                && (int) $locked->created_by !== (int) $actor->id
                && FamilyAccess::isAdmin($actor->id, $locked->family_id)) {
                AuditLogService::record(
                    (int) $locked->family_id,
                    (int) $actor->id,
                    'transaction.update',
                    'transaction',
                    (int) $locked->id,
                    ['before' => $before, 'after' => $after],
                    $ip,
                );
            }

            return LedgerService::presentTransaction($locked);
        });

        self::deleteStoredFiles($filesToDelete);

        return $result;
    }

    public static function delete(Transaction $transaction, User $actor, ?string $ip = null): void
    {
        self::deleteInternal($transaction, $actor, null, $ip);
    }

    /**
     * 运营后台软删除流水：复用 Ledger 校验与删除逻辑，管理员操作写入 admin 审计日志。
     */
    public static function deleteByAdmin(Transaction $transaction, Admin $admin, ?string $ip = null): void
    {
        self::deleteInternal($transaction, null, $admin, $ip);
    }

    private static function deleteInternal(
        Transaction $transaction,
        ?User $actor,
        ?Admin $admin,
        ?string $ip = null,
    ): void {
        $filesToDelete = [];

        DB::transaction(function () use ($transaction, $actor, $admin, $ip, &$filesToDelete): void {
            $locked = Transaction::query()
                ->where('family_id', $transaction->family_id)
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->type === Transaction::TYPE_ADJUSTMENT) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '对账调整流水不可通过此接口删除', 409);
            }

            if ($locked->type === Transaction::TYPE_EXPENSE) {
                $hasRefund = Transaction::query()
                    ->where('family_id', $locked->family_id)
                    ->where('type', Transaction::TYPE_REFUND)
                    ->where('related_transaction_id', $locked->id)
                    ->exists();

                if ($hasRefund) {
                    throw new BusinessException(
                        ApiResponse::CODE_CONFLICT,
                        '该支出流水存在关联退款，无法删除，请先处理退款',
                        409,
                    );
                }
            }

            $before = self::snapshot($locked);
            $wasOthers = $actor !== null && (int) $locked->created_by !== (int) $actor->id;
            $familyId = (int) $locked->family_id;
            $transactionId = (int) $locked->id;

            $attachmentIds = $locked->attachments()->pluck('files.id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            if ($attachmentIds !== []) {
                $locked->attachments()->detach();
                $filesToDelete = array_merge($filesToDelete, self::deleteOrphanFileRecords($attachmentIds));
            }

            $locked->delete();

            if ($admin !== null) {
                AuditLogService::recordAdmin(
                    $admin,
                    'transaction.delete_by_admin',
                    'transaction',
                    $transactionId,
                    [
                        'family_id' => $familyId,
                        'before' => $before,
                    ],
                    $familyId,
                    $ip,
                );
            } elseif ($wasOthers && $actor !== null && FamilyAccess::isAdmin($actor->id, $familyId)) {
                AuditLogService::record(
                    $familyId,
                    (int) $actor->id,
                    'transaction.delete',
                    'transaction',
                    $transactionId,
                    ['before' => $before],
                    $ip,
                );
            }
        });

        self::deleteStoredFiles($filesToDelete);
    }

    /**
     * 运营后台更正前校验：归属家庭、账户/分类/成员归属与类型匹配等，业务约束仍由 updateInternal 执行。
     *
     * @param  array<string, mixed>  $data
     */
    private static function validateAdminUpdate(Transaction $transaction, array $data): void
    {
        if (array_key_exists('type', $data) && $data['type'] !== $transaction->type) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '交易类型不可修改', 422);
        }

        $familyId = (int) $transaction->family_id;
        $type = (string) $transaction->type;

        if (array_key_exists('amount_cents', $data) && (int) $data['amount_cents'] <= 0) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '金额必须大于 0', 422);
        }

        if (array_key_exists('note', $data) && $data['note'] !== null && mb_strlen((string) $data['note']) > 500) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '备注不能超过 500 个字符', 422);
        }

        if (array_key_exists('occurred_at', $data) && $data['occurred_at'] !== null) {
            try {
                DateHelper::parse((string) $data['occurred_at']);
            } catch (Throwable) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '发生时间格式不正确', 422);
            }
        }

        $accountId = array_key_exists('account_id', $data)
            ? (int) $data['account_id']
            : (int) $transaction->account_id;

        $account = Account::query()->where('family_id', $familyId)->find($accountId);

        if ($account === null) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '账户不存在或不属于所选家庭', 422);
        }

        if ($account->archived && $accountId !== (int) $transaction->account_id) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '账户已归档，无法记账', 409);
        }

        $toAccountId = array_key_exists('to_account_id', $data)
            ? ($data['to_account_id'] !== null ? (int) $data['to_account_id'] : null)
            : ($transaction->to_account_id !== null ? (int) $transaction->to_account_id : null);

        if ($type === Transaction::TYPE_TRANSFER) {
            if ($toAccountId === null) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '转账必须指定转入账户', 422);
            }

            if ($toAccountId === $accountId) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '转账转出与转入账户不能相同', 422);
            }

            $toAccount = Account::query()->where('family_id', $familyId)->find($toAccountId);

            if ($toAccount === null) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '转入账户不存在或不属于所选家庭', 422);
            }

            if ($toAccount->archived && $toAccountId !== (int) $transaction->to_account_id) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '转入账户已归档，无法记账', 409);
            }

            if (array_key_exists('category_id', $data) && $data['category_id'] !== null) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '转账不能指定分类', 422);
            }
        } elseif (array_key_exists('to_account_id', $data) && $data['to_account_id'] !== null) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '仅转账流水可指定转入账户', 422);
        }

        $categoryId = array_key_exists('category_id', $data)
            ? ($data['category_id'] !== null ? (int) $data['category_id'] : null)
            : ($transaction->category_id !== null ? (int) $transaction->category_id : null);

        if ($type === Transaction::TYPE_REFUND) {
            $relatedId = array_key_exists('related_transaction_id', $data)
                ? ($data['related_transaction_id'] !== null ? (int) $data['related_transaction_id'] : null)
                : ($transaction->related_transaction_id !== null ? (int) $transaction->related_transaction_id : null);

            if ($relatedId !== null) {
                $related = Transaction::query()
                    ->where('family_id', $familyId)
                    ->find($relatedId);

                if ($related === null) {
                    throw new BusinessException(ApiResponse::CODE_CONFLICT, '关联支出流水不存在或已删除', 409);
                }

                if ($related->type !== Transaction::TYPE_EXPENSE) {
                    throw new BusinessException(ApiResponse::CODE_CONFLICT, '退款只能关联支出流水', 409);
                }

                if (array_key_exists('category_id', $data) && $categoryId !== null
                    && $categoryId !== ($related->category_id !== null ? (int) $related->category_id : null)) {
                    throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '退款分类必须与原支出分类一致', 422);
                }
            }
        } elseif ($type !== Transaction::TYPE_TRANSFER && $categoryId !== null) {
            $category = Category::query()->where('family_id', $familyId)->find($categoryId);

            if ($category === null) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '分类不存在或不属于所选家庭', 422);
            }

            $expected = $type === Transaction::TYPE_INCOME
                ? Category::TYPE_INCOME
                : Category::TYPE_EXPENSE;

            if ($category->type !== $expected) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '分类类型与流水类型不匹配', 422);
            }

            if ($category->archived && $categoryId !== ($transaction->category_id !== null ? (int) $transaction->category_id : null)) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '分类已归档，无法使用', 409);
            }
        }

        if (array_key_exists('related_transaction_id', $data) && $data['related_transaction_id'] !== null
            && $type !== Transaction::TYPE_REFUND) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '仅退款流水可关联原支出流水', 422);
        }

        $memberId = array_key_exists('member_id', $data) && $data['member_id'] !== null
            ? (int) $data['member_id']
            : (int) $transaction->member_id;

        $isMember = User::query()
            ->whereKey($memberId)
            ->whereHas('memberships', fn (Builder $query) => $query->where('family_id', $familyId))
            ->exists();

        if (! $isMember) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '成员不存在或不属于所选家庭', 422);
        }
    }

    public static function reconcile(Family $family, User $actor, array $data, ?string $ip = null): array
    {
        $occurredAt = DateHelper::parse((string) $data['occurred_at']);

        if ($occurredAt->gt(now())) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '对账时间不能晚于当前时间', 422);
        }

        $actual = (int) $data['actual_balance_cents'];

        return DB::transaction(function () use ($family, $actor, $data, $ip, $occurredAt, $actual): array {
            $account = Account::query()
                ->where('family_id', $family->id)
                ->where('id', $data['account_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($account->archived) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '账户已归档，无法对账', 409);
            }

            $computed = LedgerService::accountBalance($account, $occurredAt);
            $diff = $actual - $computed;

            if ($diff === 0) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '账实一致，无需生成调整流水', 409);
            }

            $transaction = Transaction::create([
                'family_id' => $family->id,
                'account_id' => $account->id,
                'to_account_id' => null,
                'category_id' => null,
                'member_id' => $actor->id,
                'type' => Transaction::TYPE_ADJUSTMENT,
                'amount_cents' => $diff,
                'occurred_at' => $occurredAt,
                'note' => $data['note'] ?? '对账调整',
                'related_transaction_id' => null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            AuditLogService::record(
                (int) $family->id,
                (int) $actor->id,
                'ledger.reconcile',
                'transaction',
                (int) $transaction->id,
                [
                    'account_id' => (int) $account->id,
                    'actual_balance_cents' => (int) $data['actual_balance_cents'],
                    'computed_balance_cents' => $computed,
                    'diff_cents' => $diff,
                ],
                $ip,
            );

            return [
                'transaction' => LedgerService::presentTransaction($transaction),
                'account_id' => (int) $account->id,
                'actual_balance_cents' => $actual,
                'computed_balance_cents' => $computed,
                'diff_cents' => $diff,
            ];
        });
    }

    private static function normalizeForCreate(Family $family, User $actor, array $data): array
    {
        $type = (string) $data['type'];
        $relatedId = $type === Transaction::TYPE_REFUND ? (int) ($data['related_transaction_id'] ?? 0) : null;

        $categoryId = $data['category_id'] ?? null;

        $attachmentIds = array_key_exists('attachment_ids', $data) && is_array($data['attachment_ids'])
            ? array_values(array_unique(array_map('intval', $data['attachment_ids'])))
            : [];

        return [
            'type' => $type,
            'amount_cents' => (int) $data['amount_cents'],
            'account_id' => (int) $data['account_id'],
            'to_account_id' => $type === Transaction::TYPE_TRANSFER ? (int) $data['to_account_id'] : null,
            'category_id' => $categoryId !== null ? (int) $categoryId : null,
            'member_id' => isset($data['member_id']) ? (int) $data['member_id'] : (int) $actor->id,
            'occurred_at' => isset($data['occurred_at'])
                ? DateHelper::parse((string) $data['occurred_at'])
                : now(),
            'note' => $data['note'] ?? null,
            'related_transaction_id' => $relatedId,
            'attachment_ids' => $attachmentIds,
        ];
    }

    /**
     * 基于规范化后的请求参数计算幂等指纹：
     * - occurred_at 统一解析为同一时区 ISO8601，等价时间格式得到相同指纹；
     * - member_id 省略时按当前用户补齐，与显式传当前用户 ID 得到相同指纹。
     */
    private static function requestHash(Family $family, User $actor, array $data): string
    {
        $attachments = array_key_exists('attachment_ids', $data) && is_array($data['attachment_ids'])
            ? array_map('intval', $data['attachment_ids'])
            : [];
        sort($attachments);

        $occurredAt = isset($data['occurred_at']) && $data['occurred_at'] !== null
            ? DateHelper::parse((string) $data['occurred_at'])->toIso8601String()
            : null;

        return hash('sha256', json_encode([
            'family_id' => (int) $family->id,
            'type' => $data['type'] ?? null,
            'amount_cents' => isset($data['amount_cents']) ? (int) $data['amount_cents'] : null,
            'account_id' => isset($data['account_id']) ? (int) $data['account_id'] : null,
            'to_account_id' => isset($data['to_account_id']) ? (int) $data['to_account_id'] : null,
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'member_id' => isset($data['member_id']) && $data['member_id'] !== null
                ? (int) $data['member_id']
                : (int) $actor->id,
            'occurred_at' => $occurredAt,
            'note' => $data['note'] ?? null,
            'related_transaction_id' => isset($data['related_transaction_id'])
                ? (int) $data['related_transaction_id']
                : null,
            'attachment_ids' => $attachments,
        ], JSON_UNESCAPED_UNICODE));
    }

    private static function snapshot(Transaction $transaction): array
    {
        $transaction->loadMissing('attachments');

        return [
            'type' => $transaction->type,
            'amount_cents' => (int) $transaction->amount_cents,
            'account_id' => (int) $transaction->account_id,
            'to_account_id' => $transaction->to_account_id !== null ? (int) $transaction->to_account_id : null,
            'category_id' => $transaction->category_id !== null ? (int) $transaction->category_id : null,
            'member_id' => (int) $transaction->member_id,
            'occurred_at' => DateHelper::iso($transaction->occurred_at),
            'note' => $transaction->note,
            'related_transaction_id' => $transaction->related_transaction_id !== null
                ? (int) $transaction->related_transaction_id
                : null,
            'attachment_ids' => $transaction->attachments->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
        ];
    }

    private static function replayIdempotent(IdempotencyKey $existing, string $hash): array
    {
        if (! hash_equals($existing->request_hash, $hash)) {
            throw new BusinessException(
                ApiResponse::CODE_CONFLICT,
                'Idempotency-Key 已被使用且请求参数不一致',
                409,
            );
        }

        if ($existing->response === null) {
            throw new BusinessException(
                ApiResponse::CODE_CONFLICT,
                '相同 Idempotency-Key 的请求正在处理中，请稍后重试',
                409,
            );
        }

        $response = $existing->response;
        $transactionId = isset($response['id']) ? (int) $response['id'] : 0;

        if ($transactionId > 0) {
            $fresh = Transaction::query()
                ->where('family_id', $existing->family_id)
                ->find($transactionId);

            if ($fresh !== null) {
                $response = LedgerService::presentTransaction($fresh);
            }
        }

        return ['transaction' => $response, 'replayed' => true];
    }

    /**
     * 删除已无任何流水引用的文件记录，返回待清理的物理文件信息。
     *
     * @param  array<int, int|string>  $fileIds
     * @return array<int, array{disk: string, path: string}>
     */
    private static function deleteOrphanFileRecords(array $fileIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $fileIds),
            static fn (int $id) => $id > 0,
        )));

        if ($ids === []) {
            return [];
        }

        $files = File::query()->whereIn('id', $ids)->get();
        $removed = [];

        foreach ($files as $file) {
            $stillAttached = DB::table('transaction_attachment')
                ->where('file_id', $file->id)
                ->exists();

            if ($stillAttached) {
                continue;
            }

            $removed[] = ['disk' => (string) $file->disk, 'path' => (string) $file->path];
            $file->delete();
        }

        return $removed;
    }

    /**
     * @param  array<int, array{disk: string, path: string}>  $files
     */
    private static function deleteStoredFiles(array $files): void
    {
        foreach ($files as $file) {
            try {
                Storage::disk($file['disk'])->delete($file['path']);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private static function lockAccounts(array $accountIds): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => $id !== null ? (int) $id : 0, $accountIds),
            static fn (int $id) => $id > 0,
        )));

        if ($ids === []) {
            return;
        }

        sort($ids);

        Account::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    private static function lockCategories(int $familyId, array $categoryIds): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $categoryIds),
            static fn (int $id) => $id > 0,
        )));

        if ($ids === []) {
            return;
        }

        sort($ids);

        Category::query()
            ->where('family_id', $familyId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private static function assertRefundValid(
        int $familyId,
        ?int $relatedId,
        int $amountCents,
        ?int $excludeTransactionId = null,
    ): Transaction {
        if ($relatedId === null) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '退款必须关联原支出流水', 409);
        }

        $related = Transaction::query()
            ->where('family_id', $familyId)
            ->whereKey($relatedId)
            ->lockForUpdate()
            ->first();

        if ($related === null) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '关联支出流水不存在或已删除', 409);
        }

        if ($related->type !== Transaction::TYPE_EXPENSE) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '退款只能关联支出流水', 409);
        }

        $query = Transaction::query()
            ->where('family_id', $familyId)
            ->where('type', Transaction::TYPE_REFUND)
            ->where('related_transaction_id', $related->id);

        if ($excludeTransactionId !== null) {
            $query->where('id', '!=', $excludeTransactionId);
        }

        $refunded = (int) $query->sum('amount_cents');

        if ($amountCents > (int) $related->amount_cents - $refunded) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '退款金额超过原支出可退金额', 409);
        }

        return $related;
    }
}
