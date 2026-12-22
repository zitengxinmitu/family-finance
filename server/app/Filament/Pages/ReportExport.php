<?php

namespace App\Filament\Pages;

use App\Modules\Family\Models\Family;
use App\Modules\Report\Services\ReportService;
use App\Support\AdminPermissions;
use App\Support\CsvExport;
use App\Support\Labels;
use App\Support\Money;
use Closure;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?string $navigationLabel = '报表导出';

    protected static ?string $title = '报表导出';

    protected static ?int $navigationSort = 10;

    protected static string $view = 'filament.pages.report-export';

    protected static ?string $slug = 'reports/export';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_REPORTS);
    }

    public function mount(): void
    {
        $this->form->fill([
            'family_id' => null,
            'period' => now()->format('Y-m'),
            'report_type' => 'monthly',
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('family_id')
                    ->label('家庭')
                    ->options(fn (): array => Family::query()->orderBy('id')->pluck('name', 'id')->all())
                    ->searchable()
                    ->required()
                    ->validationMessages([
                        'required' => '请选择家庭',
                    ]),
                Forms\Components\TextInput::make('period')
                    ->label('周期')
                    ->placeholder('YYYY-MM')
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, $value, Closure $fail): void {
                        if (blank($value)) {
                            return;
                        }

                        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $value)) {
                            $fail('周期格式应为 YYYY-MM，例如 2026-12');
                        }
                    })
                    ->validationMessages([
                        'required' => '请输入周期',
                    ]),
                Forms\Components\Select::make('report_type')
                    ->label('报表类型')
                    ->options([
                        'monthly' => '月度报表',
                        'budget_vs_actual' => '预算 vs 实际',
                    ])
                    ->required()
                    ->in(['monthly', 'budget_vs_actual'])
                    ->validationMessages([
                        'required' => '请选择报表类型',
                        'in' => '报表类型无效',
                    ]),
            ])
            ->columns(3)
            ->statePath('data');
    }

    public function submit(): ?StreamedResponse
    {
        return $this->export();
    }

    public function export(): ?StreamedResponse
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::EXPORT_REPORTS);

        $state = $this->form->getState();
        $family = Family::query()->find((int) ($state['family_id'] ?? 0));

        if ($family === null) {
            $this->addError('data.family_id', '所选家庭不存在');

            return null;
        }

        $period = (string) $state['period'];

        if ((string) $state['report_type'] === 'budget_vs_actual') {
            $report = ReportService::budgetVsActual($family, $period);

            return CsvExport::download(
                'budget-vs-actual-'.$family->id.'-'.$period.'.csv',
                ['报表类型', '家庭', '周期', '预算范围', '分类', '预算金额（元）', '实际支出（元）', '执行率'],
                $this->budgetRows($family, $period, $report),
            );
        }

        $report = ReportService::monthly($family, $period);

        return CsvExport::download(
            'monthly-report-'.$family->id.'-'.$period.'.csv',
            ['报表类型', '家庭', '周期', '区块', '分类/成员', '类型', '收入（元）', '支出（元）', '结余（元）'],
            $this->monthlyRows($family, $period, $report),
        );
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function monthlyRows(Family $family, string $period, array $report): array
    {
        $rows = [[
            '月度报表',
            (string) $family->name,
            $period,
            '汇总',
            '合计',
            '',
            Money::toYuanInput((int) $report['income_cents']),
            Money::toYuanInput((int) $report['expense_cents']),
            Money::toYuanInput((int) $report['balance_cents']),
        ]];

        foreach ($report['by_category'] as $item) {
            $isIncome = ($item['type'] ?? '') === 'income';
            $amount = Money::toYuanInput((int) ($item['amount_cents'] ?? 0));

            $rows[] = [
                '月度报表',
                (string) $family->name,
                $period,
                '按分类',
                (string) ($item['name'] ?? '未分类'),
                Labels::categoryType($item['type'] ?? ''),
                $isIncome ? $amount : '',
                $isIncome ? '' : $amount,
                '',
            ];
        }

        foreach ($report['by_member'] as $item) {
            $income = (int) ($item['income_cents'] ?? 0);
            $expense = (int) ($item['expense_cents'] ?? 0);

            $rows[] = [
                '月度报表',
                (string) $family->name,
                $period,
                '按成员',
                (string) ($item['name'] ?? '未知成员'),
                '',
                Money::toYuanInput($income),
                Money::toYuanInput($expense),
                Money::toYuanInput($income - $expense),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function budgetRows(Family $family, string $period, array $report): array
    {
        $rows = [];

        foreach ($report['items'] as $item) {
            $usage = $item['usage'] ?? null;

            $rows[] = [
                '预算 vs 实际',
                (string) $family->name,
                $period,
                Labels::budgetScope($item['scope'] ?? ''),
                (string) ($item['category_name'] ?? '—'),
                Money::toYuanInput((int) ($item['amount_cents'] ?? 0)),
                Money::toYuanInput((int) ($item['actual_cents'] ?? $item['used_cents'] ?? 0)),
                $usage === null ? '—' : number_format(((float) $usage) * 100, 2).'%',
            ];
        }

        return $rows;
    }
}
