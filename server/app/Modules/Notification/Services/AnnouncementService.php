<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Models\AnnouncementRead;
use App\Support\DateHelper;
use App\Support\FamilyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class AnnouncementService
{
    private static ?HtmlSanitizer $sanitizer = null;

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
            ->whereHas('family', fn (Builder $query) => $query->whereNull('disabled_at'))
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

        return FamilyAccess::isMember((int) $user->id, (int) $announcement->family_id)
            && ! Family::query()->whereKey((int) $announcement->family_id)->whereNotNull('disabled_at')->exists();
    }

    /**
     * 记录登录用户已读公告；重复打开只保留首次记录，不更新 read_at。
     */
    public static function markRead(Announcement $announcement, User $user): void
    {
        $now = now();

        AnnouncementRead::query()->insertOrIgnore([
            'announcement_id' => (int) $announcement->id,
            'user_id' => (int) $user->id,
            'read_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function isReadBy(Announcement $announcement, User $user): bool
    {
        return AnnouncementRead::query()
            ->where('announcement_id', (int) $announcement->id)
            ->where('user_id', (int) $user->id)
            ->exists();
    }

    /**
     * 当前用户指定公告集合中已读的公告 ID 列表。
     *
     * @param  array<int, int|string>  $announcementIds
     * @return array<int, int>
     */
    public static function readIdsForUser(User $user, array $announcementIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $announcementIds)));

        if ($ids === []) {
            return [];
        }

        return AnnouncementRead::query()
            ->where('user_id', (int) $user->id)
            ->whereIn('announcement_id', $ids)
            ->pluck('announcement_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function readCount(Announcement $announcement): int
    {
        if (array_key_exists('read_count', $announcement->getAttributes())) {
            return (int) $announcement->getAttributes()['read_count'];
        }

        if ($announcement->relationLoaded('reads')) {
            return $announcement->reads->count();
        }

        return $announcement->reads()->count();
    }

    /**
     * 公告目标受众数量：全员公告为未停用用户数，家庭公告为该家庭成员数。
     */
    public static function audienceCount(Announcement $announcement): int
    {
        if ($announcement->family_id === null) {
            return User::query()->whereNull('disabled_at')->count();
        }

        return FamilyMember::query()
            ->where('family_id', (int) $announcement->family_id)
            ->distinct()
            ->count('user_id');
    }

    public static function readRateLabel(Announcement $announcement): string
    {
        $audience = self::audienceCount($announcement);

        if ($audience <= 0) {
            return '0%';
        }

        $rate = min(100, round(self::readCount($announcement) / $audience * 100, 1));
        $formatted = rtrim(rtrim(number_format($rate, 1, '.', ''), '0'), '.');

        return $formatted.'%';
    }

    /**
     * 清洗富文本 HTML，仅保留安全标签、链接协议与属性，防止门户/接口 XSS。
     */
    public static function sanitizeHtml(?string $content): string
    {
        if ($content === null || trim($content) === '') {
            return '';
        }

        return self::sanitizer()->sanitize($content);
    }

    /**
     * 提取纯文本摘要，用于门户列表/看板等不适合直接渲染 HTML 的场景。
     */
    public static function plainText(?string $content): string
    {
        if ($content === null || trim($content) === '') {
            return '';
        }

        $text = preg_replace('/<(br\s*\/?|\/p|\/div|\/li|\/h[1-6]|\/blockquote)>/i', "\n", $content) ?? $content;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\n\s*/u', "\n", $text) ?? $text;

        return trim($text);
    }

    public static function excerpt(?string $content, int $limit = 90): string
    {
        return Str::limit(self::plainText($content), $limit);
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer === null) {
            $config = (new HtmlSanitizerConfig())
                ->allowSafeElements()
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowRelativeLinks()
                ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow');

            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer;
    }

    public static function present(Announcement $announcement, bool $isRead = false): array
    {
        $announcement->loadMissing('family');

        return [
            'id' => (int) $announcement->id,
            'family_id' => $announcement->family_id !== null ? (int) $announcement->family_id : null,
            'family_name' => $announcement->family?->name,
            'title' => $announcement->title,
            'content' => self::sanitizeHtml($announcement->content),
            'status' => $announcement->status,
            'published_at' => DateHelper::iso($announcement->published_at),
            'is_read' => $isRead,
            'created_at' => DateHelper::iso($announcement->created_at),
            'updated_at' => DateHelper::iso($announcement->updated_at),
        ];
    }
}
