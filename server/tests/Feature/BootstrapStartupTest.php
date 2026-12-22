<?php

namespace Tests\Feature;

use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use ReflectionProperty;
use Tests\TestCase;

class BootstrapStartupTest extends TestCase
{
    /**
     * 不实际发请求，验证在 config 服务尚未绑定的启动阶段也能解析 HTTP Kernel。
     */
    public function test_http_kernel_can_be_resolved_from_bootstrap_before_config_is_bound(): void
    {
        $originalApp = $this->app;
        TrustProxies::flushState();

        try {
            $freshApp = require base_path('bootstrap/app.php');

            $this->assertNotSame($originalApp, $freshApp);
            $this->assertFalse($freshApp->bound('config'));

            $kernel = $freshApp->make(HttpKernelContract::class);

            $this->assertInstanceOf(HttpKernel::class, $kernel);
            $this->assertFalse($freshApp->bound('config'));
        } finally {
            Application::setInstance($originalApp);
            TrustProxies::flushState();
        }
    }

    public function test_trusted_proxies_env_is_parsed_as_trimmed_array_during_kernel_resolution(): void
    {
        $previous = [
            'has_env' => array_key_exists('TRUSTED_PROXIES', $_ENV),
            'env' => $_ENV['TRUSTED_PROXIES'] ?? null,
            'has_server' => array_key_exists('TRUSTED_PROXIES', $_SERVER),
            'server' => $_SERVER['TRUSTED_PROXIES'] ?? null,
            'putenv' => getenv('TRUSTED_PROXIES'),
        ];

        $value = ' 10.0.0.1 , 10.0.0.2 ';
        $_ENV['TRUSTED_PROXIES'] = $value;
        $_SERVER['TRUSTED_PROXIES'] = $value;
        putenv('TRUSTED_PROXIES='.$value);

        $originalApp = $this->app;
        TrustProxies::flushState();

        try {
            $freshApp = require base_path('bootstrap/app.php');
            $freshApp->make(HttpKernelContract::class);

            $property = new ReflectionProperty(TrustProxies::class, 'alwaysTrustProxies');
            $property->setAccessible(true);

            $this->assertSame(['10.0.0.1', '10.0.0.2'], $property->getValue());
        } finally {
            if ($previous['has_env']) {
                $_ENV['TRUSTED_PROXIES'] = $previous['env'];
            } else {
                unset($_ENV['TRUSTED_PROXIES']);
            }

            if ($previous['has_server']) {
                $_SERVER['TRUSTED_PROXIES'] = $previous['server'];
            } else {
                unset($_SERVER['TRUSTED_PROXIES']);
            }

            putenv($previous['putenv'] === false ? 'TRUSTED_PROXIES' : 'TRUSTED_PROXIES='.$previous['putenv']);

            Application::setInstance($originalApp);
            TrustProxies::flushState();
        }
    }
}
