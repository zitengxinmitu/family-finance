<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Auth\Services\UserAdminService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('disable')
                ->label('停用账号')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('停用用户账号')
                ->modalDescription('停用后该用户将无法登录门户和接口，已登录会话与全部令牌将失效。确认停用？')
                ->visible(fn (User $record): bool => AdminPermissions::can(AdminPermissions::DISPOSE_USERS) && $record->disabled_at === null)
                ->action(function (User $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_USERS);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    UserAdminService::disable($record, $admin, request()->ip());
                    Notification::make()->success()->title('用户已停用')->send();
                }),
            Actions\Action::make('enable')
                ->label('恢复账号')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('恢复用户账号')
                ->modalDescription('恢复后该用户可重新登录门户和接口。确认恢复？')
                ->visible(fn (User $record): bool => AdminPermissions::can(AdminPermissions::DISPOSE_USERS) && $record->disabled_at !== null)
                ->action(function (User $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_USERS);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    UserAdminService::enable($record, $admin, request()->ip());
                    Notification::make()->success()->title('用户已恢复')->send();
                }),
            Actions\Action::make('resetPassword')
                ->label('重置密码')
                ->icon('heroicon-o-key')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_USERS))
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
                ->modalHeading('重置用户密码')
                ->modalDescription('重置后将撤销该用户的全部登录令牌，请将新密码安全告知用户。')
                ->action(function (User $record, array $data): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_USERS);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    try {
                        UserAdminService::resetPassword($record, $admin, (string) $data['password'], request()->ip());
                    } catch (BusinessException $e) {
                        Notification::make()->danger()->title('重置密码失败')->body($e->getMessage())->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('密码已重置')
                        ->body('该用户所有 API 令牌已失效')
                        ->send();
                }),
            Actions\Action::make('unbindWechat')
                ->label('解绑微信')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('warning')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_USERS))
                ->requiresConfirmation()
                ->modalHeading('解绑微信')
                ->modalDescription('解绑后该用户可能无法登录，确认继续？')
                ->action(function (User $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_USERS);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    $count = UserAdminService::unbindWechat($record, $admin, request()->ip());
                    Notification::make()
                        ->success()
                        ->title('微信已解绑')
                        ->body('共解绑 '.$count.' 条微信身份记录')
                        ->send();
                }),
            Actions\Action::make('forceLogout')
                ->label('强制下线')
                ->icon('heroicon-o-power')
                ->color('danger')
                ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_USERS))
                ->requiresConfirmation()
                ->modalHeading('强制下线')
                ->modalDescription('将删除该用户所有 API 令牌，确认继续？')
                ->action(function (User $record): void {
                    AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_USERS);
                    $admin = Auth::guard('admin')->user();
                    abort_unless($admin instanceof Admin, 403);

                    $count = UserAdminService::forceLogout($record, $admin, request()->ip());
                    Notification::make()
                        ->success()
                        ->title('已强制下线')
                        ->body('已撤销 '.$count.' 个令牌')
                        ->send();
                }),
        ];
    }
}
