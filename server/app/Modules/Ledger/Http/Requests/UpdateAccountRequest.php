<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Ledger\Models\Account;
use Illuminate\Validation\Rule;

class UpdateAccountRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'type' => ['sometimes', 'required', 'string', Rule::in(Account::TYPES)],
            'initial_balance_cents' => ['sometimes', 'required', 'integer'],
            'archived' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => '账户名称不能为空',
            'type.in' => '账户类型不合法',
        ];
    }
}
