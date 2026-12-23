<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CategoryTemplateResource\Pages;
use App\Modules\Ledger\Models\CategoryTemplate;
use App\Support\AdminPermissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CategoryTemplateResource extends Resource
{
    protected static ?string $model = CategoryTemplate::class;

    protected static ?string $slug = 'category-templates';

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = '分类模板';

    protected static ?string $modelLabel = '分类模板';

    protected static ?string $pluralModelLabel = '分类模板';

    protected static ?int $navigationSort = 14;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);
    }

    public static function canCreate(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);
    }

    public static function canEdit(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);
    }

    public static function canDelete(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);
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
            Forms\Components\Section::make('模板信息')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->label('分类名称')
                        ->required()
                        ->maxLength(100)
                        ->placeholder('例如：餐饮')
                        ->validationMessages([
                            'required' => '请输入分类名称',
                            'max' => '分类名称不能超过 100 个字符',
                        ]),
                    Forms\Components\Select::make('type')
                        ->label('分类类型')
                        ->options(CategoryTemplate::TYPES)
                        ->default(CategoryTemplate::TYPE_EXPENSE)
                        ->required()
                        ->in(array_keys(CategoryTemplate::TYPES))
                        ->validationMessages([
                            'required' => '请选择分类类型',
                            'in' => '分类类型无效',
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
                    Forms\Components\Toggle::make('is_active')
                        ->label('启用')
                        ->helperText('仅启用的模板会在新建家庭时生成默认分类。')
                        ->default(true),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('name')->label('分类名称')->searchable()->limit(40),
                Tables\Columns\TextColumn::make('type')
                    ->label('类型')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => CategoryTemplate::TYPES[$state] ?? (string) $state)
                    ->color(fn (?string $state): string => $state === CategoryTemplate::TYPE_INCOME ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('sort')->label('排序')->sortable(),
                Tables\Columns\TextColumn::make('is_active')
                    ->label('状态')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? '启用' : '停用')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('updated_at')->label('更新时间')->dateTime('Y-m-d H:i')->sortable(),
            ])
            ->defaultSort('sort', 'asc')
            ->reorderable('sort')
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label('类型')
                    ->options(CategoryTemplate::TYPES),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('状态')
                    ->trueLabel('启用')
                    ->falseLabel('停用')
                    ->placeholder('全部'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('编辑')
                    ->visible(fn (CategoryTemplate $record): bool => self::canEdit($record)),
                Tables\Actions\Action::make('toggleActive')
                    ->label(fn (CategoryTemplate $record): string => $record->is_active ? '停用' : '启用')
                    ->icon(fn (CategoryTemplate $record): string => $record->is_active ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                    ->color(fn (CategoryTemplate $record): string => $record->is_active ? 'warning' : 'success')
                    ->visible(fn (CategoryTemplate $record): bool => self::canEdit($record))
                    ->action(function (CategoryTemplate $record): void {
                        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_CATEGORY_TEMPLATES);
                        $record->is_active = ! $record->is_active;
                        $record->save();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->label('删除')
                    ->requiresConfirmation()
                    ->modalHeading('删除分类模板')
                    ->modalDescription('删除后模板将从模板列表移除，不影响已有家庭分类，确认删除？')
                    ->visible(fn (CategoryTemplate $record): bool => self::canDelete($record)),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategoryTemplates::route('/'),
            'create' => Pages\CreateCategoryTemplate::route('/create'),
            'edit' => Pages\EditCategoryTemplate::route('/{record}/edit'),
        ];
    }
}
