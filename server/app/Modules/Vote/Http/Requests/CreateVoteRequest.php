<?php

namespace App\Modules\Vote\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\FamilyAccess;
use Illuminate\Validation\Validator;

class CreateVoteRequest extends ApiRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $family = $this->resolveFamily();
        if ($family === null) {
            if ($this->filled('family_id')) {
                return false;
            }

            $membership = FamilyMember::query()
                ->where('user_id', $user->id)
                ->orderBy('id')
                ->first();

            if ($membership === null) {
                return false;
            }

            $family = Family::query()->find((int) $membership->family_id);
        }

        return $family !== null && FamilyAccess::isAdminOrOwner((int) $user->id, $family);
    }

    protected function failedAuthorization(): void
    {
        throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '仅家庭管理员可发起投票', 403);
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['question', 'option_a', 'option_b', 'description'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    public function rules(): array
    {
        return [
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
            'question' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'option_a' => ['required', 'string', 'max:50'],
            'option_b' => ['required', 'string', 'max:50'],
            'ends_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    public function messages(): array
    {
        return [
            'family_id.integer' => 'family_id 格式不正确',
            'family_id.exists' => '家庭不存在',
            'question.required' => '请输入投票问题',
            'question.max' => '投票问题不能超过 100 字',
            'description.max' => '投票说明不能超过 500 字',
            'option_a.required' => '请输入选项 A',
            'option_a.max' => '选项 A 不能超过 50 字',
            'option_b.required' => '请输入选项 B',
            'option_b.max' => '选项 B 不能超过 50 字',
            'ends_at.date' => '截止时间格式不正确',
            'ends_at.after' => '截止时间必须晚于当前时间',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $optionA = $this->input('option_a');
            $optionB = $this->input('option_b');

            if (is_string($optionA) && is_string($optionB)
                && $optionA !== '' && $optionB !== ''
                && mb_strtolower(trim($optionA)) === mb_strtolower(trim($optionB))) {
                $validator->errors()->add('option_b', '两个选项不能相同');
            }
        });
    }
}
