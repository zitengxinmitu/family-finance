<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\AuditLogResource;
use App\Modules\Family\Models\AuditLog;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentAuditLogs extends TableWidget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                AuditLog::query()
                    ->with(['family', 'user', 'admin'])
                    ->orderByDesc('id')
                    ->limit(5)
            )
            ->heading('最近审计日志')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('时间')->dateTime('Y-m-d H:i'),
                Tables\Columns\TextColumn::make('family.name')->label('家庭')->placeholder('全员 / 平台'),
                Tables\Columns\TextColumn::make('actor')
                    ->label('操作者')
                    ->state(fn (AuditLog $record) => $record->admin
                        ? '管理员：'.$record->admin->name
                        : ($record->user?->name ?? '—')),
                Tables\Columns\TextColumn::make('action')->label('动作'),
                Tables\Columns\TextColumn::make('target_type')->label('对象类型'),
            ])
            ->recordUrl(fn (AuditLog $record) => AuditLogResource::getUrl('view', ['record' => $record]))
            ->paginated(false)
            ->actions([])
            ->bulkActions([]);
    }
}
