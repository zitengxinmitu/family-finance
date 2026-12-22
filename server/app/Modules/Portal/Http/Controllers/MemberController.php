<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Family\Http\Requests\CreateInviteRequest;
use App\Modules\Family\Http\Requests\TransferFamilyRequest;
use App\Modules\Family\Http\Requests\UpdateMemberRequest;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyInvite;
use App\Modules\Family\Services\FamilyService;
use App\Support\FamilyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function index(Family $family): View
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('viewMembers', $family);

        $isAdmin = Gate::forUser($user)->allows('createInvite', $family);
        $members = FamilyService::members($family);

        $emails = User::query()
            ->whereIn('id', collect($members)->pluck('user_id')->all())
            ->pluck('email', 'id')
            ->all();

        $invites = [];
        if ($isAdmin) {
            $invites = FamilyInvite::query()
                ->where('family_id', $family->id)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(fn (FamilyInvite $invite) => FamilyService::presentInvite($invite))
                ->all();
        }

        return view('portal.members.index', [
            'family' => $family,
            'role' => FamilyAccess::role((int) $user->id, $family),
            'members' => $members,
            'emails' => $emails,
            'invites' => $invites,
            'isAdmin' => $isAdmin,
            'isOwner' => FamilyAccess::isOwner((int) $user->id, $family),
        ]);
    }

    public function storeInvite(CreateInviteRequest $request, Family $family): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('createInvite', $family);

        $data = $request->validated();
        $invite = FamilyService::createInvite(
            $family,
            $user,
            $data['role'],
            isset($data['expires_in_days']) ? (int) $data['expires_in_days'] : null,
        );

        return redirect()
            ->route('portal.members.index', ['family' => $family])
            ->with('success', '邀请码已生成')
            ->with('invite', $invite);
    }

    public function update(UpdateMemberRequest $request, Family $family, int $userId): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('updateMemberRole', $family);

        FamilyService::updateMemberRole($family, $userId, (string) $request->validated('role'));

        return redirect()
            ->route('portal.members.index', ['family' => $family])
            ->with('success', '成员角色已更新');
    }

    public function destroy(Request $request, Family $family, int $userId): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('removeMember', $family);

        FamilyService::removeMember($family, $userId);

        return redirect()
            ->route('portal.members.index', ['family' => $family])
            ->with('success', '成员已移除');
    }

    public function transfer(TransferFamilyRequest $request, Family $family): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('transfer', $family);

        $data = $request->validated();

        FamilyService::transferOwnership(
            $family,
            $user,
            (int) $data['user_id'],
            $request->ip(),
        );

        return redirect()
            ->route('portal.members.index', ['family' => $family])
            ->with('success', '家庭创建者已转让');
    }
}
