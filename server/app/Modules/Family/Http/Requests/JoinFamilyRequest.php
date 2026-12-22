<?php

namespace App\Modules\Family\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinFamilyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('invite_code') && is_string($this->input('invite_code'))) {
            $this->merge([
                'invite_code' => strtoupper(trim($this->input('invite_code'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'invite_code' => ['required', 'string', 'max:32'],
        ];
    }

    public function messages(): array
    {
        return [
            'invite_code.required' => '请输入邀请码',
        ];
    }
}
