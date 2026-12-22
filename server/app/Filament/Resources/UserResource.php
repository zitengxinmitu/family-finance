<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
        return true;
    }

    public static function canView(Model $record): bool
    {
        return true;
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
                Tables\Columns\TextColumn::make('created_at')->label('注册时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make()->label('查看'),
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
}
