<?php

namespace App\Modules\Family\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Http\Requests\CreateInviteRequest;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\FamilyService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class InviteController extends Controller
{
    public function store(CreateInviteRequest $request, Family $family): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('createInvite', $family);

        $data = $request->validated();
        $invite = FamilyService::createInvite(
            $family,
            $user,
            $data['role'],
            isset($data['expires_in_days']) ? (int) $data['expires_in_days'] : null,
            $request->ip(),
        );

        return ApiResponse::success($invite, 'ok', 201);
    }
}
