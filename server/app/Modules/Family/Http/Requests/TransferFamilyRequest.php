<?php

namespace App\Modules\Family\Http\Requests;

use App\Http\Requests\ApiRequest;

class TransferFamilyRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyOwner();
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => '请指定新的家庭创建者',
        ];
    }
}
