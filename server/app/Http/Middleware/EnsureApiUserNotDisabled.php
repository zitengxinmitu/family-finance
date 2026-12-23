<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiUserNotDisabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User
            && ($user->disabled_at !== null
                || User::query()->whereKey($user->getKey())->whereNotNull('disabled_at')->exists())) {
            return ApiResponse::error(ApiResponse::CODE_FORBIDDEN, '该账号已被停用，请联系管理员', 403);
        }

        return $next($request);
    }
}
