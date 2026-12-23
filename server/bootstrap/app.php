<?php

use App\Console\Kernel as ConsoleKernel;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('admin') || $request->is('admin/*')) {
                return route('filament.admin.auth.login');
            }

            return route('portal.login');
        });

        $trustedProxies = env('TRUSTED_PROXIES') ? array_map('trim', explode(',', env('TRUSTED_PROXIES'))) : null;
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $proxies = array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));
            if ($proxies !== []) {
                $middleware->trustProxies(at: $proxies);
            }
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                if ($e instanceof BusinessException) {
                    return ApiResponse::error($e->errorCode, $e->getMessage(), $e->httpStatus, $e->data);
                }

                if ($e instanceof ValidationException) {
                    $errors = $e->errors();
                    $first = collect($errors)->flatten()->first();

                    return ApiResponse::error(
                        ApiResponse::CODE_INVALID_PARAM,
                        is_string($first) && $first !== '' ? $first : '参数校验失败',
                        422,
                        ['errors' => $errors],
                    );
                }

                if ($e instanceof AuthenticationException) {
                    return ApiResponse::error(ApiResponse::CODE_UNAUTHENTICATED, '未登录或登录已失效', 401);
                }

                if ($e instanceof AuthorizationException) {
                    return ApiResponse::error(
                        ApiResponse::CODE_FORBIDDEN,
                        '无权限执行此操作',
                        403,
                    );
                }

                if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                    return ApiResponse::error(ApiResponse::CODE_NOT_FOUND, '资源不存在', 404);
                }

                if ($e instanceof MethodNotAllowedHttpException) {
                    return ApiResponse::error(ApiResponse::CODE_CONFLICT, '请求方法不被支持', 405);
                }

                if ($e instanceof HttpExceptionInterface) {
                    $status = $e->getStatusCode();
                    $code = match (true) {
                        $status === 401 => ApiResponse::CODE_UNAUTHENTICATED,
                        $status === 403 => ApiResponse::CODE_FORBIDDEN,
                        $status === 404 => ApiResponse::CODE_NOT_FOUND,
                        $status >= 400 && $status < 500 => ApiResponse::CODE_CONFLICT,
                        default => ApiResponse::CODE_SERVER_ERROR,
                    };

                    return ApiResponse::error($code, $e->getMessage() !== '' ? $e->getMessage() : '请求处理失败', $status);
                }

                report($e);

                return ApiResponse::error(ApiResponse::CODE_SERVER_ERROR, '服务器内部错误', 500);
            }

            // Web 页面：统一中文错误提示，不暴露堆栈与内部路径
            if ($e instanceof ValidationException) {
                return null;
            }

            if ($e instanceof BusinessException) {
                return redirect()->back()->withInput()->with('error', $e->getMessage());
            }

            if ($e instanceof AuthenticationException) {
                $loginUrl = ($request->is('admin') || $request->is('admin/*'))
                    ? route('filament.admin.auth.login')
                    : route('portal.login');

                return redirect()->guest($loginUrl);
            }

            if ($e instanceof AuthorizationException) {
                return response()->view('errors.error', [
                    'status' => 403,
                    'message' => '无权限执行此操作',
                ], 403);
            }

            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return response()->view('errors.error', [
                    'status' => 404,
                    'message' => '页面不存在或资源已被移除',
                ], 404);
            }

            if ($e instanceof MethodNotAllowedHttpException) {
                return response()->view('errors.error', [
                    'status' => 405,
                    'message' => '请求方法不被支持',
                ], 405);
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $message = match ($status) {
                    401 => '未登录或登录已失效',
                    403 => '无权限执行此操作',
                    404 => '页面不存在或资源已被移除',
                    419 => '页面已过期，请刷新后重试',
                    429 => '操作过于频繁，请稍后再试',
                    default => $status >= 500 ? '服务器开小差了，请稍后再试' : '请求处理失败',
                };

                return response()->view('errors.error', [
                    'status' => $status,
                    'message' => $message,
                ], $status);
            }

            report($e);

            return response()->view('errors.error', [
                'status' => 500,
                'message' => '服务器开小差了，请稍后再试',
            ], 500);
        });
    })->create();

$app->singleton(ConsoleKernelContract::class, ConsoleKernel::class);

return $app;
