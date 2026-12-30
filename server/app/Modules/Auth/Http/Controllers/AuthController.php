<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Family\Services\FamilyService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $result = AuthService::wechatLogin((string) $request->validated('code'));
        $user = $result['user'];

        return ApiResponse::success([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'user' => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'phone' => $user->phone,
            ],
            'families' => $result['families'],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success([
            'id' => (int) $user->id,
            'name' => $user->name,
            'avatar' => $user->avatar,
            'phone' => $user->phone,
            'current_family_id' => FamilyAccess::defaultFamilyId($user),
            'families' => FamilyService::familiesOf($user),
        ]);
    }

    public function bindPhone(): JsonResponse
    {
        return ApiResponse::error(
            ApiResponse::CODE_CONFLICT,
            '手机号绑定暂未开放：短信服务尚未接入，请稍后再试',
            501,
        );
    }
}
