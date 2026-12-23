<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Models\Family;
use App\Modules\Notification\Http\Requests\AnnouncementIndexRequest;
use App\Modules\Notification\Http\Requests\AnnouncementShowRequest;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Services\AnnouncementService;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AnnouncementController extends Controller
{
    public function index(AnnouncementIndexRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $family = Family::query()->findOrFail((int) $data['family_id']);

        FamilyAccess::memberOrFail((int) $user->id, $family);
        Gate::authorize('view', $family);

        $items = AnnouncementService::forFamily((int) $family->id)
            ->map(fn (Announcement $announcement) => AnnouncementService::present($announcement))
            ->values()
            ->all();

        return ApiResponse::success($items);
    }

    public function show(AnnouncementShowRequest $request, Announcement $announcement): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (isset($data['family_id'])) {
            $family = Family::query()->findOrFail((int) $data['family_id']);
            FamilyAccess::memberOrFail((int) $user->id, $family);
            Gate::authorize('view', $family);

            $visible = AnnouncementService::findVisibleForFamily((int) $announcement->id, (int) $family->id);
        } else {
            $visible = AnnouncementService::isVisibleToUser($announcement, $user) ? $announcement : null;
        }

        if ($visible === null) {
            throw new BusinessException(ApiResponse::CODE_NOT_FOUND, '公告不存在', 404);
        }

        return ApiResponse::success(AnnouncementService::present($visible));
    }
}
