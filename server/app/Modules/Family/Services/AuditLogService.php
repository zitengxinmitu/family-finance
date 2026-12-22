<?php

namespace App\Modules\Family\Services;

use App\Models\Admin;
use App\Modules\Family\Models\AuditLog;

class AuditLogService
{
    public static function record(
        int $familyId,
        int $userId,
        string $action,
        string $targetType,
        ?int $targetId = null,
        ?array $changes = null,
        ?string $ip = null,
    ): AuditLog {
        return AuditLog::create([
            'family_id' => $familyId,
            'user_id' => $userId,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'changes' => $changes,
            'ip' => $ip ?? request()->ip(),
        ]);
    }

    public static function recordAdmin(
        Admin $admin,
        string $action,
        string $targetType,
        ?int $targetId = null,
        ?array $changes = null,
        ?int $familyId = null,
        ?string $ip = null,
    ): AuditLog {
        return AuditLog::create([
            'family_id' => $familyId,
            'user_id' => null,
            'admin_id' => (int) $admin->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'changes' => $changes,
            'ip' => $ip ?? request()->ip(),
        ]);
    }
}
