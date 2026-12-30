<?php

namespace App\Filament\Resources\VoteResource\Pages;

use App\Filament\Resources\VoteResource;
use App\Models\Admin;
use App\Modules\Family\Models\Family;
use App\Modules\Vote\Services\VoteService;
use App\Support\AdminPermissions;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateVote extends CreateRecord
{
    protected static string $resource = VoteResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::CREATE_VOTES);

        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $description = trim((string) ($data['description'] ?? ''));

        $data['question'] = trim((string) ($data['question'] ?? ''));
        $data['description'] = $description !== '' ? $description : null;

        $options = $data['options'] ?? [];
        $data['options'] = is_array($options)
            ? array_values(array_map(
                fn ($item) => is_array($item) ? ($item['label'] ?? '') : $item,
                $options,
            ))
            : [];

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $family = Family::query()->findOrFail((int) ($data['family_id'] ?? 0));

        return VoteService::createByAdmin($family, $admin, $data);
    }

    public function getTitle(): string
    {
        return '发起投票';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('发起投票');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return '投票已创建';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
