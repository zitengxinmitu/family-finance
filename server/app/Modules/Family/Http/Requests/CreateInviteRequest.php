<?php

namespace App\Modules\Family\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Family\Models\FamilyMember;
use Illuminate\Validation\Rule;

class CreateInviteRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(FamilyMember::ROLES)],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'role.required' => '请指定邀请角色',
            'role.in' => '角色只能是 admin、bookkeeper 或 member',
            'expires_in_days.min' => '邀请有效期最少 1 天',
            'expires_in_days.max' => '邀请有效期最多 30 天',
        ];
    }
}
