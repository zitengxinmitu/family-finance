<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AuditLogResource\Pages;
use App\Modules\Family\Models\AuditLog;
use App\Support\AdminPermissions;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = '审计日志';

    protected static ?string $modelLabel = '审计日志';

    protected static ?string $pluralModelLabel = '审计日志';

    protected static ?int $navigationSort = 5;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_AUDIT_LOGS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_AUDIT_LOGS);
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
        return parent::getEloquentQuery()->with(['family', 'user', 'admin']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('时间')->dateTime('Y-m-d H:i:s')->sortable(),
                Tables\Columns\TextColumn::make('family.name')->label('家庭')->placeholder('全员 / 平台'),
                Tables\Columns\TextColumn::make('actor')
                    ->label('操作者')
                    ->state(fn (AuditLog $record) => $record->admin
                        ? '管理员：'.$record->admin->name
                        : ($record->user?->name ?? '—')),
                Tables\Columns\TextColumn::make('action')->label('动作')->searchable(),
                Tables\Columns\TextColumn::make('target_type')->label('对象类型')->placeholder('—'),
                Tables\Columns\TextColumn::make('target_id')->label('对象 ID')->placeholder('—'),
                Tables\Columns\TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('family_id')
                    ->label('家庭')
                    ->relationship('family', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('user_id')
                    ->label('用户')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('admin_id')
                    ->label('管理员')
                    ->relationship('admin', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('action')
                    ->label('动作')
                    ->options(fn (): array => AuditLog::query()
                        ->distinct()
                        ->orderBy('action')
                        ->pluck('action', 'action')
                        ->all()),
                Tables\Filters\Filter::make('date_from')
                    ->label('开始日期')
                    ->form([
                        DatePicker::make('date_from')->label('开始日期'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when(
                            $data['date_from'] ?? null,
                            fn (Builder $builder, $date) => $builder->whereDate('created_at', '>=', $date),
                        );
                    }),
                Tables\Filters\Filter::make('date_to')
                    ->label('结束日期')
                    ->form([
                        DatePicker::make('date_to')->label('结束日期'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when(
                            $data['date_to'] ?? null,
                            fn (Builder $builder, $date) => $builder->whereDate('created_at', '<=', $date),
                        );
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('查看'),
            ])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('日志信息')
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('日志 ID'),
                    Infolists\Components\TextEntry::make('created_at')->label('时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('family_label')
                        ->label('家庭')
                        ->state(fn (AuditLog $record): string => $record->family?->name ?? ($record->family_id !== null ? '家庭 #'.$record->family_id : '全员 / 平台')),
                    Infolists\Components\TextEntry::make('actor_label')
                        ->label('操作者')
                        ->state(fn (AuditLog $record): string => $record->admin
                            ? '管理员：'.$record->admin->name
                            : ($record->user?->name ?? ($record->user_id !== null ? '用户 #'.$record->user_id : '—'))),
                    Infolists\Components\TextEntry::make('action')->label('动作'),
                    Infolists\Components\TextEntry::make('target_type')->label('对象类型')->placeholder('—'),
                    Infolists\Components\TextEntry::make('target_id')->label('对象 ID')->placeholder('—'),
                    Infolists\Components\TextEntry::make('ip')->label('IP')->placeholder('—'),
                ])
                ->columns(2),
            Infolists\Components\Section::make('变更内容')
                ->schema([
                    Infolists\Components\TextEntry::make('changes')
                        ->label('变更内容')
                        ->state(fn (AuditLog $record): string => $record->changes === null
                            ? '—'
                            : json_encode($record->changes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuditLogs::route('/'),
            'view' => Pages\ViewAuditLog::route('/{record}'),
        ];
    }
}
