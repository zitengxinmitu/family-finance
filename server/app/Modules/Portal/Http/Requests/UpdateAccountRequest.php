<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Ledger\Http\Requests\UpdateAccountRequest as ApiUpdateAccountRequest;
use App\Support\Money;

class UpdateAccountRequest extends ApiUpdateAccountRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('initial_balance_yuan')) {
            $this->merge([
                'initial_balance_cents' => Money::toCents($this->input('initial_balance_yuan')),
            ]);
        }
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'initial_balance_yuan' => ['sometimes', 'required', 'string', 'regex:/^-?\d+(\.\d{1,2})?$/'],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'initial_balance_yuan.required' => '请输入初始余额',
            'initial_balance_yuan.regex' => '初始余额格式不正确，最多保留两位小数',
        ]);
    }
}
