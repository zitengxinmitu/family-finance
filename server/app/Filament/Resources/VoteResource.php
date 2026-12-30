<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VoteResource\Pages;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Models\VoteOption;
use App\Modules\Vote\Services\VoteService;
use App\Support\AdminPermissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VoteResource extends Resource
{
    protected static ?string $model = Vote::class;

    protected static ?string $navigationIcon = 'heroicon-o-hand-thumb-up';

    protected static ?string $navigationLabel = '家庭投票';

    protected static ?string $modelLabel = '投票';

    protected static ?string $pluralModelLabel = '家庭投票';

    protected static ?int $navigationSort = 18;

    public static function canViewAny(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_VOTES);
    }

    public static function canView(Model $record): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_VOTES);
    }

    public static function canCreate(): bool
    {
        return AdminPermissions::can(AdminPermissions::CREATE_VOTES);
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

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('投票信息')
                ->schema([
                    Forms\Components\Select::make('family_id')
                        ->label('家庭')
                        ->relationship('family', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->exists('families', 'id')
                        ->placeholder('请选择家庭')
                        ->validationMessages([
                            'required' => '请选择家庭',
                            'exists' => '所选家庭不存在',
                        ]),
                    Forms\Components\TextInput::make('question')
                        ->label('投票问题')
                        ->required()
                        ->maxLength(100)
                        ->placeholder('例如：周末家庭聚餐去哪')
                        ->validationMessages([
                            'required' => '请输入投票问题',
                            'max' => '投票问题不能超过 100 字',
                        ]),
                    Forms\Components\Textarea::make('description')
                        ->label('投票说明（可选）')
                        ->rows(4)
                        ->maxLength(500)
                        ->placeholder('补充背景或说明')
                        ->validationMessages([
                            'max' => '投票说明不能超过 500 字',
                        ])
                        ->columnSpanFull(),
                    Forms\Components\Repeater::make('options')
                        ->label('投票选项（2–10 个）')
                        ->schema([
                            Forms\Components\TextInput::make('label')
                                ->label('选项内容')
                                ->required()
                                ->maxLength(VoteService::MAX_OPTION_LENGTH)
                                ->placeholder('例如：火锅')
                                ->validationMessages([
                                    'required' => '选项不能为空',
                                    'max' => '选项不能超过 50 字',
                                ])
                                ->rule(function (): \Closure {
                                    return function (string $attribute, $value, \Closure $fail): void {
                                        if ((string) $value !== '' && trim((string) $value) === '') {
                                            $fail('选项不能为空');
                                        }
                                    };
                                }),
                        ])
                        ->defaultItems(VoteService::MIN_OPTIONS)
                        ->minItems(VoteService::MIN_OPTIONS)
                        ->maxItems(VoteService::MAX_OPTIONS)
                        ->addActionLabel('添加选项')
                        ->reorderable()
                        ->validationMessages([
                            'array' => '投票选项格式不正确',
                            'min' => '至少需要 2 个选项',
                            'max' => '最多只能设置 10 个选项',
                        ])
                        ->rule(function (): \Closure {
                            return function (string $attribute, $value, \Closure $fail): void {
                                if (! is_array($value)) {
                                    return;
                                }

                                $seen = [];
                                foreach ($value as $item) {
                                    $label = is_array($item)
                                        ? trim((string) ($item['label'] ?? ''))
                                        : trim((string) $item);

                                    if ($label === '') {
                                        continue;
                                    }

                                    $normalized = mb_strtolower($label);
                                    if (isset($seen[$normalized])) {
                                        $fail('选项不能重复');
                                        return;
                                    }
                                    $seen[$normalized] = true;
                                }
                            };
                        })
                        ->columnSpanFull(),
                    Forms\Components\DateTimePicker::make('ends_at')
                        ->label('截止时间（可选）')
                        ->seconds(false)
                        ->after('now')
                        ->helperText('不填写表示不设截止时间；填写时必须晚于当前时间。')
                        ->validationMessages([
                            'date' => '截止时间格式不正确',
                            'after' => '截止时间必须晚于当前时间',
                        ]),
                ])
                ->columns(2),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'family',
                'creator',
                'adminCreator',
                'options' => fn ($query) => $query->withCount('ballots'),
            ])
            ->withCount('ballots');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('ID')->sortable(),
                Tables\Columns\TextColumn::make('family.name')->label('家庭名称')->placeholder('—'),
                Tables\Columns\TextColumn::make('question')->label('投票问题')->searchable(),
                Tables\Columns\TextColumn::make('options_overview')
                    ->label('选项概览')
                    ->state(function (Vote $record): string {
                        $parts = $record->options
                            ->map(fn (VoteOption $option): string => sprintf('%s %d', $option->label, (int) $option->ballots_count))
                            ->all();

                        return $parts !== [] ? implode(' / ', $parts) : '—';
                    })
                    ->wrap(),
                Tables\Columns\TextColumn::make('total_ballots')
                    ->label('总票数')
                    ->state(fn (Vote $record): int => (int) $record->ballots_count),
                Tables\Columns\TextColumn::make('status')
                    ->label('状态')
                    ->badge()
                    ->state(fn (Vote $record): string => VoteService::isClosed($record) ? '已结束' : '进行中')
                    ->color(fn (string $state): string => $state === '进行中' ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('creator_display')
                    ->label('发起人')
                    ->state(fn (Vote $record): string => $record->isPlatformCreated()
                        ? '平台运营'
                        : ($record->creator?->name ?? '—')),
                Tables\Columns\TextColumn::make('created_at')->label('发起时间')->dateTime('Y-m-d H:i:s')->sortable(),
                Tables\Columns\TextColumn::make('ends_at')->label('结束时间')->dateTime('Y-m-d H:i:s')->placeholder('—')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->searchPlaceholder('搜索投票问题')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('状态')
                    ->options([
                        Vote::STATUS_OPEN => '进行中',
                        Vote::STATUS_CLOSED => '已结束',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $status = $data['value'] ?? null;

                        if ($status === Vote::STATUS_OPEN) {
                            return $query->whereNull('votes.closed_at')
                                ->where(function (Builder $builder): void {
                                    $builder->whereNull('votes.ends_at')
                                        ->orWhere('votes.ends_at', '>', now());
                                });
                        }

                        if ($status === Vote::STATUS_CLOSED) {
                            return $query->where(function (Builder $builder): void {
                                $builder->whereNotNull('votes.closed_at')
                                    ->orWhere(function (Builder $inner): void {
                                        $inner->whereNotNull('votes.ends_at')
                                            ->where('votes.ends_at', '<=', now());
                                    });
                            });
                        }

                        return $query;
                    }),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVotes::route('/'),
            'create' => Pages\CreateVote::route('/create'),
        ];
    }
}
