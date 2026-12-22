<?php

namespace App\Modules\Family\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Family\Models\FamilyMember;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(FamilyMember::ROLES)],
        ];
    }

    public function messages(): array
    {
        return [
            'role.required' => '请指定新角色',
            'role.in' => '角色只能是 admin、bookkeeper 或 member',
        ];
    }
}
