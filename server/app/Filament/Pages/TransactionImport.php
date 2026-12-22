<?php

namespace App\Filament\Pages;

use App\Models\Admin;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Services\TransactionImportService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class TransactionImport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $navigationLabel = '流水导入';

    protected static ?string $title = '流水批量导入';

    protected static ?int $navigationSort = 17;

    protected static string $view = 'filament.pages.transaction-import';

    protected static ?string $slug = 'imports';

    public ?array $data = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $preview = null;

    public ?string $importToken = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $importResult = null;

    public static function canAccess(): bool
    {
        return AdminPermissions::can(AdminPermissions::MANAGE_IMPORTS);
    }

    public function mount(): void
    {
        $familyId = request()->integer('family_id');

        $this->form->fill([
            'family_id' => $familyId > 0 ? $familyId : null,
            'csv_file' => null,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('选择家庭并上传 CSV')
                    ->description('导入为追加写入，不会对重复流水自动去重。CSV 支持 UTF-8/GBK 编码，文件不超过 2MB，最多 1000 行数据。')
                    ->schema([
                        Forms\Components\Select::make('family_id')
                            ->label('家庭')
                            ->options(fn (): array => Family::query()->orderBy('id')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required()
                            ->exists('families', 'id')
                            ->validationMessages([
                                'required' => '请选择家庭',
                                'exists' => '所选家庭不存在',
                            ]),
                        Forms\Components\FileUpload::make('csv_file')
                            ->label('CSV 文件')
                            ->disk('local')
                            ->directory('imports')
                            ->maxSize(2048)
                            ->helperText('表头字段：type, amount_yuan, account_name, category_name, member_email, occurred_at, note。错误行号对应 CSV 文件行号（表头为第 1 行）。')
                            ->validationMessages([
                                'required' => '请上传 CSV 文件',
                                'max' => 'CSV 文件大小不能超过 2MB',
                            ]),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function preview(): void
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_IMPORTS);
        $this->resetErrorBag();
        $this->preview = null;
        $this->importToken = null;
        $this->importResult = null;

        $state = $this->form->getState();
        $family = Family::query()->find((int) ($state['family_id'] ?? 0));

        if ($family === null) {
            $this->addError('data.family_id', '所选家庭不存在');

            return;
        }

        $fileState = $state['csv_file'] ?? null;

        if (is_array($fileState)) {
            $fileState = reset($fileState);
        }

        $relativePath = is_string($fileState) ? ltrim($fileState, '/') : '';

        if ($relativePath === '' || ! str_starts_with($relativePath, 'imports/') || str_contains($relativePath, '..')) {
            $this->addError('data.csv_file', '请上传 CSV 文件');

            return;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($relativePath)) {
            $this->addError('data.csv_file', '上传的 CSV 文件不存在，请重新上传');

            return;
        }

        $analysis = TransactionImportService::analyzeFile($disk->path($relativePath), $family);

        if (! $analysis['ok']) {
            Notification::make()
                ->danger()
                ->title('预览失败')
                ->body((string) ($analysis['message'] ?? 'CSV 文件解析失败，请检查文件格式'))
                ->send();

            return;
        }

        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $token = (string) Str::uuid();
        session()->put('transaction_import.'.$token, [
            'path' => $relativePath,
            'family_id' => (int) $family->id,
            'admin_id' => (int) $admin->id,
        ]);

        $errors = [];

        foreach ($analysis['rows'] as $row) {
            if (! $row['valid']) {
                $errors[] = [
                    'line' => (int) $row['line'],
                    'errors' => $row['errors'],
                ];
            }
        }

        $this->importToken = $token;
        $this->preview = [
            'family_id' => (int) $family->id,
            'family_name' => (string) $family->name,
            'file_name' => basename($relativePath),
            'total' => (int) $analysis['total'],
            'valid' => (int) $analysis['valid'],
            'invalid' => (int) $analysis['invalid'],
            'rows' => TransactionImportService::previewRows($analysis['rows']),
            'errors' => $errors,
        ];

        Notification::make()
            ->success()
            ->title('预览完成')
            ->body("共 {$analysis['total']} 行，可导入 {$analysis['valid']} 行，异常 {$analysis['invalid']} 行")
            ->send();
    }

    public function confirmImport(): void
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_IMPORTS);
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $token = (string) ($this->importToken ?? '');
        $meta = $token !== '' ? session()->get('transaction_import.'.$token) : null;

        if (! is_array($meta) || (int) ($meta['admin_id'] ?? 0) !== (int) $admin->id) {
            Notification::make()->danger()->title('导入失败')->body('预览已失效，请重新上传并预览')->send();

            return;
        }

        $family = Family::query()->find((int) ($meta['family_id'] ?? 0));
        $relativePath = (string) ($meta['path'] ?? '');
        $disk = Storage::disk('local');

        if (
            $family === null
            || $relativePath === ''
            || ! str_starts_with($relativePath, 'imports/')
            || str_contains($relativePath, '..')
            || ! $disk->exists($relativePath)
        ) {
            Notification::make()->danger()->title('导入失败')->body('预览已失效，请重新上传并预览')->send();

            return;
        }

        try {
            $result = TransactionImportService::import(
                $family,
                $admin,
                $disk->path($relativePath),
                request()->ip(),
            );
        } catch (BusinessException $e) {
            Notification::make()->danger()->title('导入失败')->body($e->getMessage())->send();

            return;
        } catch (Throwable $e) {
            Notification::make()->danger()->title('导入失败')->body('导入失败，请稍后重试')->send();

            return;
        }

        session()->forget('transaction_import.'.$token);

        try {
            $disk->delete($relativePath);
        } catch (Throwable $e) {
            // 清理临时文件失败不影响导入结果
        }

        $this->preview = null;
        $this->importToken = null;
        $this->importResult = [
            'family_name' => (string) $family->name,
            'total' => (int) $result['total'],
            'success' => (int) $result['success'],
            'failed' => (int) $result['failed'],
            'error_report_file' => $result['error_report_file'],
        ];

        Notification::make()
            ->success()
            ->title('导入完成')
            ->body("成功 {$result['success']} 行，失败 {$result['failed']} 行")
            ->send();
    }
}
