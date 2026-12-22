<?php

namespace App\Modules\Report\Http\Requests;

use App\Http\Requests\ApiRequest;

class BudgetVsActualRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyMember();
    }

    public function rules(): array
    {
        return [
            'family_id' => ['required', 'integer', 'exists:families,id'],
            'period' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'family_id.required' => '缺少 family_id',
            'family_id.exists' => '家庭不存在',
            'period.required' => '缺少 period',
            'period.regex' => 'period 格式必须为 YYYY-MM',
        ];
    }
}
