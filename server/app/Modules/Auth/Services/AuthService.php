<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Family\Services\FamilyService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class AuthService
{
    /**
     * 微信小程序登录：code 换 openid，新用户自动建 user + user_identity(wechat_mp)。
     *
     * @return array{user: User, token: string, families: array}
     */
    public static function wechatLogin(string $code): array
    {
        $appid = (string) config('services.wechat.appid', '');
        $secret = (string) config('services.wechat.secret', '');

        if ($appid === '' || $secret === '') {
            throw new BusinessException(
                ApiResponse::CODE_CONFLICT,
                '微信登录未配置：请在 .env 中设置 WECHAT_APPID 与 WECHAT_SECRET',
                400,
            );
        }

        try {
            $response = Http::timeout(5)->get('https://api.weixin.qq.com/sns/jscode2session', [
                'appid' => $appid,
                'secret' => $secret,
                'js_code' => $code,
                'grant_type' => 'authorization_code',
            ]);
        } catch (Throwable $e) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '微信接口调用失败，请稍后重试', 502);
        }

        if (! $response->successful()) {
            throw new BusinessException(ApiResponse::CODE_CONFLICT, '微信接口调用失败，请稍后重试', 502);
        }

        $payload = $response->json();
        $openid = $payload['openid'] ?? null;

        if (! empty($payload['errcode']) || empty($openid)) {
            $errmsg = $payload['errmsg'] ?? '无效的登录凭证 code';

            throw new BusinessException(ApiResponse::CODE_CONFLICT, '微信登录失败：'.$errmsg, 400);
        }

        $unionid = $payload['unionid'] ?? null;
        $sessionKey = $payload['session_key'] ?? null;

        try {
            $user = DB::transaction(function () use ($openid, $unionid, $sessionKey) {
                $identity = UserIdentity::query()
                    ->where('provider', UserIdentity::PROVIDER_WECHAT_MP)
                    ->where('openid', $openid)
                    ->lockForUpdate()
                    ->first();

                if ($identity !== null) {
                    if ($unionid !== null && $unionid !== '') {
                        $identity->unionid = $unionid;
                    }
                    if ($sessionKey !== null && $sessionKey !== '') {
                        $identity->credential = $sessionKey;
                    }
                    $identity->save();

                    return $identity->user;
                }

                $user = User::create([
                    'name' => '微信用户',
                ]);

                UserIdentity::create([
                    'user_id' => $user->id,
                    'provider' => UserIdentity::PROVIDER_WECHAT_MP,
                    'openid' => $openid,
                    'unionid' => $unionid,
                    'credential' => $sessionKey,
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException $e) {
            $identity = UserIdentity::query()
                ->where('provider', UserIdentity::PROVIDER_WECHAT_MP)
                ->where('openid', $openid)
                ->first();

            if ($identity === null || $identity->user === null) {
                throw $e;
            }

            if ($unionid !== null && $unionid !== '') {
                $identity->unionid = $unionid;
            }
            if ($sessionKey !== null && $sessionKey !== '') {
                $identity->credential = $sessionKey;
            }
            $identity->save();

            $user = $identity->user;
        }

        if ($user->disabled_at !== null) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '该账号已被停用，请联系管理员', 403);
        }

        $token = $user->createToken('wechat-mini-program')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'families' => FamilyService::familiesOf($user),
        ];
    }
}
