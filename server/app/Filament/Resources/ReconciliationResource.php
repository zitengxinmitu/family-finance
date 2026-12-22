<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ReconciliationResource\Pages;
use App\Modules\Ledger\Models\Transaction;
use App\Support\AdminPermissions;
use App\Support\CsvExport;
use App\Support\Labels;
use App\Support\Money;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ReconciliationResource extends Resource
{
    protected static ?string $model = Transaction::class;

    protected static ?string $slug = 'reconciliations';

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationLabel = '对账记录';

    protected static ?string $modelLabel = '对账记录';

    protected static ?string $pluralModelLabel = '对账记录';

    protected static ?int $navigationSort = 11;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_RECONCILIATION);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_RECONCILIATION);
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
            ->where('transactions.type', Transaction::TYPE_ADJUSTMENT)
            ->with([
                'family',
                'member',
                'account',
                'category',
                'creator',
                'updater',
                'attachments',
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('family.name')->label('家庭')->placeholder('—'),
                Tables\Columns\TextColumn::make('member.name')->label('成员')->placeholder('—'),
                Tables\Columns\TextColumn::make('amount_cents')
                    ->label('金额（元）')
                    ->formatStateUsing(fn ($state): string => Money::format((int) $state))
                    ->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('account.name')->label('账户')->placeholder('—'),
                Tables\Columns\TextColumn::make('category.name')->label('分类')->placeholder('—'),
                Tables\Columns\TextColumn::make('occurred_at')->label('发生时间')->dateTime('Y-m-d H:i:s')->sortable(),
                Tables\Columns\TextColumn::make('note')->label('备注')->limit(40)->placeholder('—'),
                Tables\Columns\TextColumn::make('creator.name')->label('创建人')->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('family_id')
                    ->label('家庭')
                    ->relationship('family', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\Filter::make('occurred_range')
                    ->label('发生时间区间')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('开始日期'),
                        Forms\Components\DatePicker::make('until')->label('结束日期'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $builder, $date) => $builder->whereDate('transactions.occurred_at', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $builder, $date) => $builder->whereDate('transactions.occurred_at', '<=', $date),
                            );
                    }),
                Tables\Filters\Filter::make('amount_range')
                    ->label('金额区间（元）')
                    ->form([
                        Forms\Components\TextInput::make('min')->label('最小金额（元）'),
                        Forms\Components\TextInput::make('max')->label('最大金额（元）'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $min = filled($data['min'] ?? null) ? Money::toCents((string) $data['min']) : null;
                        $max = filled($data['max'] ?? null) ? Money::toCents((string) $data['max']) : null;

                        return $query
                            ->when($min !== null, fn (Builder $builder) => $builder->where('transactions.amount_cents', '>=', $min))
                            ->when($max !== null, fn (Builder $builder) => $builder->where('transactions.amount_cents', '<=', $max));
                    }),
            ])
            ->headerActions([
                Tables\Actions\Action::make('exportCsv')
                    ->label('导出 CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::EXPORT_RECONCILIATION))
                    ->action(function (Tables\Contracts\HasTable $livewire) {
                        AdminPermissions::authorizeCurrent(AdminPermissions::EXPORT_RECONCILIATION);

                        $query = $livewire->getTableQueryForExport()
                            ->with(['family', 'member', 'account', 'category', 'creator'])
                            ->orderBy('transactions.id');

                        return CsvExport::download(
                            'reconciliations-'.now()->format('Ymd-His').'.csv',
                            self::csvHeaders(),
                            $query->lazy(500)->map(fn (Transaction $transaction): array => self::csvRow($transaction)),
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
            Infolists\Components\Section::make('对账调整信息')
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('流水 ID'),
                    Infolists\Components\TextEntry::make('family.name')->label('家庭')->placeholder('—'),
                    Infolists\Components\TextEntry::make('member.name')->label('成员')->placeholder('—'),
                    Infolists\Components\TextEntry::make('type')
                        ->label('类型')
                        ->formatStateUsing(fn (?string $state): string => Labels::transactionType($state)),
                    Infolists\Components\TextEntry::make('amount_cents')
                        ->label('金额（元）')
                        ->formatStateUsing(fn ($state): string => Money::format((int) $state)),
                    Infolists\Components\TextEntry::make('account.name')->label('账户')->placeholder('—'),
                    Infolists\Components\TextEntry::make('category.name')->label('分类')->placeholder('—'),
                    Infolists\Components\TextEntry::make('occurred_at')->label('发生时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('creator.name')->label('创建人')->placeholder('—'),
                    Infolists\Components\TextEntry::make('updater.name')->label('更新人')->placeholder('—'),
                    Infolists\Components\TextEntry::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('note')
                        ->label('备注')
                        ->placeholder('—')
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Infolists\Components\Section::make('关联附件（只读）')
                ->schema([
                    Infolists\Components\TextEntry::make('attachments_summary')
                        ->label('附件')
                        ->state(function (Transaction $record): string {
                            $record->loadMissing('attachments');

                            if ($record->attachments->isEmpty()) {
                                return '暂无附件';
                            }

                            return $record->attachments
                                ->map(fn ($file) => $file->original_name.'（'.$file->mime.'，'.number_format(((int) $file->size) / 1024, 1).' KB）')
                                ->implode('；');
                        })
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReconciliations::route('/'),
            'view' => Pages\ViewReconciliation::route('/{record}'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function csvHeaders(): array
    {
        return ['ID', '家庭', '成员', '类型', '金额（元）', '账户', '分类', '发生时间', '备注', '创建人', '创建时间'];
    }

    /**
     * @return array<int, string|int>
     */
    private static function csvRow(Transaction $transaction): array
    {
        return [
            (int) $transaction->id,
            $transaction->family?->name ?? '',
            $transaction->member?->name ?? '',
            Labels::transactionType($transaction->type),
            Money::toYuanInput((int) $transaction->amount_cents),
            $transaction->account?->name ?? '',
            $transaction->category?->name ?? '',
            $transaction->occurred_at?->format('Y-m-d H:i:s') ?? '',
            $transaction->note ?? '',
            $transaction->creator?->name ?? '',
            $transaction->created_at?->format('Y-m-d H:i:s') ?? '',
        ];
    }
}
