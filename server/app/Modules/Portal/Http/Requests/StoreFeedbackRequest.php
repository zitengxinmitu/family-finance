<?php

namespace App\Modules\Portal\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string', 'max:2000'],
            'contact' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'subject.required' => '请输入反馈主题',
            'subject.string' => '反馈主题格式不正确',
            'subject.max' => '反馈主题不能超过 100 个字符',
            'content.required' => '请输入反馈内容',
            'content.string' => '反馈内容格式不正确',
            'content.max' => '反馈内容不能超过 2000 个字符',
            'contact.string' => '联系方式格式不正确',
            'contact.max' => '联系方式不能超过 100 个字符',
        ];
    }
}
