<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

class ApiResponse
{
    public const CODE_OK = 0;
    public const CODE_INVALID_PARAM = 10001;
    public const CODE_UNAUTHENTICATED = 10003;
    public const CODE_NOT_FOUND = 20001;
    public const CODE_FORBIDDEN = 30001;
    public const CODE_CONFLICT = 40001;
    public const CODE_SERVER_ERROR = 50000;

    public static function success(mixed $data = null, string $message = 'ok', int $status = 200): JsonResponse
    {
        return response()->json([
            'code' => self::CODE_OK,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error(int $code, string $message, int $status = 400, mixed $data = null): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], $status);
    }
}
