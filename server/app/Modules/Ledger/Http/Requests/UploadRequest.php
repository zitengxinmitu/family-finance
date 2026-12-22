<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;

class UploadRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->canWriteFamily();
    }

    public function rules(): array
    {
        return [
            'family_id' => ['required', 'integer', 'exists:families,id'],
            'file' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/gif,image/webp,application/pdf',
                'max:10240',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'family_id.required' => '缺少 family_id',
            'family_id.exists' => '家庭不存在',
            'file.required' => '请选择要上传的文件',
            'file.file' => '上传内容不是有效文件',
            'file.mimetypes' => '仅支持图片（jpg/jpeg/png/gif/webp）或 PDF 文件',
            'file.max' => '单个文件不能超过 10MB',
        ];
    }
}
