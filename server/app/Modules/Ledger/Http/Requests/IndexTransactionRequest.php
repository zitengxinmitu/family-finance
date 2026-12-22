<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Ledger\Models\Transaction;
use Illuminate\Validation\Rule;

class IndexTransactionRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyMember();
    }

    public function rules(): array
    {
        return [
            'period' => ['nullable', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'type' => ['nullable', 'string', Rule::in(Transaction::TYPES)],
            'category_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'member_id' => ['nullable', 'integer'],
            'keyword' => ['nullable', 'string', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'period.regex' => 'period 格式必须为 YYYY-MM',
            'type.in' => '流水类型不合法',
            'per_page.max' => '每页最多 100 条',
        ];
    }
}
