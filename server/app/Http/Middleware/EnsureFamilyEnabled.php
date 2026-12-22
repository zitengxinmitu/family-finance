<?php

namespace App\Http\Middleware;

use App\Modules\Family\Models\Family;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFamilyEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeFamily = $request->route('family');
        $familyId = $routeFamily instanceof Family ? (int) $routeFamily->id : (int) $routeFamily;

        if ($familyId > 0
            && Family::query()->whereKey($familyId)->whereNotNull('disabled_at')->exists()) {
            return response()->view('errors.error', [
                'status' => 403,
                'message' => '该家庭已被停用，暂无法访问',
            ], 403);
        }

        return $next($request);
    }
}
