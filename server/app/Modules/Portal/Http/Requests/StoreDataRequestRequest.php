<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Auth\Models\DataRequest;
use Illuminate\Foundation\Http\FormRequest;

class StoreDataRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:'.implode(',', array_keys(DataRequest::TYPES))],
            'reason' => ['required', 'string', 'max:1000'],
            'family_id' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => '请选择申请类型',
            'type.string' => '申请类型格式不正确',
            'type.in' => '申请类型无效',
            'reason.required' => '请填写申请原因',
            'reason.string' => '申请原因格式不正确',
            'reason.max' => '申请原因不能超过 1000 个字符',
            'family_id.integer' => '关联家庭格式不正确',
        ];
    }
}
