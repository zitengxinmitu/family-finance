<?php

namespace App\Filament\Resources\AdminResource\Pages;

use App\Filament\Resources\AdminResource;
use App\Models\Admin;
use App\Modules\Admin\Services\AdminManagementService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAdmin extends EditRecord
{
    protected static string $resource = AdminResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('resetPassword')
                ->label('重置密码')
                ->icon('heroicon-o-key')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::MANAGE_ADMINS))
                ->requiresConfirmation()
                ->form([
                    Forms\Components\TextInput::make('password')
                        ->label('新密码')
                        ->password()
                        ->required()
                        ->minLength(8)
                        ->confirmed()
                        ->validationMessages([
                            'required' => '请输入新密码',
                            'min' => '新密码至少需要 8 位',
                            'confirmed' => '两次输入的密码不一致',
                        ]),
                    Forms\Components\TextInput::make('password_confirmation')
                        ->label('确认新密码')
                        ->password()
                        ->required()
                        ->validationMessages([
                            'required' => '请再次输入新密码',
                        ]),
                ])
                ->modalHeading('重置管理员密码')
                ->modalDescription('重置后请将新密码安全告知该管理员，确认重置？')
                ->action(function (Admin $record, array $data): void {
                    $actor = AdminPermissions::current();
                    abort_unless($actor instanceof Admin, 403);

                    try {
                        AdminManagementService::resetPassword($record, $actor, (string) $data['password']);
                    } catch (BusinessException $e) {
                        Notification::make()->danger()->title('重置密码失败')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('密码已重置')->send();
                }),
            Actions\Action::make('disable')
                ->label('停用')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('停用管理员')
                ->modalDescription('停用后该管理员将无法登录运营后台。确认停用？')
                ->visible(function (Admin $record): bool {
                    $actor = AdminPermissions::current();

                    return AdminPermissions::allows($actor, AdminPermissions::MANAGE_ADMINS)
                        && $record->disabled_at === null
                        && (! $actor || (int) $actor->id !== (int) $record->id)
                        && ! AdminManagementService::isLastActiveSuperAdmin($record);
                })
                ->action(function (Admin $record): void {
                    $actor = AdminPermissions::current();
                    abort_unless($actor instanceof Admin, 403);

                    try {
                        AdminManagementService::disable($record, $actor);
                    } catch (BusinessException $e) {
                        Notification::make()->danger()->title('停用失败')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('管理员已停用')->send();
                }),
            Actions\Action::make('enable')
                ->label('恢复')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('恢复管理员')
                ->modalDescription('恢复后该管理员可重新登录运营后台。确认恢复？')
                ->visible(fn (Admin $record): bool => AdminPermissions::can(AdminPermissions::MANAGE_ADMINS) && $record->disabled_at !== null)
                ->action(function (Admin $record): void {
                    $actor = AdminPermissions::current();
                    abort_unless($actor instanceof Admin, 403);

                    try {
                        AdminManagementService::enable($record, $actor);
                    } catch (BusinessException $e) {
                        Notification::make()->danger()->title('恢复失败')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('管理员已恢复')->send();
                }),
            Actions\Action::make('delete')
                ->label('删除')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('删除管理员')
                ->modalDescription('删除后该管理员将无法登录，且操作不可恢复。确认删除？')
                ->visible(fn (Admin $record): bool => AdminResource::canDelete($record))
                ->successRedirectUrl(fn (): string => AdminResource::getUrl('index'))
                ->action(function (Admin $record): void {
                    $actor = AdminPermissions::current();
                    abort_unless($actor instanceof Admin, 403);

                    try {
                        AdminManagementService::delete($record, $actor);
                    } catch (BusinessException $e) {
                        Notification::make()->danger()->title('删除失败')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('管理员已删除')->send();
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ADMINS);
        $actor = AdminPermissions::current();
        abort_unless($actor instanceof Admin, 403);

        try {
            return AdminManagementService::update($record, $actor, $data);
        } catch (BusinessException $e) {
            Notification::make()->danger()->title('保存失败')->body($e->getMessage())->send();
            $this->halt();
        }
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return '管理员已更新';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
