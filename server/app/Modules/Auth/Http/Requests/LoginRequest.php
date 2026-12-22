<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:128'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => '缺少微信登录 code',
            'code.string' => '微信登录 code 格式不正确',
        ];
    }
}
