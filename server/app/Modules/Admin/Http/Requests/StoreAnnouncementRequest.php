<?php

namespace App\Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => trim($this->input('title'))]);
        }
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'content' => ['required', 'string'],
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => '请输入公告标题',
            'title.string' => '公告标题格式不正确',
            'title.max' => '公告标题不能超过 100 个字符',
            'content.required' => '请输入公告内容',
            'content.string' => '公告内容格式不正确',
            'family_id.integer' => '家庭 ID 格式不正确',
            'family_id.exists' => '所选家庭不存在',
        ];
    }
}
