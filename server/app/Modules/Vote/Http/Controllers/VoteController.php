<?php

namespace App\Modules\Vote\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vote\Http\Requests\BallotRequest;
use App\Modules\Vote\Http\Requests\CloseVoteRequest;
use App\Modules\Vote\Http\Requests\CreateVoteRequest;
use App\Modules\Vote\Http\Requests\IndexVoteRequest;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Services\VoteService;
use App\Support\ApiResponse;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VoteController extends Controller
{
    public function index(IndexVoteRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = VoteService::resolveFamily($user, $data['family_id'] ?? null);

        Gate::authorize('viewAny', [Vote::class, $family]);

        $result = VoteService::paginate(
            $family,
            $user,
            $data['status'] ?? null,
            (int) ($data['page'] ?? 1),
            (int) ($data['page_size'] ?? 20),
        );

        return ApiResponse::success($result);
    }

    public function store(CreateVoteRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = VoteService::resolveFamily($user, $data['family_id'] ?? null);

        Gate::authorize('create', [Vote::class, $family]);

        $vote = VoteService::create($family, $user, $data);

        return ApiResponse::success(['vote' => VoteService::detail($vote, $user)], 'ok', 201);
    }

    public function show(Request $request, Vote $vote): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $vote->family_id);
        Gate::authorize('view', $vote);

        return ApiResponse::success(['vote' => VoteService::detail($vote, $user)]);
    }

    public function ballot(BallotRequest $request, Vote $vote): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $vote->family_id);
        Gate::authorize('ballot', $vote);

        $updated = VoteService::ballot($vote, $user, (string) $request->validated('choice'));

        return ApiResponse::success(['vote' => VoteService::detail($updated, $user)]);
    }

    public function close(CloseVoteRequest $request, Vote $vote): JsonResponse
    {
        $user = $request->user();
        FamilyAccess::memberOrFail((int) $user->id, $vote->family_id);
        Gate::authorize('close', $vote);

        $closed = VoteService::close($vote, $user);

        return ApiResponse::success(['vote' => VoteService::detail($closed, $user)]);
    }
}
