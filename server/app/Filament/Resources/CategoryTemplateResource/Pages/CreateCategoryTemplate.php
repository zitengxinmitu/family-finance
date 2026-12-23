<?php

namespace App\Filament\Resources\CategoryTemplateResource\Pages;

use App\Filament\Resources\CategoryTemplateResource;
use App\Support\AdminPermissions;
use Filament\Resources\Pages\CreateRecord;

class CreateCategoryTemplate extends CreateRecord
{
    protected static string $resource = CategoryTemplateResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);

        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return '分类模板已创建';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
