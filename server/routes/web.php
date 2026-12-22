<?php

use App\Modules\Admin\Http\Controllers\AnnouncementController as AdminAnnouncementController;
use App\Modules\Admin\Http\Controllers\AuditLogController as AdminAuditLogController;
use App\Modules\Admin\Http\Controllers\AuthController as AdminAuthController;
use App\Modules\Admin\Http\Controllers\DashboardController as AdminDashboardController;
use App\Modules\Admin\Http\Controllers\FamilyController as AdminFamilyController;
use App\Modules\Admin\Http\Controllers\UserController as AdminUserController;
use App\Modules\Portal\Http\Controllers\AccountController as PortalAccountController;
use App\Modules\Portal\Http\Controllers\AnnouncementController as PortalAnnouncementController;
use App\Modules\Portal\Http\Controllers\AuthController as PortalAuthController;
use App\Modules\Portal\Http\Controllers\BudgetController as PortalBudgetController;
use App\Modules\Portal\Http\Controllers\CategoryController as PortalCategoryController;
use App\Modules\Portal\Http\Controllers\DashboardController as PortalDashboardController;
use App\Modules\Portal\Http\Controllers\FamilyController as PortalFamilyController;
use App\Modules\Portal\Http\Controllers\MemberController as PortalMemberController;
use App\Modules\Portal\Http\Controllers\ProfileController as PortalProfileController;
use App\Modules\Portal\Http\Controllers\ReportController as PortalReportController;
use App\Modules\Portal\Http\Controllers\TransactionController as PortalTransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// 家庭成员端（session guard: web）
Route::prefix('portal')->name('portal.')->group(function () {
    Route::middleware('throttle:portal-login')->group(function () {
        Route::post('/login', [PortalAuthController::class, 'login'])->name('login.submit');
        Route::post('/register', [PortalAuthController::class, 'register'])->middleware('throttle:portal-register')->name('register.submit');
    });

    Route::get('/login', [PortalAuthController::class, 'showLogin'])->name('login');
    Route::get('/register', [PortalAuthController::class, 'showRegister'])->name('register');

    Route::middleware('auth:web')->group(function () {
        Route::post('/logout', [PortalAuthController::class, 'logout'])->name('logout');

        Route::get('/', [PortalDashboardController::class, 'index'])->name('dashboard');

        Route::post('/families', [PortalFamilyController::class, 'store'])->name('families.store');
        Route::post('/families/join', [PortalFamilyController::class, 'join'])->name('families.join');

        Route::get('/profile', [PortalProfileController::class, 'edit'])->name('profile');
        Route::put('/profile', [PortalProfileController::class, 'update'])->name('profile.update');
        Route::put('/password', [PortalProfileController::class, 'updatePassword'])->name('password.update');

        Route::get('/announcements', [PortalAnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/announcements/{announcement}', [PortalAnnouncementController::class, 'show'])->name('announcements.show');

        Route::prefix('/families/{family}')->group(function () {
            Route::get('/', [PortalDashboardController::class, 'show'])->name('families.dashboard');

            Route::get('/transactions', [PortalTransactionController::class, 'index'])->name('transactions.index');
            Route::get('/transactions/create', [PortalTransactionController::class, 'create'])->name('transactions.create');
            Route::post('/transactions', [PortalTransactionController::class, 'store'])->name('transactions.store');
            Route::get('/transactions/{transaction}/edit', [PortalTransactionController::class, 'edit'])->name('transactions.edit');
            Route::put('/transactions/{transaction}', [PortalTransactionController::class, 'update'])->name('transactions.update');
            Route::delete('/transactions/{transaction}', [PortalTransactionController::class, 'destroy'])->name('transactions.destroy');

            Route::get('/accounts', [PortalAccountController::class, 'index'])->name('accounts.index');
            Route::post('/accounts', [PortalAccountController::class, 'store'])->name('accounts.store');
            Route::put('/accounts/{account}', [PortalAccountController::class, 'update'])->name('accounts.update');
            Route::delete('/accounts/{account}', [PortalAccountController::class, 'destroy'])->name('accounts.destroy');

            Route::get('/categories', [PortalCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [PortalCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [PortalCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{category}', [PortalCategoryController::class, 'destroy'])->name('categories.destroy');

            Route::get('/budgets', [PortalBudgetController::class, 'index'])->name('budgets.index');
            Route::put('/budgets', [PortalBudgetController::class, 'update'])->name('budgets.update');
            Route::post('/budgets/copy', [PortalBudgetController::class, 'copy'])->name('budgets.copy');

            Route::get('/reports/monthly', [PortalReportController::class, 'monthly'])->name('reports.monthly');
            Route::get('/reports/budget-vs-actual', [PortalReportController::class, 'budgetVsActual'])->name('reports.budget-vs-actual');

            Route::get('/members', [PortalMemberController::class, 'index'])->name('members.index');
            Route::post('/invites', [PortalMemberController::class, 'storeInvite'])->name('invites.store');
            Route::patch('/members/{userId}', [PortalMemberController::class, 'update'])->whereNumber('userId')->name('members.update');
            Route::delete('/members/{userId}', [PortalMemberController::class, 'destroy'])->whereNumber('userId')->name('members.destroy');
            Route::post('/transfer', [PortalMemberController::class, 'transfer'])->name('transfer');
        });
    });
});

// 平台运营端（session guard: admin，只读）
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.submit');

    Route::middleware('auth:admin')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/families', [AdminFamilyController::class, 'index'])->name('families.index');
        Route::get('/families/{family}', [AdminFamilyController::class, 'show'])->name('families.show');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');

        Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/announcements/create', [AdminAnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('/announcements', [AdminAnnouncementController::class, 'store'])->name('announcements.store');
        Route::get('/announcements/{announcement}/edit', [AdminAnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::match(['put', 'patch'], '/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])->name('announcements.update');
        Route::match(['post', 'patch'], '/announcements/{announcement}/publish', [AdminAnnouncementController::class, 'publish'])->name('announcements.publish');
        Route::match(['post', 'patch'], '/announcements/{announcement}/unpublish', [AdminAnnouncementController::class, 'unpublish'])->name('announcements.unpublish');
        Route::delete('/announcements/{announcement}', [AdminAnnouncementController::class, 'destroy'])->name('announcements.destroy');

        Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])->name('audit-logs.index');
    });
});
