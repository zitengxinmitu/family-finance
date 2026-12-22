<?php

namespace App\Modules\Admin\Services;

use App\Models\Admin;
use App\Modules\Notification\Models\Announcement;
use App\Support\AdminPermissions;
use App\Support\ApiResponse;
use App\Support\BusinessException;

class AdminManagementService
{
    public static function create(Admin $actor, array $data): Admin
    {
        self::ensureSuperAdmin($actor);

        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $role = (string) ($data['role'] ?? Admin::ROLE_SUPER_ADMIN);

        if ($name === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请输入管理员姓名', 422);
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '管理员邮箱格式不正确', 422);
        }

        if (Admin::query()->where('email', $email)->exists()) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '该邮箱已被其他管理员使用', 409);
        }

        if (! in_array($role, Admin::ROLES, true)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '管理员角色无效', 422);
        }

        if (mb_strlen($password) < 8) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '管理员密码至少需要 8 位', 422);
        }

        return Admin::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => $role,
        ]);
    }

    public static function update(Admin $target, Admin $actor, array $data): Admin
    {
        self::ensureSuperAdmin($actor);

        $name = trim((string) ($data['name'] ?? $target->name));
        $email = strtolower(trim((string) ($data['email'] ?? $target->email)));
        $role = (string) ($data['role'] ?? $target->role);

        if ($name === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请输入管理员姓名', 422);
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '管理员邮箱格式不正确', 422);
        }

        if (Admin::query()->where('email', $email)->whereKeyNot($target->id)->exists()) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '该邮箱已被其他管理员使用', 409);
        }

        if (! in_array($role, Admin::ROLES, true)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '管理员角色无效', 422);
        }

        if (! self::canDemote($target, $role)) {
            throw new BusinessException(
                ApiResponse::CODE_CONFLICT,
                '至少保留一名超级管理员，不能降级最后一个超级管理员',
                409,
            );
        }

        $target->fill([
            'name' => $name,
            'email' => $email,
            'role' => $role,
        ]);
        $target->save();

        return $target->refresh();
    }

    public static function resetPassword(Admin $target, Admin $actor, string $password): void
    {
        self::ensureSuperAdmin($actor);

        if (mb_strlen($password) < 8) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '新密码至少需要 8 位', 422);
        }

        $target->password = $password;
        $target->save();
    }

    public static function disable(Admin $target, Admin $actor): void
    {
        self::ensureSuperAdmin($actor);

        if ((int) $target->id === (int) $actor->id) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '不能停用自己', 409);
        }

        if (self::isLastActiveSuperAdmin($target)) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '不能停用最后一个超级管理员', 409);
        }

        $target->disabled_at = now();
        $target->remember_token = null;
        $target->save();
    }

    public static function enable(Admin $target, Admin $actor): void
    {
        self::ensureSuperAdmin($actor);

        $target->disabled_at = null;
        $target->save();
    }

    public static function delete(Admin $target, Admin $actor): void
    {
        self::ensureSuperAdmin($actor);

        if ((int) $target->id === (int) $actor->id) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '不能删除自己', 409);
        }

        if (self::isLastActiveSuperAdmin($target)) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '不能删除最后一个超级管理员', 409);
        }

        if (Announcement::query()->where('admin_id', $target->id)->exists()) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '该管理员已创建公告，无法删除，请改为停用', 409);
        }

        $target->delete();
    }

    public static function canDemote(Admin $target, string $newRole): bool
    {
        return ! ($target->isSuperAdmin()
            && $newRole !== Admin::ROLE_SUPER_ADMIN
            && self::isLastActiveSuperAdmin($target));
    }

    public static function isLastActiveSuperAdmin(Admin $target): bool
    {
        return $target->isSuperAdmin()
            && ! $target->isDisabled()
            && self::activeSuperAdminCount((int) $target->id) < 1;
    }

    private static function activeSuperAdminCount(?int $excludeId = null): int
    {
        return Admin::query()
            ->where('role', Admin::ROLE_SUPER_ADMIN)
            ->whereNull('disabled_at')
            ->when($excludeId !== null, fn ($query) => $query->where('id', '!=', $excludeId))
            ->count();
    }

    private static function ensureSuperAdmin(Admin $actor): void
    {
        if (! AdminPermissions::allows($actor, AdminPermissions::MANAGE_ADMINS)) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '无权限执行此操作', 403);
        }
    }
}
