<?php

namespace App\Modules\Budget\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use Illuminate\Validation\Validator;

class CopyBudgetRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    protected function failedAuthorization(): void
    {
        throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '仅家庭管理员可修改预算', 403);
    }

    public function rules(): array
    {
        return [
            'family_id' => ['required', 'integer', 'exists:families,id'],
            'from_period' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'to_period' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'overwrite' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'family_id.required' => '缺少 family_id',
            'from_period.required' => '缺少源周期 from_period',
            'to_period.required' => '缺少目标周期 to_period',
            'from_period.regex' => 'from_period 格式必须为 YYYY-MM',
            'to_period.regex' => 'to_period 格式必须为 YYYY-MM',
            'overwrite.boolean' => 'overwrite 必须为布尔值',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->input('from_period') === $this->input('to_period')) {
                    $validator->errors()->add('to_period', '源周期与目标周期不能相同');
                }
            },
        ];
    }
}
