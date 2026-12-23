<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AdminLoginLogResource\Pages;
use App\Modules\Admin\Models\AdminLoginLog;
use App\Support\AdminPermissions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AdminLoginLogResource extends Resource
{
    protected static ?string $model = AdminLoginLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-right-end-on-rectangle';

    protected static ?string $navigationLabel = '登录日志';

    protected static ?string $modelLabel = '登录日志';

    protected static ?string $pluralModelLabel = '管理员登录日志';

    protected static ?int $navigationSort = 9;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_LOGIN_LOGS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_LOGIN_LOGS);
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
        return parent::getEloquentQuery()->with('admin');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('admin.name')->label('管理员')->placeholder('—'),
                Tables\Columns\TextColumn::make('admin.email')->label('管理员邮箱')->placeholder('—'),
                Tables\Columns\TextColumn::make('ip')->label('登录 IP')->placeholder('—'),
                Tables\Columns\TextColumn::make('user_agent')
                    ->label('User-Agent')
                    ->limit(60)
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('logged_in_at')->label('登录时间')->dateTime('Y-m-d H:i:s')->sortable(),
            ])
            ->defaultSort('logged_in_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('admin_id')
                    ->label('管理员')
                    ->relationship('admin', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\Filter::make('logged_in_range')
                    ->label('登录日期')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('开始日期'),
                        Forms\Components\DatePicker::make('until')->label('结束日期'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $builder, $date) => $builder->whereDate('admin_login_logs.logged_in_at', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $builder, $date) => $builder->whereDate('admin_login_logs.logged_in_at', '<=', $date),
                            );
                    }),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdminLoginLogs::route('/'),
        ];
    }
}
