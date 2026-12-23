<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserNotDisabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User
            && ($user->disabled_at !== null
                || User::query()->whereKey($user->getKey())->whereNotNull('disabled_at')->exists())) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'code' => ApiResponse::CODE_FORBIDDEN,
                    'message' => '该账号已被停用，请联系管理员',
                    'data' => null,
                ], 403);
            }

            return redirect()
                ->route('portal.login')
                ->with('error', '该账号已被停用，请联系管理员');
        }

        return $next($request);
    }
}
