<?php

use App\Http\Controllers\Admin\ImportController as AdminImportController;
use App\Http\Middleware\RestrictAdminIp;
use App\Modules\Portal\Http\Controllers\AccountController as PortalAccountController;
use App\Modules\Portal\Http\Controllers\AnnouncementController as PortalAnnouncementController;
use App\Modules\Portal\Http\Controllers\AuthController as PortalAuthController;
use App\Modules\Portal\Http\Controllers\BudgetController as PortalBudgetController;
use App\Modules\Portal\Http\Controllers\CategoryController as PortalCategoryController;
use App\Modules\Portal\Http\Controllers\DashboardController as PortalDashboardController;
use App\Modules\Portal\Http\Controllers\DataRequestController as PortalDataRequestController;
use App\Modules\Portal\Http\Controllers\FamilyController as PortalFamilyController;
use App\Modules\Portal\Http\Controllers\FeedbackController as PortalFeedbackController;
use App\Modules\Portal\Http\Controllers\HelpController as PortalHelpController;
use App\Modules\Portal\Http\Controllers\MemberController as PortalMemberController;
use App\Modules\Portal\Http\Controllers\MessageController as PortalMessageController;
use App\Modules\Portal\Http\Controllers\ProfileController as PortalProfileController;
use App\Modules\Portal\Http\Controllers\ReportController as PortalReportController;
use App\Modules\Portal\Http\Controllers\TransactionController as PortalTransactionController;
use App\Modules\Portal\Http\Controllers\VoteController as PortalVoteController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// 家庭成员端（session guard: web）
Route::prefix('portal')->name('portal.')->middleware(\App\Http\Middleware\EnsureUserNotDisabled::class)->group(function () {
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

        Route::get('/messages', [PortalMessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/{message}', [PortalMessageController::class, 'show'])->name('messages.show');
        Route::post('/messages/{message}/read', [PortalMessageController::class, 'read'])->name('messages.read');

        Route::get('/votes', [PortalVoteController::class, 'index'])->name('votes.index');
        Route::get('/votes/create', [PortalVoteController::class, 'create'])->name('votes.create');
        Route::post('/votes', [PortalVoteController::class, 'store'])->name('votes.store');
        Route::get('/votes/{vote}', [PortalVoteController::class, 'show'])->whereNumber('vote')->name('votes.show');
        Route::post('/votes/{vote}/ballot', [PortalVoteController::class, 'ballot'])->whereNumber('vote')->name('votes.ballot');
        Route::post('/votes/{vote}/close', [PortalVoteController::class, 'close'])->whereNumber('vote')->name('votes.close');

        Route::get('/feedback', [PortalFeedbackController::class, 'index'])->name('feedback.index');
        Route::post('/feedback', [PortalFeedbackController::class, 'store'])->name('feedback.store');

        Route::get('/help', [PortalHelpController::class, 'index'])->name('help.index');
        Route::get('/help/{article}', [PortalHelpController::class, 'show'])->whereNumber('article')->name('help.show');

        Route::get('/data-requests', [PortalDataRequestController::class, 'index'])->name('data-requests.index');
        Route::post('/data-requests', [PortalDataRequestController::class, 'store'])->name('data-requests.store');
        Route::get('/data-requests/{dataRequest}/download', [PortalDataRequestController::class, 'download'])
            ->whereNumber('dataRequest')
            ->name('data-requests.download');

        Route::prefix('/families/{family}')->middleware(\App\Http\Middleware\EnsureFamilyEnabled::class)->group(function () {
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

// 平台运营端文件下载（导入模板与错误报告，guard: admin）
Route::prefix('admin/imports')->name('admin.imports.')->middleware(['auth:admin', RestrictAdminIp::class])->group(function () {
    Route::get('/template', [AdminImportController::class, 'template'])->name('template');
    Route::get('/error-report/{file}', [AdminImportController::class, 'errorReport'])
        ->where('file', '[A-Za-z0-9_\-]+\.csv')
        ->name('error-report');
});

// 平台运营端由 Filament 面板提供（AdminPanelProvider，路径 /admin，guard: admin）
