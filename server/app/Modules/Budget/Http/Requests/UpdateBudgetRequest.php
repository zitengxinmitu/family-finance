<?php

namespace App\Modules\Budget\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Budget\Models\Budget;
use App\Modules\Ledger\Models\Category;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateBudgetRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->isFamilyAdmin();
    }

    protected function failedAuthorization(): void
    {
        throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '仅家庭管理员可修改预算', 403);
    }

    public function rules(): array
    {
        return [
            'family_id' => ['required', 'integer', 'exists:families,id'],
            'period' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.scope' => ['required', 'string', Rule::in(Budget::SCOPES)],
            'items.*.category_id' => ['nullable', 'integer'],
            'items.*.amount_cents' => ['required', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'family_id.required' => '缺少 family_id',
            'period.required' => '缺少 period',
            'period.regex' => 'period 格式必须为 YYYY-MM',
            'items.required' => '请提供预算项',
            'items.*.scope.in' => '预算范围只能是 total 或 category',
            'items.*.amount_cents.min' => '预算金额不能为负数',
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
                $items = $this->input('items', []);
                $seen = [];

                foreach ($items as $index => $item) {
                    $scope = $item['scope'] ?? null;
                    if ($scope === Budget::SCOPE_CATEGORY) {
                        $categoryId = $item['category_id'] ?? null;
                        if ($categoryId === null) {
                            $validator->errors()->add("items.{$index}.category_id", '分类预算必须指定 category_id');
                            continue;
                        }

                        $duplicateKey = 'category_'.(int) $categoryId;
                        if (isset($seen[$duplicateKey])) {
                            $validator->errors()->add("items.{$index}.category_id", '同一分类预算项重复');

                            continue;
                        }
                        $seen[$duplicateKey] = true;

                        $category = Category::query()
                            ->where('family_id', $familyId)
                            ->find((int) $categoryId);

                        if ($category === null) {
                            $validator->errors()->add("items.{$index}.category_id", '分类不存在或不属于当前家庭');
                        } elseif ($category->type !== Category::TYPE_EXPENSE) {
                            $validator->errors()->add("items.{$index}.category_id", '只能为支出分类设置预算');
                        } elseif ($category->archived) {
                            $validator->errors()->add("items.{$index}.category_id", '分类已归档，无法设置预算');
                        }
                    } elseif ($scope === Budget::SCOPE_TOTAL) {
                        if (isset($seen['total'])) {
                            $validator->errors()->add("items.{$index}.scope", '总预算项重复');
                            continue;
                        }
                        $seen['total'] = true;
                    }
                }
            },
        ];
    }
}
