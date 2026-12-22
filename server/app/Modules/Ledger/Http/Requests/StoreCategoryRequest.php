<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Ledger\Models\Category;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCategoryRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer'],
            'type' => ['required', 'string', Rule::in(Category::TYPES)],
            'name' => ['required', 'string', 'max:50'],
            'icon' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'integer'],
            'archived' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => '请选择分类类型',
            'type.in' => '分类类型只能是 expense 或 income',
            'name.required' => '请输入分类名称',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $familyId = $this->familyId();
                $parentId = $this->input('parent_id');
                $normalizedParentId = $parentId !== null ? (int) $parentId : null;
                $type = (string) $this->input('type');

                if ($normalizedParentId !== null) {
                    $parent = Category::query()
                        ->where('family_id', $familyId)
                        ->find($normalizedParentId);

                    if ($parent === null) {
                        $validator->errors()->add('parent_id', '父分类不存在');

                        return;
                    }

                    if ($parent->type !== $type) {
                        $validator->errors()->add('parent_id', '父分类类型与当前分类不一致');

                        return;
                    }

                    if ($parent->archived) {
                        $validator->errors()->add('parent_id', '父分类已归档，无法使用');

                        return;
                    }
                }

                $duplicateQuery = Category::query()
                    ->where('family_id', $familyId)
                    ->where('type', $type)
                    ->where('name', (string) $this->input('name'));

                if ($normalizedParentId === null) {
                    $duplicateQuery->whereNull('parent_id');
                } else {
                    $duplicateQuery->where('parent_id', $normalizedParentId);
                }

                if ($duplicateQuery->exists()) {
                    $validator->errors()->add('name', '同家庭同类型同层级下已存在同名分类');
                }
            },
        ];
    }
}
