<?php

namespace App\Modules\Notification\Services;

use App\Modules\Notification\Models\HelpArticle;
use Illuminate\Database\Eloquent\Builder;

class HelpArticleService
{
    /**
     * 门户可见的已发布帮助文章（按排序值升序）。
     */
    public static function publishedQuery(): Builder
    {
        return HelpArticle::query()
            ->published()
            ->orderBy('sort')
            ->orderBy('id');
    }

    /**
     * 已发布文章的分类列表（去重）。
     *
     * @return array<int, string>
     */
    public static function categories(): array
    {
        return self::publishedQuery()
            ->pluck('category')
            ->filter(fn ($category): bool => trim((string) $category) !== '')
            ->unique()
            ->values()
            ->all();
    }

    public static function sanitizeHtml(?string $content): string
    {
        return AnnouncementService::sanitizeHtml($content);
    }

    public static function excerpt(?string $content, int $limit = 90): string
    {
        return AnnouncementService::excerpt($content, $limit);
    }
}
