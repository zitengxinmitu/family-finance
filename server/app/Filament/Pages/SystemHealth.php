<?php

namespace App\Filament\Pages;

use App\Models\Admin;
use App\Models\FailedJob;
use App\Modules\Admin\Services\SystemHealthService;
use App\Modules\Family\Services\AuditLogService;
use App\Support\AdminPermissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class SystemHealth extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-server-stack';

    protected static ?string $navigationLabel = '系统健康';

    protected static ?string $title = '系统健康';

    protected static ?int $navigationSort = 16;

    protected static string $view = 'filament.pages.system-health';

    protected static ?string $slug = 'system';

    public string $logFile = '';

    /**
     * @var array<string, mixed>
     */
    public array $health = [];

    public static function canAccess(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_SYSTEM);
    }

    public function mount(): void
    {
        $this->logFile = basename((string) request()->query('log', ''));
        $this->refreshHealth();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                FailedJob::query()
                    ->orderByDesc('failed_at')
                    ->orderByDesc('id')
                    ->limit(10)
            )
            ->columns([
                Tables\Columns\TextColumn::make('uuid')->label('UUID')->limit(18)->copyable(),
                Tables\Columns\TextColumn::make('queue')->label('队列')->placeholder('—'),
                Tables\Columns\TextColumn::make('failed_at')->label('失败时间')->dateTime('Y-m-d H:i:s')->placeholder('—'),
                Tables\Columns\TextColumn::make('exception')
                    ->label('异常摘要')
                    ->formatStateUsing(fn (?string $state): string => SystemHealthService::exceptionSummary($state))
                    ->limit(80),
            ])
            ->paginated(false)
            ->actions([
                Tables\Actions\Action::make('retry')
                    ->label('重试')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::MANAGE_FAILED_JOBS))
                    ->requiresConfirmation()
                    ->modalHeading('重试失败任务')
                    ->modalDescription('将重新入队该失败任务，确定重试吗？')
                    ->action(fn (FailedJob $record) => $this->handleFailedJobAction('retry', $record)),
                Tables\Actions\Action::make('delete')
                    ->label('删除')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => AdminPermissions::can(AdminPermissions::MANAGE_FAILED_JOBS))
                    ->requiresConfirmation()
                    ->modalHeading('删除失败任务')
                    ->modalDescription('删除后不可恢复，确定删除该失败任务吗？')
                    ->action(fn (FailedJob $record) => $this->handleFailedJobAction('delete', $record)),
            ])
            ->bulkActions([]);
    }

    public function handleFailedJobAction(string $action, FailedJob $record): void
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_FAILED_JOBS);
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        $result = $action === 'retry'
            ? SystemHealthService::retryFailedJob((int) $record->id)
            : SystemHealthService::deleteFailedJob((int) $record->id);

        if (($result['ok'] ?? false) !== true) {
            Notification::make()
                ->danger()
                ->title('操作失败')
                ->body((string) ($result['message'] ?? '操作失败，请稍后重试'))
                ->send();
        } else {
            AuditLogService::recordAdmin(
                $admin,
                $action === 'retry' ? 'system.failed_job.retry' : 'system.failed_job.delete',
                'failed_job',
                (int) $record->id,
                array_merge(['action' => $action], $result['job'] ?? []),
                null,
                request()->ip(),
            );

            Notification::make()
                ->success()
                ->title((string) ($result['message'] ?? '操作成功'))
                ->send();
        }

        $this->refreshHealth();
    }

    public function refreshHealth(): void
    {
        $this->health = SystemHealthService::snapshot($this->logFile !== '' ? $this->logFile : null);
    }
}
