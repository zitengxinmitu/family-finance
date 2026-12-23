<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MessageResource\Pages;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Notification\Models\Message;
use App\Support\AdminPermissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static ?string $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $navigationLabel = '消息管理';

    protected static ?string $modelLabel = '消息';

    protected static ?string $pluralModelLabel = '消息管理';

    protected static ?int $navigationSort = 12;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_MESSAGES);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_MESSAGES);
    }

    public static function canCreate(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_MESSAGES);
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
            ->with(['targetFamily', 'targetUser', 'admin'])
            ->withCount([
                'userMessages as read_count' => fn (Builder $query) => $query->whereNotNull('read_at'),
            ]);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('发送站内消息')
                    ->description('保存后按发送对象生成用户站内消息，已发送内容不可修改。')
                    ->schema([
                        Forms\Components\TextInput::make('title')
                            ->label('标题')
                            ->required()
                            ->maxLength(100)
                            ->validationMessages([
                                'required' => '请输入消息标题',
                                'max' => '消息标题不能超过 100 个字符',
                            ]),
                        Forms\Components\Textarea::make('content')
                            ->label('内容')
                            ->required()
                            ->rows(6)
                            ->maxLength(2000)
                            ->validationMessages([
                                'required' => '请输入消息内容',
                                'max' => '消息内容不能超过 2000 个字符',
                            ])
                            ->columnSpanFull(),
                        Forms\Components\Select::make('target_type')
                            ->label('发送对象')
                            ->options(Message::TARGETS)
                            ->default(Message::TARGET_ALL)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                if ($state !== Message::TARGET_FAMILY) {
                                    $set('target_family_id', null);
                                }

                                if ($state !== Message::TARGET_USER) {
                                    $set('target_user_id', null);
                                }
                            })
                            ->validationMessages([
                                'required' => '请选择发送对象',
                            ]),
                        Forms\Components\Select::make('target_family_id')
                            ->label('指定家庭')
                            ->options(fn (): array => Family::query()->orderBy('id')->pluck('name', 'id')->all())
                            ->searchable()
                            ->visible(fn (Get $get): bool => $get('target_type') === Message::TARGET_FAMILY)
                            ->required(fn (Get $get): bool => $get('target_type') === Message::TARGET_FAMILY)
                            ->dehydrated(fn (Get $get): bool => $get('target_type') === Message::TARGET_FAMILY)
                            ->exists('families', 'id')
                            ->validationMessages([
                                'required' => '请选择家庭',
                                'exists' => '所选家庭不存在',
                            ]),
                        Forms\Components\Select::make('target_user_id')
                            ->label('指定用户')
                            ->options(fn (): array => User::query()
                                ->orderBy('id')
                                ->get()
                                ->mapWithKeys(fn (User $user): array => [
                                    (int) $user->id => $user->email !== null && $user->email !== ''
                                        ? $user->name.'（'.$user->email.'）'
                                        : $user->name,
                                ])
                                ->all())
                            ->searchable()
                            ->visible(fn (Get $get): bool => $get('target_type') === Message::TARGET_USER)
                            ->required(fn (Get $get): bool => $get('target_type') === Message::TARGET_USER)
                            ->dehydrated(fn (Get $get): bool => $get('target_type') === Message::TARGET_USER)
                            ->exists('users', 'id')
                            ->validationMessages([
                                'required' => '请选择用户',
                                'exists' => '所选用户不存在',
                            ]),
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
                Tables\Columns\TextColumn::make('target_label')
                    ->label('发送对象')
                    ->state(fn (Message $record): string => $record->targetLabel()),
                Tables\Columns\TextColumn::make('recipients_count')->label('接收人数')->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('read_count')->label('已读人数')->alignEnd(),
                Tables\Columns\TextColumn::make('admin.name')->label('发送人')->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')->label('发送时间')->dateTime('Y-m-d H:i:s')->sortable(),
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
            Infolists\Components\Section::make('消息信息（只读）')
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('消息 ID'),
                    Infolists\Components\TextEntry::make('title')->label('标题'),
                    Infolists\Components\TextEntry::make('target_label')
                        ->label('发送对象')
                        ->state(fn (Message $record): string => $record->targetLabel()),
                    Infolists\Components\TextEntry::make('recipients_count')->label('接收人数'),
                    Infolists\Components\TextEntry::make('read_count')->label('已读人数'),
                    Infolists\Components\TextEntry::make('admin.name')->label('发送人')->placeholder('—'),
                    Infolists\Components\TextEntry::make('created_at')->label('发送时间')->dateTime('Y-m-d H:i:s'),
                    Infolists\Components\TextEntry::make('content')
                        ->label('内容')
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Infolists\Components\Section::make('接收明细（只读）')
                ->schema([
                    Infolists\Components\TextEntry::make('recipients_summary')
                        ->label('接收用户与已读状态')
                        ->state(function (Message $record): string {
                            $rows = $record->userMessages()
                                ->with('user')
                                ->orderBy('id')
                                ->get();

                            if ($rows->isEmpty()) {
                                return '暂无接收人';
                            }

                            return $rows
                                ->map(fn ($item) => ($item->user?->name ?? '用户 #'.$item->user_id)
                                    .'（'.($item->read_at !== null ? '已读' : '未读').'）')
                                ->implode('；');
                        })
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMessages::route('/'),
            'create' => Pages\CreateMessage::route('/create'),
            'view' => Pages\ViewMessage::route('/{record}'),
        ];
    }
}
