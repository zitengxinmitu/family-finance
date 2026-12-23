<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FamilyResource;
use App\Modules\Family\Models\Family;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentFamilies extends TableWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Family::query()
                    ->with('owner')
                    ->withCount('members')
                    ->orderByDesc('id')
                    ->limit(5)
            )
            ->heading('最近创建的家庭')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID'),
                Tables\Columns\TextColumn::make('name')->label('家庭名称'),
                Tables\Columns\TextColumn::make('owner.name')->label('创建者')->placeholder('—'),
                Tables\Columns\TextColumn::make('members_count')->label('成员数'),
                Tables\Columns\TextColumn::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i'),
            ])
            ->recordUrl(fn (Family $record) => FamilyResource::getUrl('view', ['record' => $record]))
            ->paginated(false)
            ->actions([])
            ->bulkActions([]);
    }
}
