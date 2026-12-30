<?php

namespace App\Modules\Notification\Http\Requests;

use App\Http\Requests\ApiRequest;

class AnnouncementIndexRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyMember();
    }

    public function rules(): array
    {
        return [
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'family_id.integer' => 'family_id 格式不正确',
            'family_id.exists' => '家庭不存在',
        ];
    }
}
