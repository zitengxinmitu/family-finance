<?php

namespace App\Modules\Notification\Http\Requests;

use App\Http\Requests\ApiRequest;

class AnnouncementShowRequest extends ApiRequest
{
    public function authorize(): bool
    {
        if ($this->query('family_id') !== null || $this->input('family_id') !== null) {
            return $this->isFamilyMember();
        }

        return $this->user() !== null;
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
