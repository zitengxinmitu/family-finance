<?php

namespace App\Filament\Pages;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use App\Support\DateHelper;
use App\Support\Labels;
use App\Support\Money;
use Carbon\Carbon;
use Closure;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Exists;

class AdminBookkeeping extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?string $navigationLabel = '代记账';

    protected static ?string $title = '代记账';

    protected static ?int $navigationSort = 6;

    protected static string $view = 'filament.pages.admin-bookkeeping';

    protected static ?string $slug = 'bookkeeping';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return AdminPermissions::can(AdminPermissions::BOOKKEEPING);
    }

    public function mount(): void
    {
        $familyId = request()->integer('family_id');
        $family = $familyId > 0 ? Family::query()->find($familyId) : null;

        $this->form->fill([
            'family_id' => $family?->id,
            'type' => Transaction::TYPE_EXPENSE,
            'amount_yuan' => null,
            'account_id' => null,
            'category_id' => null,
            'member_id' => $family?->owner_id,
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'note' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('新增收支流水')
                    ->description('仅支持新增收入/支出流水；保存后不会在运营后台提供修改或删除入口。')
                    ->schema([
                        Forms\Components\Select::make('family_id')
                            ->label('家庭')
                            ->options(fn () => Family::query()->orderBy('id')->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $set('account_id', null);
                                $set('category_id', null);
                                $set('member_id', $state ? Family::query()->whereKey($state)->value('owner_id') : null);
                            })
                            ->exists('families', 'id')
                            ->validationMessages([
                                'required' => '请选择家庭',
                                'exists' => '所选家庭不存在',
                            ]),
                        Forms\Components\Select::make('type')
                            ->label('收支类型')
                            ->options([
                                Transaction::TYPE_EXPENSE => '支出',
                                Transaction::TYPE_INCOME => '收入',
                            ])
                            ->default(Transaction::TYPE_EXPENSE)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('category_id', null))
                            ->in([Transaction::TYPE_EXPENSE, Transaction::TYPE_INCOME])
                            ->validationMessages([
                                'required' => '请选择收支类型',
                                'in' => '收支类型仅支持收入或支出',
                            ]),
                        Forms\Components\TextInput::make('amount_yuan')
                            ->label('金额（元）')
                            ->prefix('¥')
                            ->placeholder('0.00')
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
                            ->options(fn (Get $get) => Account::query()
                                ->where('family_id', (int) $get('family_id'))
                                ->where('archived', false)
                                ->orderBy('sort')
                                ->orderBy('id')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->exists(
                                'accounts',
                                'id',
                                modifyRuleUsing: fn (Exists $rule, Get $get) => $rule
                                    ->where('family_id', (int) $get('family_id'))
                                    ->where('archived', 0),
                            )
                            ->validationMessages([
                                'required' => '请选择账户',
                                'exists' => '账户不存在、不属于所选家庭或已归档',
                            ]),
                        Forms\Components\Select::make('category_id')
                            ->label('分类')
                            ->options(fn (Get $get) => Category::query()
                                ->where('family_id', (int) $get('family_id'))
                                ->where('type', (string) $get('type'))
                                ->where('archived', false)
                                ->orderBy('sort')
                                ->orderBy('id')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->exists(
                                'categories',
                                'id',
                                modifyRuleUsing: fn (Exists $rule, Get $get) => $rule
                                    ->where('family_id', (int) $get('family_id'))
                                    ->where('archived', 0),
                            )
                            ->rule(fn (Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($get): void {
                                if (blank($value)) {
                                    return;
                                }

                                $category = Category::query()
                                    ->where('family_id', (int) $get('family_id'))
                                    ->find((int) $value);

                                if ($category !== null && $category->type !== (string) $get('type')) {
                                    $fail('分类类型与收支类型不一致');
                                }
                            })
                            ->validationMessages([
                                'required' => '请选择分类',
                                'exists' => '分类不存在或不属于所选家庭',
                            ]),
                        Forms\Components\Select::make('member_id')
                            ->label('成员')
                            ->helperText('默认选择家庭创建者，可切换为所选家庭的其他成员。')
                            ->options(fn (Get $get) => User::query()
                                ->whereHas('memberships', fn ($query) => $query->where('family_id', (int) $get('family_id')))
                                ->orderBy('id')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->exists(
                                'family_members',
                                'user_id',
                                modifyRuleUsing: fn (Exists $rule, Get $get) => $rule
                                    ->where('family_id', (int) $get('family_id')),
                            )
                            ->validationMessages([
                                'required' => '请选择成员',
                                'exists' => '成员不存在或不属于所选家庭',
                            ]),
                        Forms\Components\DateTimePicker::make('occurred_at')
                            ->label('发生时间')
                            ->required()
                            ->seconds(false)
                            ->rule(fn (): Closure => function (string $attribute, $value, Closure $fail): void {
                                if (blank($value)) {
                                    return;
                                }

                                try {
                                    $occurredAt = $value instanceof \DateTimeInterface
                                        ? Carbon::instance($value)
                                        : DateHelper::parse((string) $value);
                                } catch (\Throwable) {
                                    $fail('发生时间格式不正确');

                                    return;
                                }

                                if ($occurredAt->gt(now())) {
                                    $fail('发生时间不能晚于当前时间');
                                }
                            })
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

    public function submit(): void
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::BOOKKEEPING);
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $state = $this->form->getState();
        $amountCents = Money::toCents((string) ($state['amount_yuan'] ?? ''));

        if ($amountCents === null || $amountCents <= 0) {
            $this->addError('data.amount_yuan', '金额必须大于 0');

            return;
        }

        $family = Family::query()->find((int) ($state['family_id'] ?? 0));

        if ($family === null) {
            $this->addError('data.family_id', '所选家庭不存在');

            return;
        }

        try {
            $result = DB::transaction(function () use ($admin, $family, $state, $amountCents): array {
                $result = TransactionService::createByAdmin(
                    $family,
                    (int) $state['member_id'],
                    [
                        'type' => $state['type'],
                        'amount_cents' => $amountCents,
                        'account_id' => (int) $state['account_id'],
                        'category_id' => (int) $state['category_id'],
                        'occurred_at' => $state['occurred_at'],
                        'note' => $state['note'] ?? null,
                    ],
                    request()->ip(),
                );

                $transaction = $result['transaction'];

                AuditLogService::recordAdmin(
                    $admin,
                    'transaction.create_by_admin',
                    'transaction',
                    (int) $transaction['id'],
                    [
                        'family_id' => (int) $family->id,
                        'type' => $transaction['type'],
                        'amount_cents' => (int) $transaction['amount_cents'],
                        'account_id' => (int) $transaction['account_id'],
                        'category_id' => $transaction['category_id'],
                        'member_id' => (int) $transaction['member_id'],
                        'occurred_at' => $transaction['occurred_at'],
                        'note' => $transaction['note'],
                    ],
                    (int) $family->id,
                    request()->ip(),
                );

                return $result;
            });
        } catch (BusinessException $e) {
            Notification::make()
                ->danger()
                ->title('代记账失败')
                ->body($e->getMessage())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('代记账成功')
            ->body('已新增一条'.Labels::transactionType((string) $result['transaction']['type']).'流水')
            ->send();

        $this->form->fill([
            'family_id' => $family->id,
            'type' => $state['type'],
            'amount_yuan' => null,
            'account_id' => null,
            'category_id' => null,
            'member_id' => (int) $state['member_id'],
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'note' => null,
        ]);
    }
}
