<?php

namespace App\Modules\Notification\Services;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Notification\Models\Announcement;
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

    public static function present(Announcement $announcement): array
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
            'created_at' => DateHelper::iso($announcement->created_at),
            'updated_at' => DateHelper::iso($announcement->updated_at),
        ];
    }
}
