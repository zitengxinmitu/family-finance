<?php

namespace App\Modules\Family\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Http\Requests\UpdateMemberRequest;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\FamilyService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MemberController extends Controller
{
    public function index(Request $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewMembers', $family);

        return ApiResponse::success(FamilyService::members($family));
    }

    public function update(UpdateMemberRequest $request, Family $family, int $userId): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('updateMemberRole', $family);

        $data = $request->validated();

        return ApiResponse::success(
            FamilyService::updateMemberRole($family, $userId, $data['role'], $user, $request->ip()),
        );
    }

    public function destroy(Request $request, Family $family, int $userId): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('removeMember', $family);

        FamilyService::removeMember($family, $userId, $user, $request->ip());

        return ApiResponse::success(null);
    }

    public function leave(Request $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('leave', $family);

        FamilyService::leaveFamily($family, $user, $request->ip());

        return ApiResponse::success(null);
    }
}
