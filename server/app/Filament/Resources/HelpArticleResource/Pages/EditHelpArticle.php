<?php

namespace App\Filament\Resources\HelpArticleResource\Pages;

use App\Filament\Resources\HelpArticleResource;
use App\Modules\Notification\Models\HelpArticle;
use App\Support\AdminPermissions;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditHelpArticle extends EditRecord
{
    protected static string $resource = HelpArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('删除')
                ->requiresConfirmation()
                ->modalHeading('删除帮助文章')
                ->modalDescription('删除后该帮助文章将无法恢复，确认删除？')
                ->visible(fn (HelpArticle $record): bool => HelpArticleResource::canDelete($record))
                ->using(function (HelpArticle $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_HELP_ARTICLES);
                    $record->delete();
                }),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_HELP_ARTICLES);

        return CreateHelpArticle::normalizeData($data);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return '帮助文章已更新';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
