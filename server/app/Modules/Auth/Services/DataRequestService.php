<?php

namespace App\Modules\Auth\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Auth\Models\DataRequest;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DataRequestService
{
    public const AUDIT_ACTION = 'data_request.handle_by_admin';

    public const EXPORT_DIRECTORY = 'data-exports';

    public static function submit(User $user, array $data): DataRequest
    {
        $type = trim((string) ($data['type'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));
        $familyId = $data['family_id'] ?? null;

        if (! array_key_exists($type, DataRequest::TYPES)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '申请类型无效', 422);
        }

        if ($reason === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请填写申请原因', 422);
        }

        if ($familyId !== null && $familyId !== '') {
            $familyId = (int) $familyId;
            $belongs = FamilyMember::query()
                ->where('family_id', $familyId)
                ->where('user_id', (int) $user->id)
                ->exists();

            if (! $belongs) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '所选家庭不存在或你不属于该家庭', 422);
            }
        } else {
            $familyId = null;
        }

        return DataRequest::create([
            'user_id' => (int) $user->id,
            'family_id' => $familyId,
            'type' => $type,
            'status' => DataRequest::STATUS_PENDING,
            'reason' => $reason,
            'admin_note' => null,
            'handled_by_admin_id' => null,
            'handled_at' => null,
            'file_path' => null,
        ]);
    }

    public static function accept(DataRequest $request, Admin $admin, ?string $note = null, ?string $ip = null): DataRequest
    {
        if ($request->status !== DataRequest::STATUS_PENDING) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '仅待受理的申请可以受理', 409);
        }

        return self::transition($request, $admin, DataRequest::STATUS_PROCESSING, $note, 'accept', $ip);
    }

    public static function reject(DataRequest $request, Admin $admin, ?string $note = null, ?string $ip = null): DataRequest
    {
        if (! $request->isOpen()) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '该申请已处理完毕，无法驳回', 409);
        }

        $note = trim((string) $note);
        if ($note === '') {
            throw new BusinessException(
                ApiResponse::CODE_INVALID_PARAM,
                '请填写管理员备注，说明驳回原因',
                422,
            );
        }

        return self::transition($request, $admin, DataRequest::STATUS_REJECTED, $note, 'reject', $ip);
    }

    public static function complete(DataRequest $request, Admin $admin, ?string $note = null, ?string $ip = null): DataRequest
    {
        if (! $request->isOpen()) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '该申请已处理完毕，无法重复标记完成', 409);
        }

        $note = trim((string) $note);

        if ($request->type === DataRequest::TYPE_DELETE) {
            if ($note === '') {
                throw new BusinessException(
                    ApiResponse::CODE_INVALID_PARAM,
                    '请填写人工处理结果备注（删除申请不会自动删除数据）',
                    422,
                );
            }
        } elseif ($request->type === DataRequest::TYPE_EXPORT) {
            if ($request->file_path === null || trim((string) $request->file_path) === '') {
                throw new BusinessException(
                    ApiResponse::CODE_INVALID_PARAM,
                    '请先生成导出包，再标记完成',
                    422,
                );
            }
        }

        return self::transition($request, $admin, DataRequest::STATUS_COMPLETED, $note, 'complete', $ip);
    }

    /**
     * 生成用户数据导出 JSON 包（仅白名单字段，排除密码/token/微信凭据等敏感信息）。
     */
    public static function generateExport(DataRequest $request, Admin $admin, ?string $ip = null): DataRequest
    {
        if ($request->type !== DataRequest::TYPE_EXPORT) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '仅数据导出申请可以生成导出包', 422);
        }

        if ($request->status === DataRequest::STATUS_COMPLETED) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '该申请已完成，无法重新生成导出包', 409);
        }

        if ($request->status === DataRequest::STATUS_REJECTED) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '该申请已驳回，无法生成导出包', 409);
        }

        $payload = self::buildExportPayload($request);

        try {
            $json = json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR,
            );
        } catch (Throwable $e) {
            throw new BusinessException(ApiResponse::CODE_SERVER_ERROR, '导出包生成失败，请稍后重试', 500);
        }

        $relativePath = sprintf(
            '%s/data-export-request-%d-%s.json',
            self::EXPORT_DIRECTORY,
            (int) $request->id,
            now()->format('YmdHis'),
        );

        try {
            $disk = Storage::disk('local');
            $written = $disk->put($relativePath, $json);

            if ($written === false) {
                throw new \RuntimeException('export write failed');
            }
        } catch (Throwable $e) {
            try {
                Storage::disk('local')->delete($relativePath);
            } catch (Throwable $ignored) {
                // 清理失败不影响返回
            }

            throw new BusinessException(ApiResponse::CODE_SERVER_ERROR, '导出包生成失败，请稍后重试', 500);
        }

        try {
            return DB::transaction(function () use ($request, $admin, $relativePath, $ip): DataRequest {
                $fromStatus = $request->status;
                $request->file_path = $relativePath;

                if ($request->status === DataRequest::STATUS_PENDING) {
                    $request->status = DataRequest::STATUS_PROCESSING;
                    $request->handled_by_admin_id = (int) $admin->id;
                    $request->handled_at = now();
                } elseif ($request->handled_by_admin_id === null) {
                    $request->handled_by_admin_id = (int) $admin->id;
                    $request->handled_at = now();
                }

                $request->save();

                AuditLogService::recordAdmin(
                    $admin,
                    self::AUDIT_ACTION,
                    'data_request',
                    (int) $request->id,
                    [
                        'data_request_id' => (int) $request->id,
                        'action' => 'generate_export',
                        'from_status' => $fromStatus,
                        'to_status' => (string) $request->status,
                        'file_path' => $relativePath,
                    ],
                    $request->family_id !== null ? (int) $request->family_id : null,
                    $ip,
                );

                return $request->fresh(['user', 'family', 'handledByAdmin']);
            });
        } catch (Throwable $e) {
            try {
                Storage::disk('local')->delete($relativePath);
            } catch (Throwable $ignored) {
                // 清理失败不影响返回
            }

            if ($e instanceof BusinessException) {
                throw $e;
            }

            throw new BusinessException(ApiResponse::CODE_SERVER_ERROR, '导出包生成失败，请稍后重试', 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildExportPayload(DataRequest $request): array
    {
        $user = User::query()->find($request->user_id);

        if ($user === null) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '申请用户不存在', 404);
        }

        $familyIds = FamilyMember::query()
            ->where('user_id', (int) $user->id)
            ->orderBy('family_id')
            ->pluck('family_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $families = Family::query()->whereIn('id', $familyIds)->orderBy('id')->get()
            ->map(fn (Family $family): array => [
                'id' => (int) $family->id,
                'name' => (string) $family->name,
                'owner_id' => (int) $family->owner_id,
                'disabled_at' => DateHelper::iso($family->disabled_at),
                'created_at' => DateHelper::iso($family->created_at),
                'updated_at' => DateHelper::iso($family->updated_at),
            ])
            ->all();

        $memberships = $familyIds === [] ? [] : FamilyMember::query()
            ->whereIn('family_id', $familyIds)
            ->orderBy('id')
            ->get()
            ->map(fn (FamilyMember $member): array => [
                'id' => (int) $member->id,
                'family_id' => (int) $member->family_id,
                'user_id' => (int) $member->user_id,
                'role' => (string) $member->role,
                'joined_at' => DateHelper::iso($member->joined_at),
                'created_at' => DateHelper::iso($member->created_at),
                'updated_at' => DateHelper::iso($member->updated_at),
            ])
            ->all();

        $accounts = $familyIds === [] ? [] : Account::query()
            ->whereIn('family_id', $familyIds)
            ->orderBy('id')
            ->get()
            ->map(fn (Account $account): array => [
                'id' => (int) $account->id,
                'family_id' => (int) $account->family_id,
                'name' => (string) $account->name,
                'type' => (string) $account->type,
                'initial_balance_cents' => (int) $account->initial_balance_cents,
                'archived' => (bool) $account->archived,
                'sort' => (int) $account->sort,
                'created_at' => DateHelper::iso($account->created_at),
                'updated_at' => DateHelper::iso($account->updated_at),
            ])
            ->all();

        $categories = $familyIds === [] ? [] : Category::query()
            ->whereIn('family_id', $familyIds)
            ->orderBy('id')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => (int) $category->id,
                'family_id' => (int) $category->family_id,
                'parent_id' => $category->parent_id !== null ? (int) $category->parent_id : null,
                'type' => (string) $category->type,
                'name' => (string) $category->name,
                'icon' => $category->icon,
                'sort' => (int) $category->sort,
                'archived' => (bool) $category->archived,
                'created_at' => DateHelper::iso($category->created_at),
                'updated_at' => DateHelper::iso($category->updated_at),
            ])
            ->all();

        $transactions = $familyIds === [] ? [] : Transaction::query()
            ->whereIn('family_id', $familyIds)
            ->orderBy('id')
            ->get()
            ->map(fn (Transaction $transaction): array => [
                'id' => (int) $transaction->id,
                'family_id' => (int) $transaction->family_id,
                'account_id' => (int) $transaction->account_id,
                'to_account_id' => $transaction->to_account_id !== null ? (int) $transaction->to_account_id : null,
                'category_id' => $transaction->category_id !== null ? (int) $transaction->category_id : null,
                'member_id' => (int) $transaction->member_id,
                'type' => (string) $transaction->type,
                'amount_cents' => (int) $transaction->amount_cents,
                'occurred_at' => DateHelper::iso($transaction->occurred_at),
                'note' => $transaction->note,
                'related_transaction_id' => $transaction->related_transaction_id !== null ? (int) $transaction->related_transaction_id : null,
                'created_by' => (int) $transaction->created_by,
                'updated_by' => (int) $transaction->updated_by,
                'created_at' => DateHelper::iso($transaction->created_at),
                'updated_at' => DateHelper::iso($transaction->updated_at),
            ])
            ->all();

        $budgets = $familyIds === [] ? [] : Budget::query()
            ->whereIn('family_id', $familyIds)
            ->orderBy('id')
            ->get()
            ->map(fn (Budget $budget): array => [
                'id' => (int) $budget->id,
                'family_id' => (int) $budget->family_id,
                'period' => (string) $budget->period,
                'scope' => (string) $budget->scope,
                'category_id' => $budget->category_id !== null ? (int) $budget->category_id : null,
                'amount_cents' => (int) $budget->amount_cents,
                'created_at' => DateHelper::iso($budget->created_at),
                'updated_at' => DateHelper::iso($budget->updated_at),
            ])
            ->all();

        return [
            'generated_at' => DateHelper::iso(now()),
            'request' => [
                'id' => (int) $request->id,
                'type' => DataRequest::TYPE_EXPORT,
                'reason' => $request->reason,
            ],
            // 仅导出白名单字段，明确排除密码、remember_token、token、微信 session_key 等敏感信息
            'user' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'disabled_at' => DateHelper::iso($user->disabled_at),
                'created_at' => DateHelper::iso($user->created_at),
                'updated_at' => DateHelper::iso($user->updated_at),
            ],
            'families' => $families,
            'family_members' => $memberships,
            'accounts' => $accounts,
            'categories' => $categories,
            'transactions' => $transactions,
            'budgets' => $budgets,
        ];
    }

    private static function transition(
        DataRequest $request,
        Admin $admin,
        string $toStatus,
        ?string $note,
        string $action,
        ?string $ip,
    ): DataRequest {
        $note = $note !== null ? trim($note) : null;

        return DB::transaction(function () use ($request, $admin, $toStatus, $note, $action, $ip): DataRequest {
            $fromStatus = (string) $request->status;
            $request->status = $toStatus;

            if ($note !== null && $note !== '') {
                $request->admin_note = $note;
            }

            $request->handled_by_admin_id = (int) $admin->id;
            $request->handled_at = now();
            $request->save();

            AuditLogService::recordAdmin(
                $admin,
                self::AUDIT_ACTION,
                'data_request',
                (int) $request->id,
                [
                    'data_request_id' => (int) $request->id,
                    'action' => $action,
                    'from_status' => $fromStatus,
                    'to_status' => $toStatus,
                    'admin_note' => $request->admin_note,
                    'type' => (string) $request->type,
                ],
                $request->family_id !== null ? (int) $request->family_id : null,
                $ip,
            );

            return $request->fresh(['user', 'family', 'handledByAdmin']);
        });
    }
}
