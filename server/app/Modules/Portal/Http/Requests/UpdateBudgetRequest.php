<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Budget\Http\Requests\UpdateBudgetRequest as ApiUpdateBudgetRequest;
use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Support\Money;

class UpdateBudgetRequest extends ApiUpdateBudgetRequest
{
    protected function prepareForValidation(): void
    {
        $items = [];

        $totalYuan = $this->input('total_amount_yuan');
        if ($totalYuan !== null && $totalYuan !== '') {
            $cents = Money::toCents($totalYuan);
            if ($cents !== null) {
                $items[] = [
                    'scope' => Budget::SCOPE_TOTAL,
                    'category_id' => null,
                    'amount_cents' => $cents,
                ];
            }
        }

        $categoryAmounts = $this->input('category_amounts', []);
        if (is_array($categoryAmounts)) {
            foreach ($categoryAmounts as $categoryId => $yuan) {
                if ($yuan === null || $yuan === '') {
                    continue;
                }

                $cents = Money::toCents($yuan);
                if ($cents !== null && (int) $categoryId > 0) {
                    $items[] = [
                        'scope' => Budget::SCOPE_CATEGORY,
                        'category_id' => (int) $categoryId,
                        'amount_cents' => $cents,
                    ];
                }
            }
        }

        $family = $this->route('family');

        $this->merge([
            'family_id' => $family instanceof Family ? (int) $family->id : $this->input('family_id'),
            'items' => $items,
        ]);
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'total_amount_yuan' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'category_amounts' => ['nullable', 'array'],
            'category_amounts.*' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'items.required' => '请至少填写一项预算金额',
            'items.min' => '请至少填写一项预算金额',
            'total_amount_yuan.regex' => '总预算金额格式不正确，最多保留两位小数',
            'category_amounts.*.regex' => '分类预算金额格式不正确，最多保留两位小数',
        ]);
    }
}
