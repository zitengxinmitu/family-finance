<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Ledger\Models\Account;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::in(Account::TYPES)],
            'initial_balance_cents' => ['nullable', 'integer'],
            'archived' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => '请输入账户名称',
            'type.required' => '请选择账户类型',
            'type.in' => '账户类型不合法',
        ];
    }
}
