<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RestrictAdminIp
{
    /**
     * 仅限制 Filament /admin 面板访问：白名单为空时全部放行；
     * 支持单个 IPv4/IPv6 与 CIDR 网段；拒绝时返回 403 中文页并写 warning 日志，不写业务库。
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin') && ! $request->is('admin/*')) {
            return $next($request);
        }

        $allowed = config('admin.allowed_ips', []);

        if (is_string($allowed)) {
            $allowed = array_filter(array_map('trim', explode(',', $allowed)), fn (string $ip): bool => $ip !== '');
        }

        if (! is_array($allowed) || $allowed === []) {
            return $next($request);
        }

        $ip = (string) $request->ip();

        foreach ($allowed as $rule) {
            if (self::ipMatches($ip, (string) $rule)) {
                return $next($request);
            }
        }

        Log::warning('后台访问被 IP 白名单拒绝', [
            'ip' => $ip,
            'path' => $request->path(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return response()->view('errors.error', [
            'status' => 403,
            'message' => '当前 IP 不在后台访问白名单内，无法访问运营后台',
        ], 403);
    }

    public static function ipMatches(string $ip, string $rule): bool
    {
        $rule = trim($rule);

        if ($rule === '' || $ip === '') {
            return false;
        }

        if (! str_contains($rule, '/')) {
            $ipBin = @inet_pton($ip);
            $ruleBin = @inet_pton($rule);

            if ($ipBin !== false && $ruleBin !== false) {
                return $ipBin === $ruleBin;
            }

            return $ip === $rule;
        }

        [$subnet, $bits] = explode('/', $rule, 2);

        if (! is_numeric($bits)) {
            return false;
        }

        $bits = (int) $bits;

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if ($bits < 0 || $bits > 32) {
                return false;
            }

            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);

            if ($ipLong === false || $subnetLong === false) {
                return false;
            }

            if ($bits === 0) {
                return true;
            }

            $mask = (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;

            return ($ipLong & $mask) === ($subnetLong & $mask);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
            && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            if ($bits < 0 || $bits > 128) {
                return false;
            }

            $ipBin = @inet_pton($ip);
            $subnetBin = @inet_pton($subnet);

            if ($ipBin === false || $subnetBin === false) {
                return false;
            }

            $fullBytes = intdiv($bits, 8);
            $remainingBits = $bits % 8;

            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
                return false;
            }

            if ($remainingBits === 0) {
                return true;
            }

            $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

            return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
        }

        return false;
    }
}
