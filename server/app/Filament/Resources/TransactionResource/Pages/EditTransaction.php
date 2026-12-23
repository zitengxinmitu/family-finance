<?php

namespace App\Filament\Resources\TransactionResource\Pages;

use App\Filament\Resources\TransactionResource;
use App\Models\Admin;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Support\AdminPermissions;
use App\Support\BusinessException;
use App\Support\Money;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class EditTransaction extends EditRecord
{
    protected static string $resource = TransactionResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Transaction $record */
        $record = $this->getRecord();

        $data['amount_yuan'] = Money::toYuanInput((int) $record->amount_cents);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $cents = Money::toCents((string) ($data['amount_yuan'] ?? ''));
        unset($data['amount_yuan']);

        if ($cents !== null) {
            $data['amount_cents'] = $cents;
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        AdminPermissions::authorizeCurrent(AdminPermissions::MANAGE_TRANSACTIONS);
        /** @var Transaction $record */
        $admin = Auth::guard('admin')->user();
        abort_unless($admin instanceof Admin, 403);

        try {
            TransactionService::updateByAdmin($record, $admin, $data, request()->ip());
        } catch (BusinessException $e) {
            Notification::make()->danger()->title('更正失败')->body($e->getMessage())->send();
            $this->halt();
        }

        return $record->refresh();
    }
}
