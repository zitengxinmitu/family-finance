<?php

namespace App\Filament\Resources\MessageResource\Pages;

use App\Filament\Resources\MessageResource;
use App\Models\Admin;
use App\Modules\Notification\Services\MessageService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateMessage extends CreateRecord
{
    protected static string $resource = MessageResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_MESSAGES);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        try {
            return MessageService::send($admin, $data);
        } catch (BusinessException $e) {
            Notification::make()->danger()->title('发送失败')->body($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return '消息已发送';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
