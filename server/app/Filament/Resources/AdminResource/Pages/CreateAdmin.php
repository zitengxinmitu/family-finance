<?php

namespace App\Filament\Resources\AdminResource\Pages;

use App\Filament\Resources\AdminResource;
use App\Models\Admin;
use App\Modules\Admin\Services\AdminManagementService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAdmin extends CreateRecord
{
    protected static string $resource = AdminResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ADMINS);
        unset($data['password_confirmation']);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $actor = AdminPermissions::current();
        abort_unless($actor instanceof Admin, 403);

        try {
            return AdminManagementService::create($actor, $data);
        } catch (BusinessException $e) {
            Notification::make()->danger()->title('创建失败')->body($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return '管理员已创建';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
