<?php

namespace App\Filament\Resources\AnnouncementResource\Pages;

use App\Filament\Resources\AnnouncementResource;
use App\Modules\Notification\Models\Announcement;
use App\Support\AdminPermissions;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAnnouncement extends EditRecord
{
    protected static string $resource = AnnouncementResource::class;

    protected array $beforeUpdate = [];

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('删除')
                ->requiresConfirmation()
                ->modalHeading('删除公告')
                ->modalDescription('删除后该公告将无法恢复，确认删除？')
                ->visible(fn (Announcement $record): bool => AnnouncementResource::canDelete($record))
                ->using(function (Announcement $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ANNOUNCEMENTS);
                    $announcementId = (int) $record->id;
                    $familyId = $record->family_id;
                    $snapshot = [
                        'title' => $record->title,
                        'family_id' => $record->family_id,
                        'status' => $record->status,
                    ];

                    $record->delete();

                    AnnouncementResource::recordAuditById($announcementId, $familyId, 'announcement.delete', $snapshot);
                }),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ANNOUNCEMENTS);
        /** @var Announcement $record */
        $record = $this->getRecord();

        $this->beforeUpdate = [
            'title' => $record->title,
            'family_id' => $record->family_id,
        ];

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Announcement $record */
        $record = $this->getRecord();

        AnnouncementResource::recordAudit($record, 'announcement.update', [
            'before' => $this->beforeUpdate,
            'after' => [
                'title' => $record->title,
                'family_id' => $record->family_id,
            ],
        ]);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return '公告已更新';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
