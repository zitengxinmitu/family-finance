<?php

namespace App\Providers;

use App\Modules\Family\Models\Family;
use App\Modules\Family\Policies\FamilyPolicy;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Policies\TransactionPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
    }
}
