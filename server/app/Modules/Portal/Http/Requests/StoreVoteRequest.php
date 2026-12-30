<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Vote\Services\VoteService;
use App\Support\FamilyAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Validator;

class StoreVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $family = $this->resolveTargetFamily();
        if ($family === null) {
            return false;
        }

        return FamilyAccess::isAdminOrOwner((int) $user->id, $family);
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->view('errors.error', [
            'status' => 403,
            'message' => '仅家庭管理员可发起投票',
        ], 403));
    }

    private function resolveTargetFamily(): ?Family
    {
        $user = $this->user();
        if ($user === null) {
            return null;
        }

        $memberships = FamilyMember::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();

        if ($memberships->isEmpty()) {
            return null;
        }

        $preferred = (int) $this->session()->get('portal_family_id', 0);
        $membership = $memberships->firstWhere('family_id', $preferred) ?? $memberships->first();
        $family = Family::query()->find((int) $membership->family_id);

        if ($family === null || $family->disabled_at !== null) {
            return null;
        }

        return $family;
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
            'question' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ], VoteService::optionRules(), [
            'ends_at' => ['nullable', 'date', 'after:now'],
        ]);
    }

    public function messages(): array
    {
        return array_merge([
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
