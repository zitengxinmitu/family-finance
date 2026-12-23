<?php

namespace App\Modules\Notification\Http\Requests;

use App\Http\Requests\ApiRequest;

class MessageIndexRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'page.integer' => '页码格式不正确',
            'page.min' => '页码必须大于 0',
            'per_page.integer' => '每页数量格式不正确',
            'per_page.min' => '每页数量必须大于 0',
            'per_page.max' => '每页数量不能超过 100',
        ];
    }
}
