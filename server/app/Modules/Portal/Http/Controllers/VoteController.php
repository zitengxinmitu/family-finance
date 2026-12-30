<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Portal\Http\Requests\BallotVoteRequest;
use App\Modules\Portal\Http\Requests\StoreVoteRequest;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Services\VoteService;
use App\Support\FamilyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class VoteController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::guard('web')->user();
        $family = $this->currentFamily($request, $user);

        $status = $request->query('status');
        if (! in_array($status, Vote::STATUSES, true)) {
            $status = null;
        }

        $page = max(1, (int) $request->query('page', 1));
        $pageSize = 10;
        $result = VoteService::paginate($family, $user, $status, $page, $pageSize);

        $votes = new LengthAwarePaginator(
            $result['list'],
            $result['pagination']['total'],
            $pageSize,
            $page,
            [
                'path' => route('portal.votes.index'),
                'query' => array_filter($request->query(), fn ($value) => $value !== null && $value !== ''),
            ],
        );

        return view('portal.votes.index', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'status' => $status,
            'votes' => $votes,
            'canCreate' => FamilyAccess::isAdminOrOwner((int) $user->id, $family),
        ]);
    }

    public function create(Request $request): View
    {
        $user = Auth::guard('web')->user();
        $family = $this->currentFamily($request, $user);

        if (! FamilyAccess::isAdminOrOwner((int) $user->id, $family)) {
            abort(response()->view('errors.error', [
                'status' => 403,
                'message' => '仅家庭管理员可发起投票',
            ], 403));
        }

        return view('portal.votes.create', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
        ]);
    }

    public function store(StoreVoteRequest $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $family = $this->currentFamily($request, $user);

        if (! FamilyAccess::isAdminOrOwner((int) $user->id, $family)) {
            abort(response()->view('errors.error', [
                'status' => 403,
                'message' => '仅家庭管理员可发起投票',
            ], 403));
        }

        $data = $request->validated();
        $vote = VoteService::create($family, $user, $data);

        return redirect()
            ->route('portal.votes.show', ['vote' => $vote->id])
            ->with('success', '投票已发起');
    }

    public function show(Request $request, Vote $vote): View
    {
        $user = Auth::guard('web')->user();
        $family = $this->voteFamilyOrFail($user, $vote);

        $request->session()->put('portal_family_id', (int) $family->id);

        return view('portal.votes.show', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'vote' => VoteService::detail($vote, $user),
        ]);
    }

    public function ballot(BallotVoteRequest $request, Vote $vote): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $this->voteFamilyOrFail($user, $vote);

        if (VoteService::isClosed($vote)) {
            return redirect()
                ->route('portal.votes.show', ['vote' => $vote->id])
                ->with('error', '投票已结束，无法投票或改票');
        }

        $optionId = (int) $request->validated('option_id');
        $updated = VoteService::ballot($vote, $user, $optionId);
        $option = $updated->options->firstWhere('id', $optionId);

        return redirect()
            ->route('portal.votes.show', ['vote' => $vote->id])
            ->with('success', '已投给选项「'.($option?->label ?? '所选选项').'」');
    }

    public function close(Request $request, Vote $vote): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $this->voteFamilyOrFail($user, $vote);

        $canClose = ($vote->created_by !== null && (int) $vote->created_by === (int) $user->id)
            || FamilyAccess::isAdmin((int) $user->id, $vote->family_id);

        if (! $canClose) {
            abort(response()->view('errors.error', [
                'status' => 403,
                'message' => '仅投票发起人或家庭管理员可结束投票',
            ], 403));
        }

        if (VoteService::isClosed($vote)) {
            return redirect()
                ->route('portal.votes.show', ['vote' => $vote->id])
                ->with('error', '投票已结束');
        }

        VoteService::close($vote, $user);

        return redirect()
            ->route('portal.votes.show', ['vote' => $vote->id])
            ->with('success', '投票已结束');
    }

    private function currentFamily(Request $request, User $user): Family
    {
        $memberships = FamilyMember::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();

        if ($memberships->isEmpty()) {
            abort(404);
        }

        $preferred = (int) $request->session()->get('portal_family_id', 0);
        $membership = $memberships->firstWhere('family_id', $preferred) ?? $memberships->first();
        $family = Family::query()->find((int) $membership->family_id);

        if ($family === null) {
            abort(404);
        }

        if ($family->disabled_at !== null) {
            abort(403);
        }

        $request->session()->put('portal_family_id', (int) $family->id);

        return $family;
    }

    private function voteFamilyOrFail(User $user, Vote $vote): Family
    {
        if (! FamilyAccess::isMember((int) $user->id, $vote->family_id)) {
            abort(404);
        }

        $family = $vote->family;
        if ($family === null || $family->disabled_at !== null) {
            abort(404);
        }

        return $family;
    }
}
