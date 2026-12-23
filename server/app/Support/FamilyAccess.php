<?php

namespace App\Support;

use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;

class FamilyAccess
{
    public static function resolveFamilyId(Family|int|string|null $family): ?int
    {
        if ($family instanceof Family) {
            return (int) $family->id;
        }

        if ($family === null || $family === '') {
            return null;
        }

        return (int) $family;
    }

    public static function membership(int $userId, Family|int|string|null $family): ?FamilyMember
    {
        $familyId = self::resolveFamilyId($family);
        if ($familyId === null) {
            return null;
        }

        return FamilyMember::query()
            ->where('family_id', $familyId)
            ->where('user_id', $userId)
            ->first();
    }

    public static function isMember(int $userId, Family|int|string|null $family): bool
    {
        return self::membership($userId, $family) !== null;
    }

    public static function memberOrFail(int $userId, Family|int|string|null $family): FamilyMember
    {
        $member = self::membership($userId, $family);

        if ($member === null) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '您不是该家庭成员，无权访问', 403);
        }

        $familyId = (int) $member->family_id;

        if (Family::query()->whereKey($familyId)->whereNotNull('disabled_at')->exists()) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '该家庭已被停用，暂无法访问', 403);
        }

        return $member;
    }

    public static function role(int $userId, Family|int|string|null $family): ?string
    {
        return self::membership($userId, $family)?->role;
    }

    public static function isAdmin(int $userId, Family|int|string|null $family): bool
    {
        return self::role($userId, $family) === FamilyMember::ROLE_ADMIN;
    }

    public static function isOwner(int $userId, Family $family): bool
    {
        return (int) $family->owner_id === $userId;
    }

    public static function isAdminOrOwner(int $userId, Family $family): bool
    {
        return self::isAdmin($userId, $family) || self::isOwner($userId, $family);
    }

    public static function canWrite(int $userId, Family|int|string|null $family): bool
    {
        return in_array(self::role($userId, $family), [
            FamilyMember::ROLE_ADMIN,
            FamilyMember::ROLE_BOOKKEEPER,
        ], true);
    }

    public static function adminCount(int $familyId): int
    {
        return FamilyMember::query()
            ->where('family_id', $familyId)
            ->where('role', FamilyMember::ROLE_ADMIN)
            ->count();
    }
}
