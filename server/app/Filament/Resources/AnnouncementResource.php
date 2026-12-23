<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AnnouncementResource\Pages;
use App\Models\Admin;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Services\AnnouncementService;
use App\Support\AdminPermissions;
use App\Support\DateHelper;
use App\Support\Labels;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = '系统公告';

    protected static ?string $modelLabel = '公告';

    protected static ?string $pluralModelLabel = '公告';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_ANNOUNCEMENTS);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_ANNOUNCEMENTS);
    }

    public static function canCreate(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_ANNOUNCEMENTS);
    }

    public static function canEdit(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_ANNOUNCEMENTS);
    }

    public static function canDelete(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_ANNOUNCEMENTS);
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canReplicate(Model $record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('公告内容')
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->label('公告标题')
                        ->required()
                        ->maxLength(100)
                        ->placeholder('最多 100 个字符')
                        ->validationMessages([
                            'required' => '请输入公告标题',
                            'max' => '公告标题不能超过 100 个字符',
                        ])
                        ->columnSpanFull(),
                    Forms\Components\Select::make('family_id')
                        ->label('可见范围')
                        ->relationship('family', 'name')
                        ->nullable()
                        ->searchable()
                        ->preload()
                        ->exists('families', 'id')
                        ->placeholder('全员公告（所有家庭可见）')
                        ->helperText('留空表示全员公告；选择家庭则仅该家庭成员可见。')
                        ->validationMessages([
                            'exists' => '所选家庭不存在',
                        ]),
                    Forms\Components\RichEditor::make('content')
                        ->label('公告内容')
                        ->required()
                        ->placeholder('请输入公告正文')
                        ->validationMessages([
                            'required' => '请输入公告内容',
                        ])
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('title')->label('标题')->searchable()->limit(40),
                Tables\Columns\TextColumn::make('family.name')->label('范围')->placeholder('全员')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Labels::announcementStatus($state))
                    ->color(fn (?string $state): string => $state === Announcement::STATUS_PUBLISHED ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('published_at')->label('发布时间')->dateTime('Y-m-d H:i')->placeholder('—')->sortable(),
                Tables\Columns\TextColumn::make('read_count')
                    ->label('已读人数')
                    ->sortable()
                    ->formatStateUsing(fn ($state): string => (string) (int) $state),
                Tables\Columns\TextColumn::make('read_rate')
                    ->label('阅读率')
                    ->state(fn (Announcement $record): string => AnnouncementService::readRateLabel($record)),
                Tables\Columns\TextColumn::make('admin.name')->label('创建人')->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')->label('创建时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('状态')
                    ->options(Announcement::STATUSES),
                Tables\Filters\SelectFilter::make('scope')
                    ->label('范围')
                    ->options([
                        'global' => '全员公告',
                        'family' => '家庭公告',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        return $query
                            ->when($value === 'global', fn (Builder $builder) => $builder->whereNull('family_id'))
                            ->when($value === 'family', fn (Builder $builder) => $builder->whereNotNull('family_id'));
                    }),
                Tables\Filters\Filter::make('keyword')
                    ->label('关键词')
                    ->form([
                        Forms\Components\TextInput::make('q')
                            ->label('关键词')
                            ->placeholder('标题 / 内容'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $keyword = trim((string) ($data['q'] ?? ''));

                        return $query->when($keyword !== '', function (Builder $builder) use ($keyword) {
                            $builder->where(function (Builder $inner) use ($keyword) {
                                $inner->where('title', 'like', '%'.$keyword.'%')
                                    ->orWhere('content', 'like', '%'.$keyword.'%');
                            });
                        });
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('编辑')
                    ->visible(fn (Announcement $record): bool => self::canEdit($record)),
                Tables\Actions\Action::make('publish')
                    ->label('发布')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Announcement $record): bool => self::canEdit($record) && $record->status !== Announcement::STATUS_PUBLISHED)
                    ->requiresConfirmation()
                    ->modalHeading('发布公告')
                    ->modalDescription('发布后门户与小程序将可见，确定发布吗？')
                    ->action(function (Announcement $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ANNOUNCEMENTS);
                        $record->status = Announcement::STATUS_PUBLISHED;
                        $record->published_at = now();
                        $record->save();

                        self::recordAudit($record, 'announcement.publish', [
                            'title' => $record->title,
                            'family_id' => $record->family_id,
                            'status' => $record->status,
                            'published_at' => DateHelper::iso($record->published_at),
                        ]);

                        Notification::make()->success()->title('公告已发布')->send();
                    }),
                Tables\Actions\Action::make('unpublish')
                    ->label('下架')
                    ->icon('heroicon-o-arrow-uturn-down')
                    ->color('warning')
                    ->visible(fn (Announcement $record): bool => self::canEdit($record) && $record->status === Announcement::STATUS_PUBLISHED)
                    ->requiresConfirmation()
                    ->modalHeading('下架公告')
                    ->modalDescription('下架后门户与小程序将不再展示，确定下架吗？')
                    ->action(function (Announcement $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ANNOUNCEMENTS);
                        $record->status = Announcement::STATUS_DRAFT;
                        $record->published_at = null;
                        $record->save();

                        self::recordAudit($record, 'announcement.unpublish', [
                            'title' => $record->title,
                            'family_id' => $record->family_id,
                            'status' => $record->status,
                        ]);

                        Notification::make()->success()->title('公告已下架')->send();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->label('删除')
                    ->requiresConfirmation()
                    ->modalHeading('删除公告')
                    ->modalDescription('删除后该公告将无法恢复，确认删除？')
                    ->visible(fn (Announcement $record): bool => self::canDelete($record))
                    ->using(function (Announcement $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_ANNOUNCEMENTS);
                        $announcementId = (int) $record->id;
                        $familyId = $record->family_id;
                        $snapshot = [
                            'title' => $record->title,
                            'family_id' => $record->family_id,
                            'status' => $record->status,
                        ];

                        $record->delete();

                        self::recordAuditById($announcementId, $familyId, 'announcement.delete', $snapshot);
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['family', 'admin'])
            ->withCount('reads as read_count');
    }

    public static function recordAudit(Announcement $announcement, string $action, array $changes): void
    {
        self::recordAuditById((int) $announcement->id, $announcement->family_id, $action, $changes);
    }

    public static function recordAuditById(int $announcementId, ?int $familyId, string $action, array $changes): void
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin instanceof Admin) {
            return;
        }

        AuditLogService::recordAdmin(
            $admin,
            $action,
            'announcement',
            $announcementId,
            $changes,
            $familyId,
            request()->ip(),
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAnnouncements::route('/'),
            'create' => Pages\CreateAnnouncement::route('/create'),
            'edit' => Pages\EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
