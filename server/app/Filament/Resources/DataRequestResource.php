<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DataRequestResource\Pages;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Auth\Models\DataRequest;
use App\Modules\Auth\Services\DataRequestService;
use App\Support\AdminPermissions;
use App\Support\ApiResponse;
use App\Support\BusinessException;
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

class DataRequestResource extends Resource
{
    protected static ?string $model = DataRequest::class;

    protected static ?string $slug = 'data-requests';

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationLabel = '数据申请';

    protected static ?string $modelLabel = '数据申请';

    protected static ?string $pluralModelLabel = '数据申请';

    protected static ?int $navigationSort = 16;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_DATA_REQUESTS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_DATA_REQUESTS);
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
        return parent::getEloquentQuery()->with(['user', 'family', 'handledByAdmin']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('user.name')->label('用户')->placeholder('—'),
                Tables\Columns\TextColumn::make('user.email')->label('用户邮箱')->placeholder('—'),
                Tables\Columns\TextColumn::make('family.name')->label('关联家庭')->placeholder('—'),
                Tables\Columns\TextColumn::make('type')
                    ->label('类型')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => DataRequest::TYPES[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => $state === DataRequest::TYPE_DELETE ? 'danger' : 'info'),
                Tables\Columns\TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => DataRequest::STATUSES[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        DataRequest::STATUS_PENDING => 'warning',
                        DataRequest::STATUS_PROCESSING => 'info',
                        DataRequest::STATUS_COMPLETED => 'success',
                        DataRequest::STATUS_REJECTED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('reason')->label('申请原因')->limit(40)->placeholder('—'),
                Tables\Columns\TextColumn::make('admin_note')->label('管理员备注')->limit(40)->placeholder('—'),
                Tables\Columns\TextColumn::make('handledByAdmin.name')->label('处理人')->placeholder('—'),
                Tables\Columns\TextColumn::make('handled_at')->label('处理时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                Tables\Columns\TextColumn::make('file_path')->label('导出文件')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('提交时间')->dateTime('Y-m-d H:i:s')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label('类型')
                    ->options(DataRequest::TYPES),
                Tables\Filters\SelectFilter::make('status')
                    ->label('状态')
                    ->options(DataRequest::STATUSES),
                Tables\Filters\SelectFilter::make('user_id')
                    ->label('用户')
                    ->options(fn (): array => User::query()
                        ->orderBy('id')
                        ->limit(200)
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('查看'),
                Tables\Actions\Action::make('accept')
                    ->label('受理')
                    ->icon('heroicon-o-check-circle')
                    ->visible(fn (DataRequest $record): bool => $record->status === DataRequest::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->modalHeading('受理数据申请')
                    ->modalDescription('确认受理该数据申请？受理后状态将变为处理中。')
                    ->action(function (DataRequest $record): void {
                        self::handleAction($record, 'accept', []);
                    }),
                Tables\Actions\Action::make('generate_export')
                    ->label('生成导出包')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (DataRequest $record): bool => $record->type === DataRequest::TYPE_EXPORT && $record->isOpen())
                    ->requiresConfirmation()
                    ->modalHeading('生成导出包')
                    ->modalDescription('将生成该用户的资料与家庭账本数据 JSON 导出包，仅申请本人可下载。确认继续？')
                    ->action(function (DataRequest $record): void {
                        self::handleAction($record, 'generate_export', []);
                    }),
                Tables\Actions\Action::make('reject')
                    ->label('驳回')
                    ->icon('heroicon-o-x-circle')
                    ->visible(fn (DataRequest $record): bool => $record->isOpen())
                    ->requiresConfirmation()
                    ->modalHeading('驳回数据申请')
                    ->modalDescription('确认驳回该数据申请？驳回后将记录审计日志。')
                    ->form(self::noteFormSchema('驳回原因', '请填写驳回原因。'))
                    ->fillForm(fn (DataRequest $record): array => [
                        'admin_note' => $record->admin_note ?? '',
                    ])
                    ->action(function (DataRequest $record, array $data): void {
                        self::handleAction($record, 'reject', $data);
                    }),
                Tables\Actions\Action::make('complete')
                    ->label('标记完成')
                    ->icon('heroicon-o-check-badge')
                    ->visible(fn (DataRequest $record): bool => $record->isOpen())
                    ->requiresConfirmation()
                    ->modalHeading('标记申请完成')
                    ->modalDescription('确认将该申请标记为已完成？删除申请不会自动删除任何数据，请在备注中说明人工处理结果。')
                    ->form(self::noteFormSchema('处理结果备注', '删除申请必须填写人工处理结果备注；系统不会自动删除任何数据。导出申请需先生成导出包。'))
                    ->fillForm(fn (DataRequest $record): array => [
                        'admin_note' => $record->admin_note ?? '',
                    ])
                    ->action(function (DataRequest $record, array $data): void {
                        self::handleAction($record, 'complete', $data);
                    }),
            ])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('申请信息')
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('申请 ID'),
                    Infolists\Components\TextEntry::make('user.name')->label('用户')->placeholder('—'),
                    Infolists\Components\TextEntry::make('user.email')->label('用户邮箱')->placeholder('—'),
                    Infolists\Components\TextEntry::make('family.name')->label('关联家庭')->placeholder('—'),
                    Infolists\Components\TextEntry::make('type')
                        ->label('申请类型')
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => DataRequest::TYPES[$state] ?? (string) $state)
                        ->color(fn (?string $state): string => $state === DataRequest::TYPE_DELETE ? 'danger' : 'info'),
                    Infolists\Components\TextEntry::make('status')
                        ->label('状态')
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => DataRequest::STATUSES[$state] ?? (string) $state)
                        ->color(fn (?string $state): string => match ($state) {
                            DataRequest::STATUS_PENDING => 'warning',
                            DataRequest::STATUS_PROCESSING => 'info',
                            DataRequest::STATUS_COMPLETED => 'success',
                            DataRequest::STATUS_REJECTED => 'danger',
                            default => 'gray',
                        }),
                    Infolists\Components\TextEntry::make('reason')
                        ->label('申请原因')
                        ->placeholder('—')
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Infolists\Components\Section::make('处理信息')
                ->schema([
                    Infolists\Components\TextEntry::make('admin_note')
                        ->label('管理员备注')
                        ->placeholder('—')
                        ->columnSpanFull(),
                    Infolists\Components\TextEntry::make('handledByAdmin.name')->label('处理人')->placeholder('—'),
                    Infolists\Components\TextEntry::make('handled_at')->label('处理时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                    Infolists\Components\TextEntry::make('file_path')->label('导出文件路径')->placeholder('—'),
                    Infolists\Components\TextEntry::make('created_at')->label('提交时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i:s'),
                ])
                ->columns(2),
        ]);
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    public static function noteFormSchema(string $label, string $helperText): array
    {
        return [
            Forms\Components\Textarea::make('admin_note')
                ->label($label)
                ->rows(4)
                ->maxLength(2000)
                ->helperText($helperText)
                ->validationMessages([
                    'max' => '管理员备注不能超过 2000 个字符',
                ]),
        ];
    }

    public static function handleAction(DataRequest $record, string $action, array $data): void
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_DATA_REQUESTS);
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $note = isset($data['admin_note']) ? (string) $data['admin_note'] : null;
        $ip = request()->ip();

        try {
            $successTitle = match ($action) {
                'accept' => '申请已受理',
                'reject' => '申请已驳回',
                'complete' => '申请已标记完成',
                'generate_export' => '导出包已生成',
                default => '操作成功',
            };

            match ($action) {
                'accept' => DataRequestService::accept($record, $admin, $note, $ip),
                'reject' => DataRequestService::reject($record, $admin, $note, $ip),
                'complete' => DataRequestService::complete($record, $admin, $note, $ip),
                'generate_export' => DataRequestService::generateExport($record, $admin, $ip),
                default => throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '不支持的操作', 422),
            };
        } catch (BusinessException $e) {
            Notification::make()->danger()->title('操作失败')->body($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($successTitle)->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDataRequests::route('/'),
            'view' => Pages\ViewDataRequest::route('/{record}'),
        ];
    }
}
