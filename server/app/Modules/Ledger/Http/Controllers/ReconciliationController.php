<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Http\Requests\ReconciliationRequest;
use App\Modules\Ledger\Services\TransactionService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ReconciliationController extends Controller
{
    public function store(ReconciliationRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('reconcile', $family);

        $result = TransactionService::reconcile(
            $family,
            $user,
            $request->validated(),
            $request->ip(),
        );

        return ApiResponse::success($result, 'ok', 201);
    }
}
