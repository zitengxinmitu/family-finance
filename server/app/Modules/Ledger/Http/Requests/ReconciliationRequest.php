<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

class ReconciliationRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    public function rules(): array
    {
        $familyId = $this->familyId();

        return [
            'account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where('family_id', $familyId),
            ],
            'actual_balance_cents' => ['required', 'integer'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'account_id.required' => '请选择对账账户',
            'account_id.exists' => '账户不存在或不属于当前家庭',
            'actual_balance_cents.required' => '请输入实际余额（整数分）',
            'actual_balance_cents.integer' => '实际余额必须为整数分',
            'occurred_at.required' => '请选择对账时间',
            'occurred_at.before_or_equal' => '对账时间不能晚于当前时间',
        ];
    }
}
