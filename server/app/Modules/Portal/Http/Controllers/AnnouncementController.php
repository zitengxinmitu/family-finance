<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Services\AnnouncementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::guard('web')->user();

        $announcements = AnnouncementService::visibleForUser($user)
            ->with('family')
            ->paginate(15)
            ->withQueryString();

        return view('portal.announcements.index', [
            'announcements' => $announcements,
        ]);
    }

    public function show(Request $request, Announcement $announcement): View
    {
        $user = Auth::guard('web')->user();

        if (! AnnouncementService::isVisibleToUser($announcement, $user)) {
            abort(404);
        }

        // 仅新增已读记录，不改变公告可见范围与展示逻辑。
        AnnouncementService::markRead($announcement, $user);

        $announcement->load('family');

        return view('portal.announcements.show', [
            'announcement' => $announcement,
        ]);
    }
}
