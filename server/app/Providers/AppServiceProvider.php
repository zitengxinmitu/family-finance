<?php

namespace App\Providers;

use App\Console\Commands\CreateAdminCommand;
use App\Models\Admin;
use App\Modules\Admin\Services\AdminLoginLogService;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Policies\FamilyPolicy;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Policies\TransactionPolicy;
use App\Modules\Notification\Services\MessageService;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Policies\VotePolicy;
use App\Support\FamilyAccess;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Laravel 11 的 Kernel::shouldDiscoverCommands() 仅对框架默认 Kernel 返回 true，
        // 自定义 Console Kernel 子类不会加载 withCommands() 注入的路径；显式注册命令确保可用。
        ConsoleApplication::starting(function (ConsoleApplication $artisan) {
            $artisan->resolveCommands([CreateAdminCommand::class]);
        });

        Gate::policy(Family::class, FamilyPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);
        Gate::policy(Vote::class, VotePolicy::class);

        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard !== 'admin' || ! ($event->user instanceof Admin)) {
                return;
            }

            $admin = $event->user;
            $panel = Filament::getPanel('admin');

            if (! $admin->canAccessPanel($panel)) {
                return;
            }

            AdminLoginLogService::recordLogin($admin, request());
        });

        RateLimiter::for('portal-login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('portal-register', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        View::composer('layouts.portal', function ($view) {
            $user = Auth::guard('web')->user();
            $families = $user !== null ? FamilyService::familiesOf($user) : [];

            $routeFamily = request()->route('family');
            $currentFamily = $routeFamily instanceof Family ? $routeFamily : null;

            if ($currentFamily === null && $user !== null) {
                $preferred = (int) request()->session()->get('portal_family_id', 0);
                if ($preferred > 0 && FamilyAccess::isMember((int) $user->id, $preferred)) {
                    $candidate = Family::query()->find($preferred);
                    if ($candidate !== null && $candidate->disabled_at === null) {
                        $currentFamily = $candidate;
                    }
                }
            }

            $role = ($user !== null && $currentFamily !== null)
                ? FamilyAccess::role((int) $user->id, $currentFamily)
                : null;

            $view->with([
                'portalFamilies' => $families,
                'portalFamily' => $currentFamily,
                'portalRole' => $role,
                'portalUnreadMessages' => $user !== null ? MessageService::unreadCount($user) : 0,
            ]);
        });
    }
}
