<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FamilyResource\Pages;
use App\Modules\Family\Models\Family;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class FamilyResource extends Resource
{
    protected static ?string $model = Family::class;

    protected static ?string $navigationIcon = 'heroicon-o-home-modern';

    protected static ?string $navigationLabel = '家庭';

    protected static ?string $modelLabel = '家庭';

    protected static ?string $pluralModelLabel = '家庭';

    protected static ?int $navigationSort = 2;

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
        return parent::getEloquentQuery()
            ->with(['owner'])
            ->withCount(['members', 'accounts', 'transactions']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('name')->label('家庭名称')->searchable(),
                Tables\Columns\TextColumn::make('owner.name')->label('创建者')->searchable(),
                Tables\Columns\TextColumn::make('owner.email')->label('创建者邮箱')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('members_count')->label('成员数')->sortable(),
                Tables\Columns\TextColumn::make('accounts_count')->label('账户数')->sortable(),
                Tables\Columns\TextColumn::make('transactions_count')->label('流水数')->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i')->sortable(),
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
            Infolists\Components\Section::make('家庭信息')
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('家庭 ID'),
                    Infolists\Components\TextEntry::make('name')->label('家庭名称'),
                    Infolists\Components\TextEntry::make('owner.name')->label('创建者')->placeholder('—'),
                    Infolists\Components\TextEntry::make('owner.email')->label('创建者邮箱')->placeholder('—'),
                    Infolists\Components\TextEntry::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i'),
                ])
                ->columns(2),
            Infolists\Components\Section::make('家庭成员')
                ->schema([
                    Infolists\Components\TextEntry::make('members_summary')
                        ->label('成员列表')
                        ->state(function (Family $record): string {
                            $members = $record->members()->with('user')->orderBy('id')->get();

                            if ($members->isEmpty()) {
                                return '暂无成员';
                            }

                            return $members
                                ->map(fn ($member) => ($member->user?->name ?? '用户 #'.$member->user_id)
                                    .'（'.($member->user?->email ?? '无邮箱').' · '.\App\Support\Labels::role($member->role).'）')
                                ->implode('；');
                        })
                        ->columnSpanFull(),
                    Infolists\Components\TextEntry::make('members_count')
                        ->label('成员数')
                        ->state(fn (Family $record): int => $record->members()->count()),
                ])
                ->columns(2),
            Infolists\Components\Section::make('家庭账户')
                ->schema([
                    Infolists\Components\TextEntry::make('accounts_summary')
                        ->label('账户与余额')
                        ->state(function (Family $record): string {
                            $accounts = \App\Modules\Ledger\Services\LedgerService::listAccounts($record);

                            if ($accounts === []) {
                                return '暂无账户';
                            }

                            return collect($accounts)
                                ->map(fn (array $account) => $account['name']
                                    .'（'.\App\Support\Labels::accountType($account['type'])
                                    .'，余额 '.\App\Support\Money::format((int) $account['current_balance_cents']).'）')
                                ->implode('；');
                        })
                        ->columnSpanFull(),
                    Infolists\Components\TextEntry::make('accounts_count')
                        ->label('账户数')
                        ->state(fn (Family $record): int => $record->accounts()->count()),
                ])
                ->columns(2),
            Infolists\Components\Section::make('流水统计')
                ->schema([
                    Infolists\Components\TextEntry::make('transactions_count')
                        ->label('流水总数')
                        ->state(fn (Family $record): int => $record->transactions()->count()),
                    Infolists\Components\TextEntry::make('income_total')
                        ->label('收入合计')
                        ->state(fn (Family $record): string => \App\Support\Money::format(
                            (int) $record->transactions()->where('type', 'income')->sum('amount_cents')
                        )),
                    Infolists\Components\TextEntry::make('expense_total')
                        ->label('支出合计')
                        ->state(function (Family $record): string {
                            $expense = (int) $record->transactions()->where('type', 'expense')->sum('amount_cents');
                            $refund = (int) $record->transactions()->where('type', 'refund')->sum('amount_cents');

                            return \App\Support\Money::format($expense - $refund);
                        }),
                    Infolists\Components\TextEntry::make('balance_total')
                        ->label('收支结余')
                        ->state(function (Family $record): string {
                            $income = (int) $record->transactions()->where('type', 'income')->sum('amount_cents');
                            $expense = (int) $record->transactions()->where('type', 'expense')->sum('amount_cents');
                            $refund = (int) $record->transactions()->where('type', 'refund')->sum('amount_cents');

                            return \App\Support\Money::format($income - ($expense - $refund));
                        }),
                ])
                ->columns(2),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFamilies::route('/'),
            'view' => Pages\ViewFamily::route('/{record}'),
        ];
    }
}
