<?php

namespace App\Modules\Family\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Http\Requests\JoinFamilyRequest;
use App\Modules\Family\Http\Requests\StoreFamilyRequest;
use App\Modules\Family\Http\Requests\TransferFamilyRequest;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\FamilyService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FamilyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(FamilyService::familiesOf($request->user()));
    }

    public function store(StoreFamilyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $family = FamilyService::createFamily($request->user(), $data['name']);

        return ApiResponse::success($family, 'ok', 201);
    }

    public function join(JoinFamilyRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(FamilyService::joinFamily($request->user(), $data['invite_code'], $request->ip()));
    }

    public function switchFamily(Request $request, Family $family): JsonResponse
    {
        return ApiResponse::success(FamilyService::switchFamily($request->user(), $family));
    }

    public function transfer(TransferFamilyRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('transfer', $family);

        $data = $request->validated();

        return ApiResponse::success(
            FamilyService::transferOwnership($family, $user, (int) $data['user_id'], $request->ip()),
        );
    }

    public function destroy(Request $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('dissolve', $family);

        FamilyService::dissolve($family, $user, $request->ip());

        return ApiResponse::success(null);
    }
}
