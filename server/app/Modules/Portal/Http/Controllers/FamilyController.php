<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Http\Requests\JoinFamilyRequest;
use App\Modules\Family\Http\Requests\StoreFamilyRequest;
use App\Modules\Family\Services\FamilyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FamilyController extends Controller
{
    public function store(StoreFamilyRequest $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $family = FamilyService::createFamily($user, (string) $request->validated('name'));

        $request->session()->put('portal_family_id', (int) $family['id']);

        return redirect()
            ->route('portal.families.dashboard', ['family' => $family['id']])
            ->with('success', '家庭创建成功');
    }

    public function join(JoinFamilyRequest $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $result = FamilyService::joinFamily($user, (string) $request->validated('invite_code'));

        $request->session()->put('portal_family_id', (int) $result['family']['id']);

        return redirect()
            ->route('portal.families.dashboard', ['family' => $result['family']['id']])
            ->with('success', '已加入家庭：'.$result['family']['name']);
    }
}
