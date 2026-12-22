<?php

namespace App\Providers;

use App\Modules\Family\Models\Family;
use App\Modules\Family\Policies\FamilyPolicy;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Policies\TransactionPolicy;
use App\Support\FamilyAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        Gate::policy(Family::class, FamilyPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);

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

            $role = ($user !== null && $currentFamily !== null)
                ? FamilyAccess::role((int) $user->id, $currentFamily)
                : null;

            $view->with([
                'portalFamilies' => $families,
                'portalFamily' => $currentFamily,
                'portalRole' => $role,
            ]);
        });
    }
}
