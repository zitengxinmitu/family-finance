<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Modules\Admin\Http\Requests\StoreAnnouncementRequest;
use App\Modules\Admin\Http\Requests\UpdateAnnouncementRequest;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Notification\Models\Announcement;
use App\Support\DateHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        $statusRaw = (string) $request->query('status', '');
        $status = array_key_exists($statusRaw, Announcement::STATUSES) ? $statusRaw : null;

        $scopeRaw = (string) $request->query('scope', '');
        $scope = in_array($scopeRaw, ['all', 'global', 'family'], true) ? $scopeRaw : null;
        if ($scope === 'all') {
            $scope = null;
        }

        $familyIdRaw = (string) $request->query('family_id', '');
        $familyId = ctype_digit($familyIdRaw) ? (int) $familyIdRaw : null;

        $keyword = trim((string) $request->query('q', $request->query('keyword', '')));
        if (mb_strlen($keyword) > 100) {
            $keyword = mb_substr($keyword, 0, 100);
        }

        $query = Announcement::query()
            ->with(['admin', 'family'])
            ->orderByDesc('id');

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($scope === 'global') {
            $query->whereNull('family_id');
        } elseif ($scope === 'family') {
            $query->whereNotNull('family_id');
        }

        if ($familyId !== null) {
            $query->where('family_id', $familyId);
        }

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('content', 'like', '%'.$keyword.'%');
            });
        }

        $announcements = $query->paginate(20)->withQueryString();

        return view('admin.announcements.index', [
            'announcements' => $announcements,
            'filters' => [
                'status' => $status,
                'scope' => $scope,
                'family_id' => $familyId,
                'q' => $keyword,
            ],
            'families' => Family::query()->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('admin.announcements.form', [
            'announcement' => null,
            'families' => Family::query()->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function store(StoreAnnouncementRequest $request): RedirectResponse
    {
        $admin = $this->admin();
        $data = $request->validated();

        $announcement = Announcement::create([
            'family_id' => $data['family_id'] ?? null,
            'title' => $data['title'],
            'content' => $data['content'],
            'status' => Announcement::STATUS_DRAFT,
            'published_at' => null,
            'admin_id' => (int) $admin->id,
        ]);

        AuditLogService::recordAdmin(
            $admin,
            'announcement.create',
            'announcement',
            (int) $announcement->id,
            [
                'title' => $announcement->title,
                'family_id' => $announcement->family_id,
                'status' => $announcement->status,
            ],
            $announcement->family_id,
            $request->ip(),
        );

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', '公告已创建');
    }

    public function edit(Announcement $announcement): View
    {
        return view('admin.announcements.form', [
            'announcement' => $announcement,
            'families' => Family::query()->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function update(UpdateAnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        $admin = $this->admin();
        $data = $request->validated();

        $before = [
            'title' => $announcement->title,
            'family_id' => $announcement->family_id,
        ];

        $announcement->update([
            'family_id' => $data['family_id'] ?? null,
            'title' => $data['title'],
            'content' => $data['content'],
        ]);

        AuditLogService::recordAdmin(
            $admin,
            'announcement.update',
            'announcement',
            (int) $announcement->id,
            [
                'before' => $before,
                'after' => [
                    'title' => $announcement->title,
                    'family_id' => $announcement->family_id,
                ],
            ],
            $announcement->family_id,
            $request->ip(),
        );

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', '公告已更新');
    }

    public function publish(Request $request, Announcement $announcement): RedirectResponse
    {
        $admin = $this->admin();
        $announcement->status = Announcement::STATUS_PUBLISHED;
        $announcement->published_at = now();
        $announcement->save();

        AuditLogService::recordAdmin(
            $admin,
            'announcement.publish',
            'announcement',
            (int) $announcement->id,
            [
                'title' => $announcement->title,
                'family_id' => $announcement->family_id,
                'status' => $announcement->status,
                'published_at' => DateHelper::iso($announcement->published_at),
            ],
            $announcement->family_id,
            $request->ip(),
        );

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', '公告已发布');
    }

    public function unpublish(Request $request, Announcement $announcement): RedirectResponse
    {
        $admin = $this->admin();
        $announcement->status = Announcement::STATUS_DRAFT;
        $announcement->published_at = null;
        $announcement->save();

        AuditLogService::recordAdmin(
            $admin,
            'announcement.unpublish',
            'announcement',
            (int) $announcement->id,
            [
                'title' => $announcement->title,
                'family_id' => $announcement->family_id,
                'status' => $announcement->status,
            ],
            $announcement->family_id,
            $request->ip(),
        );

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', '公告已下架');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $admin = $this->admin();
        $announcementId = (int) $announcement->id;
        $familyId = $announcement->family_id;
        $snapshot = [
            'title' => $announcement->title,
            'family_id' => $announcement->family_id,
            'status' => $announcement->status,
        ];

        $announcement->delete();

        AuditLogService::recordAdmin(
            $admin,
            'announcement.delete',
            'announcement',
            $announcementId,
            $snapshot,
            $familyId,
            $request->ip(),
        );

        return redirect()
            ->route('admin.announcements.index')
            ->with('success', '公告已删除');
    }

    private function admin(): Admin
    {
        /** @var Admin $admin */
        $admin = Auth::guard('admin')->user();

        return $admin;
    }
}
