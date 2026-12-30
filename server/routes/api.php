<?php

use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Budget\Http\Controllers\BudgetController;
use App\Modules\Family\Http\Controllers\FamilyController;
use App\Modules\Family\Http\Controllers\InviteController;
use App\Modules\Family\Http\Controllers\MemberController;
use App\Modules\Ledger\Http\Controllers\AccountController;
use App\Modules\Ledger\Http\Controllers\CategoryController;
use App\Modules\Ledger\Http\Controllers\ReconciliationController;
use App\Modules\Ledger\Http\Controllers\TransactionController;
use App\Modules\Ledger\Http\Controllers\UploadController;
use App\Modules\Notification\Http\Controllers\AnnouncementController;
use App\Modules\Notification\Http\Controllers\MessageController;
use App\Modules\Report\Http\Controllers\ReportController;
use App\Modules\Vote\Http\Controllers\VoteController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return ApiResponse::success(['status' => 'ok']);
    });

    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'throttle:60,1', \App\Http\Middleware\EnsureApiUserNotDisabled::class])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/phone/bind', [AuthController::class, 'bindPhone']);

        // 家庭与成员
        Route::get('/families', [FamilyController::class, 'index']);
        Route::post('/families', [FamilyController::class, 'store']);
        Route::post('/families/join', [FamilyController::class, 'join']);
        Route::post('/families/{family}/switch', [FamilyController::class, 'switchFamily']);
        Route::delete('/families/{family}', [FamilyController::class, 'destroy']);
        Route::post('/families/{family}/invites', [InviteController::class, 'store']);
        Route::post('/families/{family}/transfer', [FamilyController::class, 'transfer']);
        Route::get('/families/{family}/members', [MemberController::class, 'index']);
        Route::delete('/families/{family}/members/me', [MemberController::class, 'leave']);
        Route::match(['put', 'patch'], '/families/{family}/members/{userId}', [MemberController::class, 'update'])
            ->whereNumber('userId');
        Route::delete('/families/{family}/members/{userId}', [MemberController::class, 'destroy'])
            ->whereNumber('userId');

        // 账户
        Route::get('/families/{family}/accounts', [AccountController::class, 'index']);
        Route::post('/families/{family}/accounts', [AccountController::class, 'store']);
        Route::get('/families/{family}/accounts/{account}', [AccountController::class, 'show']);
        Route::match(['put', 'patch'], '/families/{family}/accounts/{account}', [AccountController::class, 'update']);
        Route::delete('/families/{family}/accounts/{account}', [AccountController::class, 'destroy']);

        // 分类
        Route::get('/families/{family}/categories', [CategoryController::class, 'index']);
        Route::post('/families/{family}/categories', [CategoryController::class, 'store']);
        Route::get('/families/{family}/categories/{category}', [CategoryController::class, 'show']);
        Route::match(['put', 'patch'], '/families/{family}/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/families/{family}/categories/{category}', [CategoryController::class, 'destroy']);

        // 流水
        Route::get('/families/{family}/transactions', [TransactionController::class, 'index']);
        Route::post('/families/{family}/transactions', [TransactionController::class, 'store']);
        Route::get('/families/{family}/transactions/{transaction}', [TransactionController::class, 'show']);
        Route::match(['put', 'patch'], '/families/{family}/transactions/{transaction}', [TransactionController::class, 'update']);
        Route::delete('/families/{family}/transactions/{transaction}', [TransactionController::class, 'destroy']);

        // 对账
        Route::post('/families/{family}/reconciliations', [ReconciliationController::class, 'store']);

        // 预算
        Route::get('/budgets', [BudgetController::class, 'index']);
        Route::put('/budgets', [BudgetController::class, 'update']);
        Route::post('/budgets/copy', [BudgetController::class, 'copy']);

        // 报表
        Route::get('/reports/monthly', [ReportController::class, 'monthly']);
        Route::get('/reports/budget-vs-actual', [ReportController::class, 'budgetVsActual']);

        // 上传与附件下载
        Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/families/{family}/files/{file}', [UploadController::class, 'download']);

        // 系统公告
        Route::get('/announcements', [AnnouncementController::class, 'index']);
        Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show']);
        Route::post('/announcements/{announcement}/read', [AnnouncementController::class, 'markRead']);

        // 站内消息
        Route::get('/messages', [MessageController::class, 'index']);
        Route::post('/messages/{message}/read', [MessageController::class, 'markRead']);

        // 家庭投票
        Route::get('/votes', [VoteController::class, 'index']);
        Route::post('/votes', [VoteController::class, 'store']);
        Route::get('/votes/{vote}', [VoteController::class, 'show']);
        Route::post('/votes/{vote}/ballot', [VoteController::class, 'ballot']);
        Route::post('/votes/{vote}/close', [VoteController::class, 'close']);
    });
});
