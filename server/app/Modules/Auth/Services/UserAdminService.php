<?php

namespace App\Modules\Auth\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Family\Services\AuditLogService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class UserAdminService
{
    public static function disable(User $user, Admin $admin, ?string $ip = null): void
    {
        DB::transaction(function () use ($user, $admin, $ip): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $locked->disabled_at = now();
            $locked->remember_token = null;
            $locked->save();
            $locked->tokens()->delete();

            AuditLogService::recordAdmin(
                $admin,
                'user.disable_by_admin',
                'user',
                (int) $locked->id,
                [
                    'user_id' => (int) $locked->id,
                    'name' => $locked->name,
                    'email' => $locked->email,
                    'disabled_at' => DateHelper::iso($locked->disabled_at),
                ],
                null,
                $ip,
            );
        });

        $user->refresh();
        self::invalidateSessions($user);
    }

    public static function enable(User $user, Admin $admin, ?string $ip = null): void
    {
        DB::transaction(function () use ($user, $admin, $ip): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $previous = $locked->disabled_at;
            $locked->disabled_at = null;
            $locked->save();

            AuditLogService::recordAdmin(
                $admin,
                'user.enable_by_admin',
                'user',
                (int) $locked->id,
                [
                    'user_id' => (int) $locked->id,
                    'name' => $locked->name,
                    'email' => $locked->email,
                    'disabled_at' => null,
                    'previous_disabled_at' => DateHelper::iso($previous),
                ],
                null,
                $ip,
            );
        });

        $user->refresh();
    }

    public static function resetPassword(User $user, Admin $admin, string $password, ?string $ip = null): void
    {
        if (mb_strlen($password) < 8) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '新密码至少需要 8 位', 422);
        }

        DB::transaction(function () use ($user, $admin, $password, $ip): void {
            self::lockAndRevokeTokens($user);

            $user->password = $password;
            $user->save();

            AuditLogService::recordAdmin(
                $admin,
                'user.reset_password_by_admin',
                'user',
                (int) $user->id,
                [
                    'user_id' => (int) $user->id,
                    'name' => $user->name,
                    'tokens_revoked' => true,
                ],
                null,
                $ip,
            );
        });

        $user->refresh();
    }

    public static function unbindWechat(User $user, Admin $admin, ?string $ip = null): int
    {
        $deleted = DB::transaction(function () use ($user, $admin, $ip): int {
            $deleted = UserIdentity::query()
                ->where('user_id', $user->id)
                ->whereIn('provider', ['wechat', UserIdentity::PROVIDER_WECHAT_MP])
                ->delete();

            AuditLogService::recordAdmin(
                $admin,
                'user.unbind_wechat_by_admin',
                'user',
                (int) $user->id,
                [
                    'user_id' => (int) $user->id,
                    'name' => $user->name,
                    'unbound_count' => $deleted,
                ],
                null,
                $ip,
            );

            return $deleted;
        });

        return $deleted;
    }

    public static function forceLogout(User $user, Admin $admin, ?string $ip = null): int
    {
        return DB::transaction(function () use ($user, $admin, $ip): int {
            $revoked = self::lockAndRevokeTokens($user);

            AuditLogService::recordAdmin(
                $admin,
                'user.force_logout_by_admin',
                'user',
                (int) $user->id,
                [
                    'user_id' => (int) $user->id,
                    'name' => $user->name,
                    'tokens_revoked' => $revoked,
                ],
                null,
                $ip,
            );

            return $revoked;
        });
    }

    private static function lockAndRevokeTokens(User $user): int
    {
        $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

        return (int) $locked->tokens()->delete();
    }

    private static function invalidateSessions(User $user): void
    {
        try {
            if (config('session.driver') === 'database') {
                $table = (string) config('session.table', 'sessions');

                if (Schema::hasTable($table) && Schema::hasColumn($table, 'user_id')) {
                    DB::table($table)->where('user_id', $user->id)->delete();
                }
            }

            if ((int) Auth::guard('web')->id() === (int) $user->id) {
                Auth::guard('web')->logout();

                $request = request();
                if ($request !== null && $request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            }
        } catch (Throwable) {
            // 会话清理失败不阻断管理员停用操作，后续请求仍会校验 disabled_at
        }
    }
}
