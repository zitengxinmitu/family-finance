<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AdminResource\Pages;
use App\Models\Admin;
use App\Modules\Admin\Services\AdminManagementService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AdminResource extends Resource
{
    protected static ?string $model = Admin::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = '管理员';

    protected static ?string $modelLabel = '管理员';

    protected static ?string $pluralModelLabel = '管理员管理';

    protected static ?int $navigationSort = 8;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_ADMINS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_ADMINS);
    }

    public static function canCreate(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_ADMINS);
    }

    public static function canEdit(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_ADMINS);
    }

    public static function canDelete(Model $record): bool
    {
        $actor = AdminPermissions::current();

        if (! AdminPermissions::allows($actor, AdminPermissions::MANAGE_ADMINS) || ! $record instanceof Admin) {
            return false;
        }

        return (int) $actor->id !== (int) $record->id
            && ! AdminManagementService::isLastActiveSuperAdmin($record);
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
        return parent::getEloquentQuery();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('管理员信息')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('姓名')
                            ->required()
                            ->maxLength(50)
                            ->validationMessages([
                                'required' => '请输入管理员姓名',
                                'max' => '姓名不能超过 50 个字符',
                            ]),
                        Forms\Components\TextInput::make('email')
                            ->label('邮箱')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->validationMessages([
                                'required' => '请输入管理员邮箱',
                                'email' => '邮箱格式不正确',
                                'unique' => '该邮箱已被其他管理员使用',
                            ]),
                        Forms\Components\Select::make('role')
                            ->label('角色')
                            ->options(Admin::ROLE_LABELS)
                            ->default(Admin::ROLE_SUPER_ADMIN)
                            ->required()
                            ->in(array_keys(Admin::ROLE_LABELS))
                            ->rule(fn (?Admin $record): Closure => function (string $attribute, $value, Closure $fail) use ($record): void {
                                if ($record instanceof Admin && ! AdminManagementService::canDemote($record, (string) $value)) {
                                    $fail('至少保留一名超级管理员，不能降级最后一个超级管理员');
                                }
                            })
                            ->validationMessages([
                                'required' => '请选择管理员角色',
                                'in' => '管理员角色无效',
                            ]),
                        Forms\Components\TextInput::make('password')
                            ->label('初始密码')
                            ->password()
                            ->visible(fn (string $operation): bool => $operation === 'create')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create')
                            ->minLength(8)
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get): void {
                                if ((string) $value !== (string) ($get('password_confirmation') ?? '')) {
                                    $fail('两次输入的密码不一致');
                                }
                            })
                            ->validationMessages([
                                'required' => '请输入初始密码',
                                'min' => '密码至少需要 8 位',
                            ]),
                        Forms\Components\TextInput::make('password_confirmation')
                            ->label('确认密码')
                            ->password()
                            ->visible(fn (string $operation): bool => $operation === 'create')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(false)
                            ->validationMessages([
                                'required' => '请再次输入密码',
                            ]),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('name')->label('姓名')->searchable(),
                Tables\Columns\TextColumn::make('email')->label('邮箱')->searchable(),
                Tables\Columns\TextColumn::make('role')
                    ->label('角色')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Admin::roleLabel($state))
                    ->color(fn (?string $state): string => match ($state) {
                        Admin::ROLE_SUPER_ADMIN => 'danger',
                        Admin::ROLE_OPERATOR => 'info',
                        Admin::ROLE_FINANCE => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('disabled_at')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state !== null ? '已停用' : '正常')
                    ->color(fn ($state): string => $state !== null ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('last_login_at')
                    ->label('最近登录时间')
                    ->dateTime('Y-m-d H:i:s')
                    ->placeholder('—')
                    ->sortable(),
                Tables\Columns\TextColumn::make('last_login_ip')->label('最近登录 IP')->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('编辑')
                    ->visible(fn (Admin $record): bool => self::canEdit($record)),
                Tables\Actions\Action::make('resetPassword')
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
                Tables\Actions\Action::make('disable')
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
                Tables\Actions\Action::make('enable')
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
                Tables\Actions\Action::make('delete')
                    ->label('删除')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('删除管理员')
                    ->modalDescription('删除后该管理员将无法登录，且操作不可恢复。确认删除？')
                    ->visible(fn (Admin $record): bool => self::canDelete($record))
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
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdmins::route('/'),
            'create' => Pages\CreateAdmin::route('/create'),
            'edit' => Pages\EditAdmin::route('/{record}/edit'),
        ];
    }
}
