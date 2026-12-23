<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Auth\Services\UserAdminService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use App\Support\CsvExport;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = '用户';

    protected static ?string $modelLabel = '用户';

    protected static ?string $pluralModelLabel = '用户';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_USERS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_USERS);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canReplicate(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('memberships');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('name')->label('姓名')->searchable(),
                Tables\Columns\TextColumn::make('email')->label('邮箱')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('phone')->label('手机号')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('memberships_count')->label('所属家庭数')->sortable(),
                Tables\Columns\TextColumn::make('disabled_at')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state !== null ? '已停用' : '正常')
                    ->color(fn ($state): string => $state !== null ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('created_at')->label('注册时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->headerActions([
                Tables\Actions\Action::make('exportCsv')
                    ->label('导出 CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::VIEW_USERS))
                    ->action(function (Tables\Contracts\HasTable $livewire) {
                        AdminPermissions::authorizeCurrent(AdminPermissions::VIEW_USERS);

                        $query = $livewire->getTableQueryForExport()
                            ->orderBy('users.id');

                        return CsvExport::download(
                            'users-'.now()->format('Ymd-His').'.csv',
                            self::csvHeaders(),
                            $query->lazy(500)->map(fn (User $user): array => self::csvRow($user)),
                        );
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('查看'),
                Tables\Actions\Action::make('disable')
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
                Tables\Actions\Action::make('enable')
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
                Tables\Actions\Action::make('resetPassword')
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
                Tables\Actions\Action::make('unbindWechat')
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
                Tables\Actions\Action::make('forceLogout')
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
            ])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('用户信息')
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('用户 ID'),
                    Infolists\Components\TextEntry::make('name')->label('姓名'),
                    Infolists\Components\TextEntry::make('email')->label('邮箱')->placeholder('—'),
                    Infolists\Components\TextEntry::make('phone')->label('手机号')->placeholder('—'),
                    Infolists\Components\TextEntry::make('account_status')
                        ->label('账号状态')
                        ->badge()
                        ->state(fn (User $record): string => $record->disabled_at !== null ? '已停用' : '正常')
                        ->color(fn (User $record): string => $record->disabled_at !== null ? 'danger' : 'success'),
                    Infolists\Components\TextEntry::make('disabled_at')
                        ->label('停用时间')
                        ->dateTime('Y-m-d H:i:s')
                        ->placeholder('—'),
                    Infolists\Components\TextEntry::make('wechat_bound')
                        ->label('微信绑定')
                        ->state(fn (User $record): string => $record->identities()
                            ->whereIn('provider', ['wechat', 'wechat_mp'])
                            ->exists() ? '已绑定' : '未绑定'),
                    Infolists\Components\TextEntry::make('created_at')->label('注册时间')->dateTime('Y-m-d H:i'),
                ])
                ->columns(2),
            Infolists\Components\Section::make('所属家庭')
                ->schema([
                    Infolists\Components\TextEntry::make('families_summary')
                        ->label('所属家庭与角色')
                        ->state(function (User $record): string {
                            $memberships = $record->memberships()->with('family')->orderBy('id')->get();

                            if ($memberships->isEmpty()) {
                                return '未加入任何家庭';
                            }

                            return $memberships
                                ->map(fn ($membership) => ($membership->family?->name ?? '家庭 #'.$membership->family_id)
                                    .'（'.\App\Support\Labels::role($membership->role).'）')
                                ->implode('；');
                        })
                        ->columnSpanFull(),
                    Infolists\Components\TextEntry::make('memberships_count')
                        ->label('所属家庭数')
                        ->state(fn (User $record): int => $record->memberships()->count()),
                    Infolists\Components\TextEntry::make('owned_families_count')
                        ->label('创建的家庭数')
                        ->state(fn (User $record): int => $record->families()->where('owner_id', $record->id)->count()),
                ])
                ->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'view' => Pages\ViewUser::route('/{record}'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function csvHeaders(): array
    {
        return ['ID', '姓名', '邮箱', '手机号', '所属家庭数', '状态', '注册时间'];
    }

    /**
     * @return array<int, string|int>
     */
    private static function csvRow(User $user): array
    {
        return [
            (int) $user->id,
            (string) $user->name,
            $user->email ?? '',
            $user->phone ?? '',
            (int) ($user->memberships_count ?? 0),
            $user->disabled_at !== null ? '已停用' : '正常',
            $user->created_at?->format('Y-m-d H:i:s') ?? '',
        ];
    }
}
