<?php

namespace App\Modules\Family\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyInvite;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\File;
use App\Modules\Ledger\Models\IdempotencyKey;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\CategoryTemplateService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use App\Support\Labels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class FamilyService
{
    public static function familiesOf(User $user): array
    {
        $members = FamilyMember::query()
            ->with('family')
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get()
            ->filter(fn (FamilyMember $member) => $member->family !== null);

        $familyIds = $members->pluck('family_id')->map(fn ($id) => (int) $id)->all();
        $counts = $familyIds === []
            ? []
            : FamilyMember::query()
                ->whereIn('family_id', $familyIds)
                ->selectRaw('family_id, COUNT(*) as total')
                ->groupBy('family_id')
                ->pluck('total', 'family_id')
                ->map(fn ($count) => (int) $count)
                ->all();

        return $members
            ->map(fn (FamilyMember $member) => self::presentFamilyWithRole(
                $member->family,
                (int) $user->id,
                $member->role,
                (int) ($counts[(int) $member->family_id] ?? 0),
            ))
            ->values()
            ->all();
    }

    public static function presentFamily(Family $family, ?string $role = null): array
    {
        $data = [
            'id' => (int) $family->id,
            'name' => $family->name,
            'owner_id' => (int) $family->owner_id,
            'created_at' => DateHelper::iso($family->created_at),
            'updated_at' => DateHelper::iso($family->updated_at),
        ];

        if ($role !== null) {
            $data['role'] = $role;
        }

        return $data;
    }

    public static function presentFamilyWithRole(Family $family, int $userId, string $role, ?int $memberCount = null): array
    {
        $effectiveRole = (int) $family->owner_id === $userId ? 'owner' : $role;

        return array_merge(self::presentFamily($family, $effectiveRole), [
            'role_label' => Labels::role($effectiveRole),
            'member_count' => $memberCount ?? self::memberCount((int) $family->id),
        ]);
    }

    public static function memberCount(int $familyId): int
    {
        return FamilyMember::query()
            ->where('family_id', $familyId)
            ->count();
    }

    public static function switchFamily(User $user, Family $family): array
    {
        $member = FamilyAccess::membership((int) $user->id, $family);

        if ($member === null) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '家庭不存在', 404);
        }

        $user->current_family_id = (int) $family->id;
        $user->save();

        $role = (int) $family->owner_id === (int) $user->id ? 'owner' : $member->role;

        return [
            'current_family_id' => (int) $family->id,
            'family' => [
                'id' => (int) $family->id,
                'name' => $family->name,
                'role' => $role,
                'role_label' => Labels::role($role),
                'member_count' => self::memberCount((int) $family->id),
            ],
        ];
    }

    public static function presentMember(FamilyMember $member, Family $family): array
    {
        $user = $member->relationLoaded('user') ? $member->user : $member->user()->first();

        return [
            'user_id' => (int) $member->user_id,
            'name' => $user?->name,
            'avatar' => $user?->avatar,
            'phone' => $user?->phone,
            'role' => $member->role,
            'joined_at' => DateHelper::iso($member->joined_at),
            'is_owner' => (int) $family->owner_id === (int) $member->user_id,
        ];
    }

    public static function presentInvite(FamilyInvite $invite): array
    {
        return [
            'id' => (int) $invite->id,
            'family_id' => (int) $invite->family_id,
            'role' => $invite->role,
            'code' => $invite->code,
            'expires_at' => DateHelper::iso($invite->expires_at),
            'used_at' => DateHelper::iso($invite->used_at),
            'used_by' => $invite->used_by !== null ? (int) $invite->used_by : null,
            'created_by' => (int) $invite->created_by,
            'created_at' => DateHelper::iso($invite->created_at),
        ];
    }

    public static function createFamily(User $user, string $name): array
    {
        $family = DB::transaction(function () use ($user, $name) {
            $family = Family::create([
                'name' => $name,
                'owner_id' => $user->id,
            ]);

            FamilyMember::create([
                'family_id' => $family->id,
                'user_id' => $user->id,
                'role' => FamilyMember::ROLE_ADMIN,
                'joined_at' => now(),
            ]);

            // 新家庭按启用的分类模板生成默认分类（无模板时不生成）。
            CategoryTemplateService::applyToFamily($family);

            return $family;
        });

        return self::presentFamily($family, FamilyMember::ROLE_ADMIN);
    }

    public static function createInvite(Family $family, User $actor, string $role, ?int $expiresInDays = null, ?string $ip = null): array
    {
        $days = $expiresInDays ?? 7;

        do {
            $code = Str::upper(Str::random(8));
        } while (FamilyInvite::query()->where('code', $code)->exists());

        $invite = DB::transaction(function () use ($family, $actor, $role, $days, $code, $ip) {
            $invite = FamilyInvite::create([
                'family_id' => $family->id,
                'role' => $role,
                'code' => $code,
                'expires_at' => now()->addDays($days),
                'created_by' => $actor->id,
            ]);

            AuditLogService::record(
                (int) $family->id,
                (int) $actor->id,
                'invite.create',
                'family_invite',
                (int) $invite->id,
                ['role' => $role, 'expires_at' => DateHelper::iso($invite->expires_at)],
                $ip,
            );

            return $invite;
        });

        return self::presentInvite($invite);
    }

    public static function joinFamily(User $user, string $code, ?string $ip = null): array
    {
        $code = strtoupper(trim($code));

        return DB::transaction(function () use ($user, $code, $ip) {
            $invite = FamilyInvite::query()
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if ($invite === null) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '邀请码无效', 400);
            }

            if ($invite->isUsed()) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '邀请码已被使用', 409);
            }

            if ($invite->isExpired()) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '邀请码已过期', 409);
            }

            $family = Family::query()->findOrFail($invite->family_id);

            if ($family->disabled_at !== null) {
                throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '该家庭已被停用，暂无法加入', 403);
            }

            $existing = FamilyMember::query()
                ->where('family_id', $family->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing !== null) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '您已是该家庭成员', 409);
            }

            FamilyMember::create([
                'family_id' => $family->id,
                'user_id' => $user->id,
                'role' => $invite->role,
                'joined_at' => now(),
            ]);

            $invite->used_at = now();
            $invite->used_by = $user->id;
            $invite->save();

            AuditLogService::record(
                (int) $family->id,
                (int) $user->id,
                'member.join',
                'user',
                (int) $user->id,
                ['role' => $invite->role, 'invite_id' => (int) $invite->id],
                $ip,
            );

            return [
                'family' => self::presentFamily($family, $invite->role),
                'role' => $invite->role,
            ];
        });
    }

    public static function members(Family $family): array
    {
        return FamilyMember::query()
            ->with('user')
            ->where('family_id', $family->id)
            ->orderBy('id')
            ->get()
            ->map(fn (FamilyMember $member) => self::presentMember($member, $family))
            ->all();
    }

    public static function updateMemberRole(
        Family $family,
        int $targetUserId,
        string $role,
        ?User $actor = null,
        ?string $ip = null,
    ): array {
        return DB::transaction(function () use ($family, $targetUserId, $role, $actor, $ip): array {
            $lockedFamily = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();

            $member = FamilyMember::query()
                ->with('user')
                ->where('family_id', $lockedFamily->id)
                ->where('user_id', $targetUserId)
                ->lockForUpdate()
                ->first();

            if ($member === null) {
                throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '成员不存在', 404);
            }

            if ($member->role === $role) {
                return self::presentMember($member, $lockedFamily);
            }

            if ((int) $lockedFamily->owner_id === $targetUserId && $role !== FamilyMember::ROLE_ADMIN) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '家庭创建者必须保留管理员角色，请先转让家庭',
                    409,
                );
            }

            if ($member->role === FamilyMember::ROLE_ADMIN
                && $role !== FamilyMember::ROLE_ADMIN
                && FamilyAccess::adminCount($lockedFamily->id) <= 1) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '至少保留一名管理员，最后一名管理员不可降级',
                    409,
                );
            }

            $oldRole = $member->role;
            $member->role = $role;
            $member->save();

            if ($actor !== null) {
                AuditLogService::record(
                    (int) $lockedFamily->id,
                    (int) $actor->id,
                    'member.role_change',
                    'family_member',
                    (int) $member->id,
                    ['user_id' => (int) $member->user_id, 'from' => $oldRole, 'to' => $role],
                    $ip,
                );
            }

            return self::presentMember($member, $lockedFamily);
        });
    }

    public static function removeMember(
        Family $family,
        int $targetUserId,
        ?User $actor = null,
        ?string $ip = null,
    ): void {
        DB::transaction(function () use ($family, $targetUserId, $actor, $ip): void {
            $lockedFamily = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedFamily->owner_id === $targetUserId) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '家庭创建者不可被移除', 409);
            }

            $member = FamilyMember::query()
                ->where('family_id', $lockedFamily->id)
                ->where('user_id', $targetUserId)
                ->lockForUpdate()
                ->first();

            if ($member === null) {
                throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '成员不存在', 404);
            }

            if ($member->role === FamilyMember::ROLE_ADMIN && FamilyAccess::adminCount($lockedFamily->id) <= 1) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '至少保留一名管理员，最后一名管理员不可移除',
                    409,
                );
            }

            if ($actor !== null) {
                AuditLogService::record(
                    (int) $lockedFamily->id,
                    (int) $actor->id,
                    'member.remove',
                    'family_member',
                    (int) $member->id,
                    ['user_id' => (int) $member->user_id, 'role' => $member->role],
                    $ip,
                );
            }

            $member->delete();
        });
    }

    public static function leaveFamily(Family $family, User $user, ?string $ip = null): void
    {
        DB::transaction(function () use ($family, $user, $ip): void {
            $lockedFamily = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();

            $member = FamilyMember::query()
                ->where('family_id', $lockedFamily->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($member === null) {
                throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '您不是该家庭成员', 403);
            }

            if ((int) $lockedFamily->owner_id === (int) $user->id) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '家庭创建者不可退出，请先转让或解散家庭',
                    409,
                );
            }

            if ($member->role === FamilyMember::ROLE_ADMIN && FamilyAccess::adminCount($lockedFamily->id) <= 1) {
                throw new BusinessException(
                    ApiResponse::CODE_CONFLICT,
                    '至少保留一名管理员，最后一名管理员不可退出',
                    409,
                );
            }

            AuditLogService::record(
                (int) $lockedFamily->id,
                (int) $user->id,
                'member.leave',
                'family_member',
                (int) $member->id,
                ['user_id' => (int) $user->id, 'role' => $member->role],
                $ip,
            );

            $member->delete();
        });
    }

    public static function disableByAdmin(Family $family, Admin $admin, ?string $ip = null): void
    {
        DB::transaction(function () use ($family, $admin, $ip): void {
            $locked = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();
            $locked->disabled_at = now();
            $locked->save();

            AuditLogService::recordAdmin(
                $admin,
                'family.disable_by_admin',
                'family',
                (int) $locked->id,
                [
                    'family_id' => (int) $locked->id,
                    'name' => $locked->name,
                    'owner_id' => (int) $locked->owner_id,
                    'disabled_at' => DateHelper::iso($locked->disabled_at),
                ],
                (int) $locked->id,
                $ip,
            );
        });

        $family->refresh();
    }

    public static function enableByAdmin(Family $family, Admin $admin, ?string $ip = null): void
    {
        DB::transaction(function () use ($family, $admin, $ip): void {
            $locked = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->disabled_at;
            $locked->disabled_at = null;
            $locked->save();

            AuditLogService::recordAdmin(
                $admin,
                'family.enable_by_admin',
                'family',
                (int) $locked->id,
                [
                    'family_id' => (int) $locked->id,
                    'name' => $locked->name,
                    'owner_id' => (int) $locked->owner_id,
                    'disabled_at' => null,
                    'previous_disabled_at' => DateHelper::iso($previous),
                ],
                (int) $locked->id,
                $ip,
            );
        });

        $family->refresh();
    }

    public static function transferOwnership(Family $family, User $actor, int $targetUserId, ?string $ip = null): array
    {
        if ((int) $actor->id === $targetUserId) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '不能将家庭转让给自己', 409);
        }

        self::transferOwnershipInternal($family, $actor, null, $targetUserId, $ip);

        $family->refresh();
        $role = FamilyAccess::role((int) $actor->id, $family);

        return self::presentFamily($family, $role);
    }

    public static function transferOwnershipByAdmin(Family $family, int $targetUserId, Admin $admin, ?string $ip = null): void
    {
        self::transferOwnershipInternal($family, null, $admin, $targetUserId, $ip);
        $family->refresh();
    }

    private static function transferOwnershipInternal(
        Family $family,
        ?User $actor,
        ?Admin $admin,
        int $targetUserId,
        ?string $ip = null,
    ): void {
        DB::transaction(function () use ($family, $actor, $admin, $targetUserId, $ip): void {
            $lockedFamily = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedFamily->owner_id === $targetUserId) {
                throw new BusinessException(ApiResponse::CODE_CONFLICT, '目标用户已是该家庭创建者', 409);
            }

            $target = FamilyMember::query()
                ->with('user')
                ->where('family_id', $lockedFamily->id)
                ->where('user_id', $targetUserId)
                ->lockForUpdate()
                ->first();

            if ($target === null) {
                throw new BusinessException(
                    $admin !== null ? ApiResponse::CODE_INVALID_PARAM : ApiResponse::CODE_CONFLICT,
                    '目标用户不是该家庭成员',
                    $admin !== null ? 422 : 400,
                );
            }

            $oldOwnerId = (int) $lockedFamily->owner_id;

            if ($target->role !== FamilyMember::ROLE_ADMIN) {
                $target->role = FamilyMember::ROLE_ADMIN;
                $target->save();
            }

            $lockedFamily->owner_id = $target->user_id;
            $lockedFamily->save();

            $oldOwner = FamilyMember::query()
                ->where('family_id', $lockedFamily->id)
                ->where('user_id', $oldOwnerId)
                ->lockForUpdate()
                ->first();
            if ($oldOwner !== null && $oldOwner->role !== FamilyMember::ROLE_ADMIN) {
                $oldOwner->role = FamilyMember::ROLE_ADMIN;
                $oldOwner->save();
            }

            if ($admin !== null) {
                AuditLogService::recordAdmin(
                    $admin,
                    'family.transfer_by_admin',
                    'family',
                    (int) $lockedFamily->id,
                    [
                        'family_id' => (int) $lockedFamily->id,
                        'owner_id' => ['from' => $oldOwnerId, 'to' => (int) $target->user_id],
                        'target_user_id' => (int) $target->user_id,
                    ],
                    (int) $lockedFamily->id,
                    $ip,
                );
            } elseif ($actor !== null) {
                AuditLogService::record(
                    (int) $lockedFamily->id,
                    (int) $actor->id,
                    'family.transfer',
                    'family',
                    (int) $lockedFamily->id,
                    ['owner_id' => ['from' => $oldOwnerId, 'to' => (int) $target->user_id]],
                    $ip,
                );
            }
        });
    }

    public static function dissolve(Family $family, ?User $actor = null, ?string $ip = null): void
    {
        self::dissolveInternal($family, $actor, null, $ip);
    }

    public static function dissolveByAdmin(Family $family, Admin $admin, ?string $ip = null): void
    {
        self::dissolveInternal($family, null, $admin, $ip);
    }

    private static function dissolveInternal(Family $family, ?User $actor, ?Admin $admin, ?string $ip = null): void
    {
        $files = File::query()->where('family_id', $family->id)->get(['id', 'disk', 'path']);

        DB::transaction(function () use ($family, $actor, $admin, $ip) {
            $lockedFamily = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();

            $transactionIds = Transaction::withTrashed()
                ->where('family_id', $lockedFamily->id)
                ->pluck('id');

            if ($transactionIds->isNotEmpty()) {
                DB::table('transaction_attachment')->whereIn('transaction_id', $transactionIds)->delete();
            }

            Transaction::withTrashed()->where('family_id', $lockedFamily->id)->forceDelete();
            Budget::query()->where('family_id', $lockedFamily->id)->delete();
            Category::query()->where('family_id', $lockedFamily->id)->update(['parent_id' => null]);
            Category::query()->where('family_id', $lockedFamily->id)->delete();
            Account::query()->where('family_id', $lockedFamily->id)->delete();
            File::query()->where('family_id', $lockedFamily->id)->delete();
            FamilyInvite::query()->where('family_id', $lockedFamily->id)->delete();
            FamilyMember::query()->where('family_id', $lockedFamily->id)->delete();
            IdempotencyKey::query()->where('family_id', $lockedFamily->id)->delete();

            if ($admin !== null) {
                AuditLogService::recordAdmin(
                    $admin,
                    'family.dissolve_by_admin',
                    'family',
                    (int) $lockedFamily->id,
                    [
                        'family_id' => (int) $lockedFamily->id,
                        'name' => $lockedFamily->name,
                        'owner_id' => (int) $lockedFamily->owner_id,
                    ],
                    (int) $lockedFamily->id,
                    $ip,
                );
            } elseif ($actor !== null) {
                AuditLogService::record(
                    (int) $lockedFamily->id,
                    (int) $actor->id,
                    'family.dissolve',
                    'family',
                    (int) $lockedFamily->id,
                    ['name' => $lockedFamily->name, 'owner_id' => (int) $lockedFamily->owner_id],
                    $ip,
                );
            }

            $lockedFamily->delete();
        });

        foreach ($files as $file) {
            try {
                Storage::disk($file->disk)->delete($file->path);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
