<?php

namespace App\Filament\Resources;

use App\Filament\Resources\HelpArticleResource\Pages;
use App\Modules\Notification\Models\HelpArticle;
use App\Modules\Notification\Services\HelpArticleService;
use App\Support\AdminPermissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class HelpArticleResource extends Resource
{
    protected static ?string $model = HelpArticle::class;

    protected static ?string $slug = 'help-articles';

    protected static ?string $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?string $navigationLabel = '帮助文章';

    protected static ?string $modelLabel = '帮助文章';

    protected static ?string $pluralModelLabel = '帮助文章';

    protected static ?int $navigationSort = 15;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_HELP_ARTICLES);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_HELP_ARTICLES);
    }

    public static function canCreate(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_HELP_ARTICLES);
    }

    public static function canEdit(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_HELP_ARTICLES);
    }

    public static function canDelete(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_HELP_ARTICLES);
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
            Forms\Components\Section::make('文章信息')
                ->schema([
                    Forms\Components\TextInput::make('title')
                        ->label('文章标题')
                        ->required()
                        ->maxLength(200)
                        ->placeholder('最多 200 个字符')
                        ->validationMessages([
                            'required' => '请输入文章标题',
                            'max' => '文章标题不能超过 200 个字符',
                        ]),
                    Forms\Components\TextInput::make('category')
                        ->label('文章分类')
                        ->required()
                        ->maxLength(50)
                        ->placeholder('例如：账户与流水')
                        ->validationMessages([
                            'required' => '请输入文章分类',
                            'max' => '文章分类不能超过 50 个字符',
                        ]),
                    Forms\Components\TextInput::make('sort')
                        ->label('排序')
                        ->numeric()
                        ->integer()
                        ->default(0)
                        ->helperText('数值越小越靠前。')
                        ->validationMessages([
                            'numeric' => '排序必须为数字',
                            'integer' => '排序必须为整数',
                        ]),
                    Forms\Components\Toggle::make('is_published')
                        ->label('发布状态')
                        ->helperText('开启后门户帮助中心可见。')
                        ->default(false),
                    Forms\Components\DateTimePicker::make('published_at')
                        ->label('发布时间')
                        ->seconds(false)
                        ->helperText('开启发布且留空时自动填充当前时间；填写未来时间则到期后可见。'),
                    Forms\Components\RichEditor::make('content')
                        ->label('文章内容')
                        ->required()
                        ->placeholder('请输入帮助文章正文')
                        ->validationMessages([
                            'required' => '请输入文章内容',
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
                Tables\Columns\TextColumn::make('category')->label('分类')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('sort')->label('排序')->sortable(),
                Tables\Columns\TextColumn::make('is_published')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? '已发布' : '草稿')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('published_at')->label('发布时间')->dateTime('Y-m-d H:i')->placeholder('—')->sortable(),
                Tables\Columns\TextColumn::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('sort', 'asc')
            ->reorderable('sort')
            ->filters([
                Tables\Filters\SelectFilter::make('category')
                    ->label('分类')
                    ->options(fn (): array => HelpArticle::query()
                        ->orderBy('category')
                        ->distinct()
                        ->pluck('category')
                        ->filter(fn ($category): bool => trim((string) $category) !== '')
                        ->mapWithKeys(fn ($category): array => [(string) $category => (string) $category])
                        ->all()),
                Tables\Filters\TernaryFilter::make('is_published')
                    ->label('状态')
                    ->trueLabel('已发布')
                    ->falseLabel('草稿')
                    ->placeholder('全部'),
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
                    ->visible(fn (HelpArticle $record): bool => self::canEdit($record)),
                Tables\Actions\Action::make('publish')
                    ->label('发布')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (HelpArticle $record): bool => self::canEdit($record) && ! $record->is_published)
                    ->requiresConfirmation()
                    ->modalHeading('发布帮助文章')
                    ->modalDescription('发布后门户帮助中心将可见，确定发布吗？')
                    ->action(function (HelpArticle $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_HELP_ARTICLES);
                        $record->is_published = true;
                        $record->published_at = now();
                        $record->save();

                        Notification::make()->success()->title('文章已发布')->send();
                    }),
                Tables\Actions\Action::make('unpublish')
                    ->label('下架')
                    ->icon('heroicon-o-arrow-uturn-down')
                    ->color('warning')
                    ->visible(fn (HelpArticle $record): bool => self::canEdit($record) && $record->is_published)
                    ->requiresConfirmation()
                    ->modalHeading('下架帮助文章')
                    ->modalDescription('下架后门户帮助中心将不再展示，确定下架吗？')
                    ->action(function (HelpArticle $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_HELP_ARTICLES);
                        $record->is_published = false;
                        $record->published_at = null;
                        $record->save();

                        Notification::make()->success()->title('文章已下架')->send();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->label('删除')
                    ->requiresConfirmation()
                    ->modalHeading('删除帮助文章')
                    ->modalDescription('删除后该帮助文章将无法恢复，确认删除？')
                    ->visible(fn (HelpArticle $record): bool => self::canDelete($record))
                    ->using(function (HelpArticle $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_HELP_ARTICLES);
                        $record->delete();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHelpArticles::route('/'),
            'create' => Pages\CreateHelpArticle::route('/create'),
            'edit' => Pages\EditHelpArticle::route('/{record}/edit'),
        ];
    }
}
