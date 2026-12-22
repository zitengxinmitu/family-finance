<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TransactionResource\Pages;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use App\Support\Labels;
use App\Support\Money;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Exists;

class TransactionResource extends Resource
{
    protected static ?string $model = Transaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = '流水管理';

    protected static ?string $modelLabel = '流水';

    protected static ?string $pluralModelLabel = '流水管理';

    protected static ?int $navigationSort = 7;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_TRANSACTIONS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_TRANSACTIONS);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_TRANSACTIONS)
            && $record instanceof Transaction
            && $record->type !== Transaction::TYPE_ADJUSTMENT;
    }

    public static function canDelete(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_TRANSACTIONS)
            && $record instanceof Transaction
            && $record->type !== Transaction::TYPE_ADJUSTMENT;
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
        return parent::getEloquentQuery()->with([
            'family',
            'member',
            'account',
            'toAccount',
            'category',
            'creator',
            'updater',
            'attachments',
        ]);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('更正流水')
                    ->description('仅更正流水内容，不改变流水类型；保存后将写入管理员审计日志。')
                    ->schema([
                        Forms\Components\Placeholder::make('type_display')
                            ->label('流水类型')
                            ->content(fn (?Transaction $record): string => Labels::transactionType($record?->type)),
                        Forms\Components\Placeholder::make('family_display')
                            ->label('家庭')
                            ->content(fn (?Transaction $record): string => $record?->family?->name ?? '—'),
                        Forms\Components\TextInput::make('amount_yuan')
                            ->label('金额（元）')
                            ->prefix('¥')
                            ->required()
                            ->rule(fn (): Closure => function (string $attribute, $value, Closure $fail): void {
                                if ($value === null || $value === '') {
                                    return;
                                }

                                $cents = Money::toCents((string) $value);

                                if ($cents === null) {
                                    $fail('金额格式不正确，最多保留两位小数');
                                } elseif ($cents <= 0) {
                                    $fail('金额必须大于 0');
                                }
                            })
                            ->validationMessages([
                                'required' => '请输入金额',
                            ])
                            ->extraInputAttributes(['inputmode' => 'decimal', 'step' => '0.01']),
                        Forms\Components\Select::make('account_id')
                            ->label('账户')
                            ->options(fn (?Transaction $record) => Account::query()
                                ->where('family_id', (int) $record?->family_id)
                                ->where(function (Builder $query) use ($record): void {
                                    $query->where('archived', 0);

                                    if ($record?->account_id !== null) {
                                        $query->orWhere('id', (int) $record->account_id);
                                    }
                                })
                                ->orderBy('sort')
                                ->orderBy('id')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->exists(
                                'accounts',
                                'id',
                                modifyRuleUsing: fn (Exists $rule, ?Transaction $record) => $rule
                                    ->where('family_id', (int) $record?->family_id),
                            )
                            ->validationMessages([
                                'required' => '请选择账户',
                                'exists' => '账户不存在或不属于所选家庭',
                            ]),
                        Forms\Components\Select::make('to_account_id')
                            ->label('转入账户')
                            ->options(fn (?Transaction $record) => Account::query()
                                ->where('family_id', (int) $record?->family_id)
                                ->where(function (Builder $query) use ($record): void {
                                    $query->where('archived', 0);

                                    if ($record?->to_account_id !== null) {
                                        $query->orWhere('id', (int) $record->to_account_id);
                                    }
                                })
                                ->orderBy('sort')
                                ->orderBy('id')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->visible(fn (?Transaction $record): bool => $record?->type === Transaction::TYPE_TRANSFER)
                            ->dehydrated(fn (?Transaction $record): bool => $record?->type === Transaction::TYPE_TRANSFER)
                            ->exists(
                                'accounts',
                                'id',
                                modifyRuleUsing: fn (Exists $rule, ?Transaction $record) => $rule
                                    ->where('family_id', (int) $record?->family_id)
                                    ->where('id', '!=', (int) $record?->account_id),
                            )
                            ->validationMessages([
                                'required' => '请选择转入账户',
                                'exists' => '转入账户不存在、不属于所选家庭或与转出账户相同',
                            ]),
                        Forms\Components\Select::make('category_id')
                            ->label('分类')
                            ->placeholder('不选分类')
                            ->options(fn (?Transaction $record) => Category::query()
                                ->where('family_id', (int) $record?->family_id)
                                ->where('type', in_array($record?->type, [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], true)
                                    ? (string) $record->type
                                    : '__none__')
                                ->where(function (Builder $query) use ($record): void {
                                    $query->where('archived', 0);

                                    if ($record?->category_id !== null) {
                                        $query->orWhere('id', (int) $record->category_id);
                                    }
                                })
                                ->orderBy('sort')
                                ->orderBy('id')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->nullable()
                            ->visible(fn (?Transaction $record): bool => in_array($record?->type, [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], true))
                            ->dehydrated(fn (?Transaction $record): bool => in_array($record?->type, [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], true))
                            ->exists(
                                'categories',
                                'id',
                                modifyRuleUsing: fn (Exists $rule, ?Transaction $record) => $rule
                                    ->where('family_id', (int) $record?->family_id)
                                    ->where('type', in_array($record?->type, [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE], true)
                                        ? (string) $record->type
                                        : '__none__'),
                            )
                            ->validationMessages([
                                'exists' => '分类不存在、不属于所选家庭或与流水类型不匹配',
                            ]),
                        Forms\Components\Select::make('related_transaction_id')
                            ->label('关联原支出流水')
                            ->options(fn (?Transaction $record) => Transaction::query()
                                ->where('family_id', (int) $record?->family_id)
                                ->where('type', Transaction::TYPE_EXPENSE)
                                ->orderByDesc('occurred_at')
                                ->orderByDesc('id')
                                ->limit(200)
                                ->get()
                                ->mapWithKeys(fn (Transaction $expense) => [
                                    $expense->id => '#'.$expense->id.' · '.$expense->occurred_at?->format('Y-m-d')
                                        .' · '.Money::format((int) $expense->amount_cents)
                                        .($expense->note ? ' · '.$expense->note : ''),
                                ])
                                ->all())
                            ->searchable()
                            ->required()
                            ->visible(fn (?Transaction $record): bool => $record?->type === Transaction::TYPE_REFUND)
                            ->dehydrated(fn (?Transaction $record): bool => $record?->type === Transaction::TYPE_REFUND)
                            ->exists(
                                'transactions',
                                'id',
                                modifyRuleUsing: fn (Exists $rule, ?Transaction $record) => $rule
                                    ->where('family_id', (int) $record?->family_id)
                                    ->where('type', Transaction::TYPE_EXPENSE)
                                    ->whereNull('deleted_at'),
                            )
                            ->validationMessages([
                                'required' => '请选择关联原支出流水',
                                'exists' => '关联支出流水不存在或不属于所选家庭',
                            ]),
                        Forms\Components\Select::make('member_id')
                            ->label('成员')
                            ->options(fn (?Transaction $record) => User::query()
                                ->whereHas('memberships', fn (Builder $query) => $query->where('family_id', (int) $record?->family_id))
                                ->orderBy('id')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->exists(
                                'family_members',
                                'user_id',
                                modifyRuleUsing: fn (Exists $rule, ?Transaction $record) => $rule
                                    ->where('family_id', (int) $record?->family_id),
                            )
                            ->validationMessages([
                                'required' => '请选择成员',
                                'exists' => '成员不存在或不属于所选家庭',
                            ]),
                        Forms\Components\DateTimePicker::make('occurred_at')
                            ->label('发生时间')
                            ->required()
                            ->validationMessages([
                                'required' => '请选择发生时间',
                                'date' => '发生时间格式不正确',
                            ]),
                        Forms\Components\Textarea::make('note')
                            ->label('备注')
                            ->rows(3)
                            ->maxLength(500)
                            ->placeholder('可选，最多 500 个字符')
                            ->validationMessages([
                                'max' => '备注不能超过 500 个字符',
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('family.name')->label('家庭')->placeholder('—'),
                Tables\Columns\TextColumn::make('member.name')->label('成员')->placeholder('—'),
                Tables\Columns\TextColumn::make('type')
                    ->label('类型')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Labels::transactionType($state))
                    ->color(fn (?string $state): string => match ($state) {
                        Transaction::TYPE_INCOME => 'success',
                        Transaction::TYPE_EXPENSE => 'danger',
                        Transaction::TYPE_TRANSFER => 'info',
                        Transaction::TYPE_REFUND => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('amount_cents')
                    ->label('金额（元）')
                    ->formatStateUsing(fn ($state): string => Money::format((int) $state))
                    ->alignEnd()
                    ->sortable(),
                Tables\Columns\TextColumn::make('category.name')->label('分类')->placeholder('—'),
                Tables\Columns\TextColumn::make('account_display')
                    ->label('账户')
                    ->state(fn (Transaction $record): string => self::accountLabel($record)),
                Tables\Columns\TextColumn::make('occurred_at')->label('发生时间')->dateTime('Y-m-d H:i')->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('family_id')
                    ->label('家庭')
                    ->options(fn (): array => Family::query()->orderBy('id')->pluck('name', 'id')->all())
                    ->searchable(),
                Tables\Filters\SelectFilter::make('member_id')
                    ->label('成员')
                    ->options(fn (): array => User::query()->orderBy('id')->pluck('name', 'id')->all())
                    ->searchable(),
                Tables\Filters\SelectFilter::make('type')
                    ->label('收支类型')
                    ->options(Labels::TRANSACTION_TYPES),
                Tables\Filters\SelectFilter::make('category_id')
                    ->label('分类')
                    ->options(fn (): array => Category::query()
                        ->with('family')
                        ->orderBy('family_id')
                        ->orderBy('id')
                        ->get()
                        ->mapWithKeys(fn (Category $category) => [
                            $category->id => ($category->family?->name ?? '家庭 #'.$category->family_id).' · '.$category->name,
                        ])
                        ->all())
                    ->searchable(),
                Tables\Filters\SelectFilter::make('account_id')
                    ->label('账户')
                    ->options(fn (): array => Account::query()
                        ->with('family')
                        ->orderBy('family_id')
                        ->orderBy('id')
                        ->get()
                        ->mapWithKeys(fn (Account $account) => [
                            $account->id => ($account->family?->name ?? '家庭 #'.$account->family_id).' · '.$account->name,
                        ])
                        ->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data): Builder {
                        $accountId = $data['value'] ?? null;

                        if (blank($accountId)) {
                            return $query;
                        }

                        return $query->where(fn (Builder $builder) => $builder
                            ->where('transactions.account_id', (int) $accountId)
                            ->orWhere('transactions.to_account_id', (int) $accountId));
                    }),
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
                Tables\Filters\Filter::make('keyword')
                    ->label('关键词')
                    ->form([
                        Forms\Components\TextInput::make('q')
                            ->label('关键词')
                            ->placeholder('备注 / 家庭 / 成员 / 账户 / 分类'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $keyword = trim((string) ($data['q'] ?? ''));

                        if ($keyword === '') {
                            return $query;
                        }

                        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword).'%';

                        return $query->where(function (Builder $builder) use ($like): void {
                            $builder
                                ->whereRaw("transactions.note LIKE ? ESCAPE '!'", [$like])
                                ->orWhereHas('family', fn (Builder $family) => $family->whereRaw("families.name LIKE ? ESCAPE '!'", [$like]))
                                ->orWhereHas('member', fn (Builder $member) => $member->whereRaw("users.name LIKE ? ESCAPE '!'", [$like]))
                                ->orWhereHas('account', fn (Builder $account) => $account->whereRaw("accounts.name LIKE ? ESCAPE '!'", [$like]))
                                ->orWhereHas('category', fn (Builder $category) => $category->whereRaw("categories.name LIKE ? ESCAPE '!'", [$like]));
                        });
                    }),
            ])
            ->headerActions([
                Tables\Actions\Action::make('exportCsv')
                    ->label('导出 CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::EXPORT_TRANSACTIONS))
                    ->action(function (Tables\Contracts\HasTable $livewire) {
                        AdminPermissions::authorizeCurrent(AdminPermissions::EXPORT_TRANSACTIONS);

                        $query = $livewire->getTableQueryForExport()
                            ->with(['family', 'member', 'account', 'toAccount', 'category'])
                            ->orderBy('transactions.id');

                        $filename = 'transactions-'.now()->format('Ymd-His').'.csv';

                        return response()->streamDownload(function () use ($query): void {
                            $handle = fopen('php://output', 'w');

                            fwrite($handle, "\xEF\xBB\xBF");
                            fputcsv($handle, self::csvHeaders(), ',', '"', '');

                            $query->chunk(500, function ($transactions) use ($handle): void {
                                foreach ($transactions as $transaction) {
                                    fputcsv($handle, self::csvRow($transaction), ',', '"', '');
                                }
                            });

                            fclose($handle);
                        }, $filename, [
                            'Content-Type' => 'text/csv; charset=UTF-8',
                        ]);
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('查看'),
                Tables\Actions\EditAction::make()
                    ->label('更正')
                    ->visible(fn (Transaction $record): bool => self::canEdit($record)),
                Tables\Actions\Action::make('delete')
                    ->label('删除')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('删除流水')
                    ->modalDescription('流水将被软删除并写入审计日志，确认继续？')
                    ->visible(fn (Transaction $record): bool => self::canDelete($record))
                    ->action(function (Transaction $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_TRANSACTIONS);
                        $admin = Auth::guard('admin')->user();
                        abort_unless($admin instanceof Admin, 403);

                        try {
                            TransactionService::deleteByAdmin($record, $admin, request()->ip());
                            Notification::make()->success()->title('流水已删除')->send();
                        } catch (BusinessException $e) {
                            Notification::make()->danger()->title('删除失败')->body($e->getMessage())->send();
                        }
                    }),
            ])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('流水信息')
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
                    Infolists\Components\TextEntry::make('category.name')->label('分类')->placeholder('—'),
                    Infolists\Components\TextEntry::make('account.name')->label('账户')->placeholder('—'),
                    Infolists\Components\TextEntry::make('toAccount.name')->label('转入账户')->placeholder('—'),
                    Infolists\Components\TextEntry::make('occurred_at')->label('发生时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('related_transaction_id')->label('关联原支出流水 ID')->placeholder('—'),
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
            'index' => Pages\ListTransactions::route('/'),
            'view' => Pages\ViewTransaction::route('/{record}'),
            'edit' => Pages\EditTransaction::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function csvHeaders(): array
    {
        return ['ID', '家庭', '成员', '类型', '金额（元）', '分类', '账户', '备注', '发生时间', '创建时间'];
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
            $transaction->category?->name ?? '',
            self::accountLabel($transaction),
            $transaction->note ?? '',
            $transaction->occurred_at?->format('Y-m-d H:i:s') ?? '',
            $transaction->created_at?->format('Y-m-d H:i:s') ?? '',
        ];
    }

    private static function accountLabel(Transaction $transaction): string
    {
        $label = $transaction->account?->name ?? '—';

        if ($transaction->to_account_id !== null && $transaction->toAccount !== null) {
            $label .= ' → '.$transaction->toAccount->name;
        }

        return $label;
    }
}
