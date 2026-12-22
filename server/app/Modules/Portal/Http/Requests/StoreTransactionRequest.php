<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Ledger\Http\Requests\StoreTransactionRequest as ApiStoreTransactionRequest;
use App\Support\Money;

class StoreTransactionRequest extends ApiStoreTransactionRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('amount_yuan')) {
            $cents = Money::toCents($this->input('amount_yuan'));
            if ($cents !== null) {
                $this->merge(['amount_cents' => $cents]);
            }
        }
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'amount_yuan' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'amount_yuan.required' => '请输入金额',
            'amount_yuan.regex' => '金额格式不正确，最多保留两位小数',
        ]);
    }
}
