<?php

namespace App\Modules\Vote\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Vote\Models\Vote;
use Illuminate\Validation\Rule;

class IndexVoteRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyMember();
    }

    public function rules(): array
    {
        return [
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
            'status' => ['nullable', 'string', Rule::in(Vote::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'page_size' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'family_id.integer' => 'family_id 格式不正确',
            'family_id.exists' => '家庭不存在',
            'status.in' => 'status 只能是 open 或 closed',
            'page.integer' => 'page 必须是整数',
            'page.min' => 'page 必须大于 0',
            'page_size.integer' => 'page_size 必须是整数',
            'page_size.min' => 'page_size 必须大于 0',
            'page_size.max' => 'page_size 不能超过 100',
        ];
    }
}
