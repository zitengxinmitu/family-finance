<?php

namespace App\Modules\Admin\Services;

use App\Models\Admin;
use App\Modules\Admin\Models\AdminLoginLog;
use Illuminate\Http\Request;

class AdminLoginLogService
{
    public static function recordLogin(Admin $admin, Request $request): AdminLoginLog
    {
        $loggedInAt = now();
        $ip = $request->ip();
        $userAgent = (string) $request->userAgent();

        $log = AdminLoginLog::create([
            'admin_id' => (int) $admin->id,
            'ip' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 500),
            'logged_in_at' => $loggedInAt,
        ]);

        $admin->forceFill([
            'last_login_at' => $loggedInAt,
            'last_login_ip' => $ip,
        ])->saveQuietly();

        return $log;
    }
}
