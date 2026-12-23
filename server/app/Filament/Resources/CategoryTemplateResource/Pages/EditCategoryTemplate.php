<?php

namespace App\Filament\Resources\CategoryTemplateResource\Pages;

use App\Filament\Resources\CategoryTemplateResource;
use App\Modules\Ledger\Models\CategoryTemplate;
use App\Support\AdminPermissions;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditCategoryTemplate extends EditRecord
{
    protected static string $resource = CategoryTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('删除')
                ->requiresConfirmation()
                ->modalHeading('删除分类模板')
                ->modalDescription('删除后模板将从模板列表移除，不影响已有家庭分类，确认删除？')
                ->visible(fn (CategoryTemplate $record): bool => CategoryTemplateResource::canDelete($record))
                ->using(function (CategoryTemplate $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);
                    $record->delete();
                }),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);

        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return '分类模板已更新';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
