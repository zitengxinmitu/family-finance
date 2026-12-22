<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Notification\Models\Announcement;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AnnouncementService
{
    public static function publishedVisibleToFamily(int $familyId): Builder
    {
        return Announcement::query()
            ->published()
            ->where(function (Builder $query) use ($familyId) {
                $query->whereNull('family_id')->orWhere('family_id', $familyId);
            });
    }

    /**
     * 指定家庭可见的已发布公告（全员公告 + 该家庭公告），按发布时间倒序。
     *
     * @return Collection<int, Announcement>
     */
    public static function forFamily(int $familyId, ?int $limit = null): Collection
    {
        $query = self::publishedVisibleToFamily($familyId)
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * 用户所属全部家庭可见的已发布公告。
     */
    public static function visibleForUser(User $user): Builder
    {
        $familyIds = FamilyMember::query()
            ->where('user_id', $user->id)
            ->pluck('family_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return Announcement::query()
            ->published()
            ->where(function (Builder $query) use ($familyIds) {
                $query->whereNull('family_id');

                if ($familyIds !== []) {
                    $query->orWhereIn('family_id', $familyIds);
                }
            })
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    public static function globalPublished(?int $limit = null): Collection
    {
        $query = Announcement::query()
            ->published()
            ->whereNull('family_id')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public static function findVisibleForFamily(int $announcementId, int $familyId): ?Announcement
    {
        return self::publishedVisibleToFamily($familyId)
            ->whereKey($announcementId)
            ->first();
    }

    public static function isVisibleToUser(Announcement $announcement, User $user): bool
    {
        if ($announcement->status !== Announcement::STATUS_PUBLISHED
            || $announcement->published_at === null
            || $announcement->published_at->greaterThan(now())) {
            return false;
        }

        if ($announcement->family_id === null) {
            return true;
        }

        return FamilyAccess::isMember((int) $user->id, (int) $announcement->family_id);
    }

    public static function present(Announcement $announcement): array
    {
        $announcement->loadMissing('family');

        return [
            'id' => (int) $announcement->id,
            'family_id' => $announcement->family_id !== null ? (int) $announcement->family_id : null,
            'family_name' => $announcement->family?->name,
            'title' => $announcement->title,
            'content' => $announcement->content,
            'status' => $announcement->status,
            'published_at' => DateHelper::iso($announcement->published_at),
            'created_at' => DateHelper::iso($announcement->created_at),
            'updated_at' => DateHelper::iso($announcement->updated_at),
        ];
    }
}
