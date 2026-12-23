<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FeedbackResource\Pages;
use App\Models\Admin;
use App\Modules\Notification\Models\Feedback;
use App\Modules\Notification\Services\FeedbackService;
use App\Support\AdminPermissions;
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

class FeedbackResource extends Resource
{
    protected static ?string $model = Feedback::class;

    protected static ?string $slug = 'feedbacks';

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = '反馈管理';

    protected static ?string $modelLabel = '反馈';

    protected static ?string $pluralModelLabel = '反馈管理';

    protected static ?int $navigationSort = 13;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_FEEDBACKS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_FEEDBACKS);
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
        return parent::getEloquentQuery()->with(['user', 'family', 'repliedByAdmin']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('user.name')->label('用户')->placeholder('—'),
                Tables\Columns\TextColumn::make('user.email')->label('用户邮箱')->placeholder('—'),
                Tables\Columns\TextColumn::make('family.name')->label('家庭')->placeholder('—'),
                Tables\Columns\TextColumn::make('subject')->label('主题')->searchable()->limit(40),
                Tables\Columns\TextColumn::make('content')->label('内容')->limit(40),
                Tables\Columns\TextColumn::make('contact')->label('联系方式')->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Feedback::STATUSES[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => match ($state) {
                        Feedback::STATUS_PENDING => 'warning',
                        Feedback::STATUS_PROCESSING => 'info',
                        Feedback::STATUS_RESOLVED => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('repliedByAdmin.name')->label('回复管理员')->placeholder('—'),
                Tables\Columns\TextColumn::make('replied_at')->label('回复时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')->label('提交时间')->dateTime('Y-m-d H:i:s')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('状态')
                    ->options(Feedback::STATUSES),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->label('查看'),
                Tables\Actions\Action::make('reply')
                    ->label('回复')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::MANAGE_FEEDBACKS))
                    ->form(self::replyFormSchema())
                    ->fillForm(fn (Feedback $record): array => [
                        'status' => $record->status,
                        'admin_reply' => $record->admin_reply ?? '',
                    ])
                    ->modalHeading('回复反馈')
                    ->action(function (Feedback $record, array $data): void {
                        self::handleReply($record, $data);
                    }),
            ])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('反馈信息')
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('反馈 ID'),
                    Infolists\Components\TextEntry::make('user.name')->label('用户')->placeholder('—'),
                    Infolists\Components\TextEntry::make('user.email')->label('用户邮箱')->placeholder('—'),
                    Infolists\Components\TextEntry::make('family.name')->label('家庭')->placeholder('—'),
                    Infolists\Components\TextEntry::make('subject')->label('主题'),
                    Infolists\Components\TextEntry::make('contact')->label('联系方式')->placeholder('—'),
                    Infolists\Components\TextEntry::make('status')
                        ->label('状态')
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => Feedback::STATUSES[$state] ?? (string) $state)
                        ->color(fn (?string $state): string => match ($state) {
                            Feedback::STATUS_PENDING => 'warning',
                            Feedback::STATUS_PROCESSING => 'info',
                            Feedback::STATUS_RESOLVED => 'success',
                            default => 'gray',
                        }),
                    Infolists\Components\TextEntry::make('created_at')->label('提交时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('content')
                        ->label('反馈内容')
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Infolists\Components\Section::make('回复信息')
                ->schema([
                    Infolists\Components\TextEntry::make('admin_reply')
                        ->label('管理员回复')
                        ->placeholder('暂未回复')
                        ->columnSpanFull(),
                    Infolists\Components\TextEntry::make('repliedByAdmin.name')->label('回复管理员')->placeholder('—'),
                    Infolists\Components\TextEntry::make('replied_at')->label('回复时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                    Infolists\Components\TextEntry::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i:s'),
                ])
                ->columns(2),
        ]);
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    public static function replyFormSchema(): array
    {
        return [
            Forms\Components\Select::make('status')
                ->label('状态')
                ->options(Feedback::STATUSES)
                ->required()
                ->in(array_keys(Feedback::STATUSES))
                ->validationMessages([
                    'required' => '请选择反馈状态',
                    'in' => '反馈状态无效',
                ]),
            Forms\Components\Textarea::make('admin_reply')
                ->label('回复内容')
                ->required()
                ->rows(5)
                ->maxLength(2000)
                ->validationMessages([
                    'required' => '请输入回复内容',
                    'max' => '回复内容不能超过 2000 个字符',
                ]),
        ];
    }

    public static function handleReply(Feedback $record, array $data): void
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_FEEDBACKS);
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        try {
            FeedbackService::reply(
                $record,
                $admin,
                (string) ($data['status'] ?? ''),
                (string) ($data['admin_reply'] ?? ''),
                request()->ip(),
            );
        } catch (BusinessException $e) {
            Notification::make()->danger()->title('回复失败')->body($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('反馈已回复')->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFeedbacks::route('/'),
            'view' => Pages\ViewFeedback::route('/{record}'),
        ];
    }
}
