<?php

namespace App\Filament\Resources\DataRequestResource\Pages;

use App\Filament\Resources\DataRequestResource;
use App\Modules\Auth\Models\DataRequest;
use App\Support\AdminPermissions;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewDataRequest extends ViewRecord
{
    protected static string $resource = DataRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('accept')
                ->label('受理')
                ->icon('heroicon-o-check-circle')
                ->visible(fn (DataRequest $record): bool => AdminPermissions::can(AdminPermissions::MANAGE_DATA_REQUESTS)
                    && $record->status === DataRequest::STATUS_PENDING)
                ->requiresConfirmation()
                ->modalHeading('受理数据申请')
                ->modalDescription('确认受理该数据申请？受理后状态将变为处理中。')
                ->action(function (DataRequest $record): void {
                    DataRequestResource::handleAction($record, 'accept', []);
                    $this->refreshFormData(['status', 'admin_note', 'handledByAdmin.name', 'handled_at', 'updated_at']);
                }),
            Actions\Action::make('generate_export')
                ->label('生成导出包')
                ->icon('heroicon-o-arrow-down-tray')
                ->visible(fn (DataRequest $record): bool => AdminPermissions::can(AdminPermissions::MANAGE_DATA_REQUESTS)
                    && $record->type === DataRequest::TYPE_EXPORT
                    && $record->isOpen())
                ->requiresConfirmation()
                ->modalHeading('生成导出包')
                ->modalDescription('将生成该用户的资料与家庭账本数据 JSON 导出包，仅申请本人可下载。确认继续？')
                ->action(function (DataRequest $record): void {
                    DataRequestResource::handleAction($record, 'generate_export', []);
                    $this->refreshFormData(['status', 'file_path', 'handledByAdmin.name', 'handled_at', 'updated_at']);
                }),
            Actions\Action::make('reject')
                ->label('驳回')
                ->icon('heroicon-o-x-circle')
                ->visible(fn (DataRequest $record): bool => AdminPermissions::can(AdminPermissions::MANAGE_DATA_REQUESTS) && $record->isOpen())
                ->requiresConfirmation()
                ->modalHeading('驳回数据申请')
                ->modalDescription('确认驳回该数据申请？驳回后将记录审计日志。')
                ->form(DataRequestResource::noteFormSchema('驳回原因', '请填写驳回原因。'))
                ->fillForm(fn (DataRequest $record): array => [
                    'admin_note' => $record->admin_note ?? '',
                ])
                ->action(function (DataRequest $record, array $data): void {
                    DataRequestResource::handleAction($record, 'reject', $data);
                    $this->refreshFormData(['status', 'admin_note', 'handledByAdmin.name', 'handled_at', 'updated_at']);
                }),
            Actions\Action::make('complete')
                ->label('标记完成')
                ->icon('heroicon-o-check-badge')
                ->visible(fn (DataRequest $record): bool => AdminPermissions::can(AdminPermissions::MANAGE_DATA_REQUESTS) && $record->isOpen())
                ->requiresConfirmation()
                ->modalHeading('标记申请完成')
                ->modalDescription('确认将该申请标记为已完成？删除申请不会自动删除任何数据，请在备注中说明人工处理结果。')
                ->form(DataRequestResource::noteFormSchema('处理结果备注', '删除申请必须填写人工处理结果备注；系统不会自动删除任何数据。导出申请需先生成导出包。'))
                ->fillForm(fn (DataRequest $record): array => [
                    'admin_note' => $record->admin_note ?? '',
                ])
                ->action(function (DataRequest $record, array $data): void {
                    DataRequestResource::handleAction($record, 'complete', $data);
                    $this->refreshFormData(['status', 'admin_note', 'handledByAdmin.name', 'handled_at', 'updated_at']);
                }),
        ];
    }
}
