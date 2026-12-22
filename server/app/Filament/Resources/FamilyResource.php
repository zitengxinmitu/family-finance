<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FamilyResource\Pages;
use App\Models\Admin;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Family\Services\FamilyService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use App\Support\CsvExport;
use App\Support\Labels;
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
use Illuminate\Validation\Rules\Exists;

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
        return AdminPermissions::can(AdminPermissions::VIEW_FAMILIES);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_FAMILIES);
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
                Tables\Columns\TextColumn::make('disabled_at')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state !== null ? '已停用' : '正常')
                    ->color(fn ($state): string => $state !== null ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->headerActions([
                Tables\Actions\Action::make('exportCsv')
                    ->label('导出 CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::VIEW_FAMILIES))
                    ->action(function (Tables\Contracts\HasTable $livewire) {
                        AdminPermissions::authorizeCurrent(AdminPermissions::VIEW_FAMILIES);

                        $query = $livewire->getTableQueryForExport()
                            ->with('owner')
                            ->orderBy('families.id');

                        return CsvExport::download(
                            'families-'.now()->format('Ymd-His').'.csv',
                            self::csvHeaders(),
                            $query->lazy(500)->map(fn (Family $family): array => self::csvRow($family)),
                        );
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('查看'),
                Tables\Actions\Action::make('disable')
                    ->label('停用家庭')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('停用家庭')
                    ->modalDescription('停用后该家庭在门户与接口的访问将被拒绝。确认停用？')
                    ->visible(fn (Family $record): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES) && $record->disabled_at === null)
                    ->action(function (Family $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                        $admin = Auth::guard('admin')->user();
                        abort_unless($admin instanceof Admin, 403);

                        FamilyService::disableByAdmin($record, $admin, request()->ip());
                        Notification::make()->success()->title('家庭已停用')->send();
                    }),
                Tables\Actions\Action::make('enable')
                    ->label('恢复家庭')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('恢复家庭')
                    ->modalDescription('恢复后该家庭可重新在门户与接口访问。确认恢复？')
                    ->visible(fn (Family $record): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES) && $record->disabled_at !== null)
                    ->action(function (Family $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                        $admin = Auth::guard('admin')->user();
                        abort_unless($admin instanceof Admin, 403);

                        FamilyService::enableByAdmin($record, $admin, request()->ip());
                        Notification::make()->success()->title('家庭已恢复')->send();
                    }),
                Tables\Actions\Action::make('transfer')
                    ->label('转让创建者')
                    ->icon('heroicon-o-arrows-right-left')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES))
                    ->requiresConfirmation()
                    ->modalDescription('转让后新创建者将成为家庭创建者，原创建者保留管理员角色，确认转让？')
                    ->form([
                        Forms\Components\Select::make('user_id')
                            ->label('新创建者')
                            ->options(fn (Family $record): array => $record->members()
                                ->with('user')
                                ->where('user_id', '!=', (int) $record->owner_id)
                                ->orderBy('id')
                                ->get()
                                ->mapWithKeys(fn (FamilyMember $member) => [
                                    (int) $member->user_id => ($member->user?->name ?? '用户 #'.$member->user_id)
                                        .'（'.Labels::role($member->role).'）',
                                ])
                                ->all())
                            ->searchable()
                            ->required()
                            ->exists(
                                'family_members',
                                'user_id',
                                modifyRuleUsing: fn (Exists $rule, Family $record) => $rule
                                    ->where('family_id', (int) $record->id),
                            )
                            ->validationMessages([
                                'required' => '请选择新的家庭创建者',
                                'exists' => '只能选择该家庭现有成员',
                            ]),
                    ])
                    ->modalHeading('转让家庭创建者')
                    ->action(function (Family $record, array $data): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                        $admin = Auth::guard('admin')->user();
                        abort_unless($admin instanceof Admin, 403);

                        try {
                            FamilyService::transferOwnershipByAdmin(
                                $record,
                                (int) $data['user_id'],
                                $admin,
                                request()->ip(),
                            );
                        } catch (BusinessException $e) {
                            Notification::make()->danger()->title('转让失败')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('家庭创建者已转让')->send();
                    }),
                Tables\Actions\Action::make('dissolve')
                    ->label('解散家庭')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('解散家庭')
                    ->modalDescription('解散后该家庭及其账户、分类、流水、预算、成员与附件将被永久删除（审计日志保留），确认解散？')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::DISPOSE_FAMILIES))
                    ->action(function (Family $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::DISPOSE_FAMILIES);
                        $admin = Auth::guard('admin')->user();
                        abort_unless($admin instanceof Admin, 403);

                        try {
                            FamilyService::dissolveByAdmin($record, $admin, request()->ip());
                        } catch (BusinessException $e) {
                            Notification::make()->danger()->title('解散失败')->body($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('家庭已解散')->send();
                    }),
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
                    Infolists\Components\TextEntry::make('family_status')
                        ->label('家庭状态')
                        ->badge()
                        ->state(fn (Family $record): string => $record->disabled_at !== null ? '已停用' : '正常')
                        ->color(fn (Family $record): string => $record->disabled_at !== null ? 'danger' : 'success'),
                    Infolists\Components\TextEntry::make('disabled_at')
                        ->label('停用时间')
                        ->dateTime('Y-m-d H:i:s')
                        ->placeholder('—'),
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

    /**
     * @return array<int, string>
     */
    public static function csvHeaders(): array
    {
        return ['ID', '家庭名称', '创建者', '创建者邮箱', '成员数', '账户数', '流水数', '状态', '创建时间'];
    }

    /**
     * @return array<int, string|int>
     */
    private static function csvRow(Family $family): array
    {
        return [
            (int) $family->id,
            (string) $family->name,
            $family->owner?->name ?? '',
            $family->owner?->email ?? '',
            (int) ($family->members_count ?? 0),
            (int) ($family->accounts_count ?? 0),
            (int) ($family->transactions_count ?? 0),
            $family->disabled_at !== null ? '已停用' : '正常',
            $family->created_at?->format('Y-m-d H:i:s') ?? '',
        ];
    }
}
