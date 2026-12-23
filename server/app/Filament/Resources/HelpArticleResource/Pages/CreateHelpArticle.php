<?php

namespace App\Filament\Resources\HelpArticleResource\Pages;

use App\Filament\Resources\HelpArticleResource;
use App\Modules\Notification\Services\HelpArticleService;
use App\Support\AdminPermissions;
use Filament\Resources\Pages\CreateRecord;

class CreateHelpArticle extends CreateRecord
{
    protected static string $resource = HelpArticleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_HELP_ARTICLES);

        return self::normalizeData($data);
    }

    /**
     * 统一处理富文本清洗与发布状态/发布时间。
     */
    public static function normalizeData(array $data): array
    {
        $data['content'] = HelpArticleService::sanitizeHtml($data['content'] ?? null);
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $published = (bool) ($data['is_published'] ?? false);
        $data['is_published'] = $published;

        if ($published) {
            if (empty($data['published_at'])) {
                $data['published_at'] = now();
            }
        } else {
            $data['published_at'] = null;
        }

        return $data;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return '帮助文章已创建';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
