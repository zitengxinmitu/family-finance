<?php

namespace App\Filament\Resources\AnnouncementResource\Pages;

use App\Filament\Resources\AnnouncementResource;
use App\Modules\Notification\Models\Announcement;
use App\Support\AdminPermissions;
use App\Support\DateHelper;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateAnnouncement extends CreateRecord
{
    protected static string $resource = AnnouncementResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ANNOUNCEMENTS);
        $data['admin_id'] = (int) Auth::guard('admin')->id();
        $data['status'] = Announcement::STATUS_PUBLISHED;
        $data['published_at'] = now();

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Announcement $record */
        $record = $this->getRecord();

        AnnouncementResource::recordAudit($record, 'announcement.create', [
            'title' => $record->title,
            'family_id' => $record->family_id,
            'status' => $record->status,
            'published_at' => DateHelper::iso($record->published_at),
        ]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return '公告已创建';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
