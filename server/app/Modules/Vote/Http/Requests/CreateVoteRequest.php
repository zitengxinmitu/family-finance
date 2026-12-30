<?php

namespace App\Modules\Vote\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Family\Models\Family;
use App\Modules\Vote\Services\VoteService;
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

            $defaultFamilyId = FamilyAccess::defaultFamilyId($user);

            if ($defaultFamilyId === null) {
                return false;
            }

            $family = Family::query()->find($defaultFamilyId);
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

        foreach (['question', 'description'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $normalized[$field] = trim($this->input($field));
            }
        }

        if ($this->has('options')) {
            $options = $this->input('options');
            if (is_array($options)) {
                $normalized['options'] = array_map(
                    fn ($option) => is_string($option) ? trim($option) : $option,
                    $options,
                );
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    public function rules(): array
    {
        return array_merge([
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
            'question' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ], VoteService::optionRules(), [
            'ends_at' => ['nullable', 'date', 'after:now'],
        ]);
    }

    public function messages(): array
    {
        return array_merge([
            'family_id.integer' => 'family_id 格式不正确',
            'family_id.exists' => '家庭不存在',
            'question.required' => '请输入投票问题',
            'question.max' => '投票问题不能超过 100 字',
            'description.max' => '投票说明不能超过 500 字',
            'ends_at.date' => '截止时间格式不正确',
            'ends_at.after' => '截止时间必须晚于当前时间',
        ], VoteService::optionMessages());
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            VoteService::validateOptionValues($validator, $this->input('options'));
        });
    }
}
