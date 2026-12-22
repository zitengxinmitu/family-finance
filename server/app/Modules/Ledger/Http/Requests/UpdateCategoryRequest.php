<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Budget\Models\Budget;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCategoryRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    public function rules(): array
    {
        return [
            'parent_id' => ['sometimes', 'nullable', 'integer'],
            'type' => ['sometimes', 'required', 'string', Rule::in(Category::TYPES)],
            'name' => ['sometimes', 'required', 'string', 'max:50'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', 'integer'],
            'archived' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => '分类类型只能是 expense 或 income',
            'name.required' => '分类名称不能为空',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $category = $this->route('category');
                if (! $category instanceof Category) {
                    return;
                }

                $familyId = $this->familyId();
                $effectiveType = (string) $this->input('type', $category->type);
                $typeChanged = $this->has('type') && $this->input('type') !== $category->type;

                if ($typeChanged) {
                    $hasChildren = Category::query()
                        ->where('family_id', $familyId)
                        ->where('parent_id', $category->id)
                        ->exists();

                    if ($hasChildren) {
                        $validator->errors()->add('type', '存在子分类时不能修改分类类型');

                        return;
                    }

                    $referencedByTransactions = Transaction::withTrashed()
                        ->where('family_id', $familyId)
                        ->where('category_id', $category->id)
                        ->exists();

                    if ($referencedByTransactions) {
                        $validator->errors()->add('type', '该分类存在关联流水，不能修改分类类型');

                        return;
                    }

                    $referencedByBudgets = Budget::query()
                        ->where('family_id', $familyId)
                        ->where('category_id', $category->id)
                        ->exists();

                    if ($referencedByBudgets) {
                        $validator->errors()->add('type', '该分类存在关联预算，不能修改分类类型');

                        return;
                    }
                }

                $parentProvided = $this->has('parent_id');
                $effectiveParentId = $parentProvided
                    ? ($this->input('parent_id') !== null ? (int) $this->input('parent_id') : null)
                    : ($category->parent_id !== null ? (int) $category->parent_id : null);

                if ($effectiveParentId !== null) {
                    $parent = Category::query()
                        ->where('family_id', $familyId)
                        ->find($effectiveParentId);

                    if ($parent === null) {
                        if ($parentProvided) {
                            $validator->errors()->add('parent_id', '父分类不存在');
                        }

                        return;
                    }

                    if ((int) $parent->id === (int) $category->id) {
                        if ($parentProvided) {
                            $validator->errors()->add('parent_id', '不能将分类自身设为父分类');
                        }

                        return;
                    }

                    if ($parent->type !== $effectiveType) {
                        $validator->errors()->add(
                            $parentProvided ? 'parent_id' : 'type',
                            $parentProvided ? '父分类类型与当前分类不一致' : '已有父分类类型与当前分类不一致',
                        );

                        return;
                    }

                    if (($parentProvided || $typeChanged) && $parent->archived) {
                        $validator->errors()->add(
                            $parentProvided ? 'parent_id' : 'type',
                            $parentProvided ? '父分类已归档，无法使用' : '已有父分类已归档，无法修改分类类型',
                        );

                        return;
                    }

                    if ($parentProvided) {
                        $cursor = $parent;
                        $guard = 0;
                        while ($cursor !== null && $guard < 50) {
                            if ((int) $cursor->id === (int) $category->id) {
                                $validator->errors()->add('parent_id', '不能将分类的子分类设为父分类');

                                return;
                            }
                            $cursor = $cursor->parent_id !== null
                                ? Category::query()->where('family_id', $familyId)->find((int) $cursor->parent_id)
                                : null;
                            $guard++;
                        }
                    }
                }

                $effectiveName = $this->has('name')
                    ? (string) $this->input('name')
                    : (string) $category->name;

                if ($this->has('name') || $parentProvided || $typeChanged) {
                    $duplicateQuery = Category::query()
                        ->where('family_id', $familyId)
                        ->where('type', $effectiveType)
                        ->where('name', $effectiveName)
                        ->where('id', '!=', $category->id);

                    if ($effectiveParentId === null) {
                        $duplicateQuery->whereNull('parent_id');
                    } else {
                        $duplicateQuery->where('parent_id', $effectiveParentId);
                    }

                    if ($duplicateQuery->exists()) {
                        $validator->errors()->add('name', '同家庭同类型同层级下已存在同名分类');
                    }
                }
            },
        ];
    }
}
