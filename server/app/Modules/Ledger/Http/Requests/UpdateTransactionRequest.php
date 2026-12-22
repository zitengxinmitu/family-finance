<?php

namespace App\Modules\Ledger\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\Transaction;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTransactionRequest extends ApiRequest
{
    public function authorize(): bool
    {
        return $this->canWriteFamily();
    }

    protected function currentTransaction(): ?Transaction
    {
        $transaction = $this->route('transaction');

        return $transaction instanceof Transaction ? $transaction : null;
    }

    public function rules(): array
    {
        $familyId = $this->familyId();
        $transaction = $this->currentTransaction();
        $type = (string) $this->input('type', $transaction?->type ?? '');

        return [
            'type' => ['sometimes', 'required', 'string', Rule::in(Transaction::USER_TYPES)],
            'amount_cents' => ['sometimes', 'required', 'integer', 'min:1'],
            'account_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where('family_id', $familyId),
            ],
            'to_account_id' => $type === Transaction::TYPE_TRANSFER
                ? [
                    'sometimes',
                    'nullable',
                    'integer',
                    Rule::exists('accounts', 'id')->where('family_id', $familyId),
                ]
                : ['prohibited'],
            'category_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('family_id', $familyId),
            ],
            'member_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('family_members', 'user_id')->where('family_id', $familyId),
            ],
            'occurred_at' => ['sometimes', 'nullable', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'related_transaction_id' => $type === Transaction::TYPE_REFUND
                ? [
                    'sometimes',
                    'nullable',
                    'integer',
                    Rule::exists('transactions', 'id')->where('family_id', $familyId),
                ]
                : ['prohibited'],
            'attachment_ids' => ['sometimes', 'nullable', 'array'],
            'attachment_ids.*' => [
                'integer',
                Rule::exists('files', 'id')->where('family_id', $familyId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => '流水类型不合法（adjustment 仅可通过对账接口生成）',
            'amount_cents.min' => '金额必须大于 0',
            'account_id.exists' => '账户不存在或不属于当前家庭',
            'to_account_id.exists' => '转入账户不存在或不属于当前家庭',
            'category_id.exists' => '分类不存在或不属于当前家庭',
            'member_id.exists' => '成员不存在或不属于当前家庭',
            'related_transaction_id.exists' => '关联流水不存在或不属于当前家庭',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $transaction = $this->currentTransaction();
                if ($transaction === null) {
                    return;
                }

                $familyId = $this->familyId();

                if ($this->has('type') && $this->input('type') !== $transaction->type) {
                    $validator->errors()->add('type', '交易类型不可修改');

                    return;
                }

                $type = $transaction->type;
                $accountId = $this->has('account_id')
                    ? (int) $this->input('account_id')
                    : (int) $transaction->account_id;
                $toAccountId = $this->has('to_account_id')
                    ? ($this->input('to_account_id') !== null ? (int) $this->input('to_account_id') : null)
                    : ($transaction->to_account_id !== null ? (int) $transaction->to_account_id : null);
                $categoryId = $this->has('category_id')
                    ? ($this->input('category_id') !== null ? (int) $this->input('category_id') : null)
                    : ($transaction->category_id !== null ? (int) $transaction->category_id : null);
                $relatedId = $this->has('related_transaction_id')
                    ? ($this->input('related_transaction_id') !== null ? (int) $this->input('related_transaction_id') : null)
                    : ($transaction->related_transaction_id !== null ? (int) $transaction->related_transaction_id : null);

                if ($this->has('account_id')) {
                    $account = Account::query()->where('family_id', $familyId)->find($accountId);
                    if ($account === null) {
                        $validator->errors()->add('account_id', '账户不存在或不属于当前家庭');
                    } elseif ($account->archived) {
                        $validator->errors()->add('account_id', '账户已归档，无法记账');
                    }
                }

                if ($type === Transaction::TYPE_TRANSFER) {
                    if ($toAccountId === null) {
                        $validator->errors()->add('to_account_id', '转账必须指定转入账户');
                    } elseif ($toAccountId === $accountId) {
                        $validator->errors()->add('to_account_id', '转账转出与转入账户不能相同');
                    } elseif ($this->has('to_account_id')) {
                        $toAccount = Account::query()->where('family_id', $familyId)->find($toAccountId);
                        if ($toAccount === null) {
                            $validator->errors()->add('to_account_id', '转入账户不存在或不属于当前家庭');
                        } elseif ($toAccount->archived) {
                            $validator->errors()->add('to_account_id', '转入账户已归档，无法记账');
                        }
                    }

                    if ($this->has('category_id') && $categoryId !== null) {
                        $validator->errors()->add('category_id', '转账不能指定分类');
                    }
                } elseif ($this->has('category_id') && $categoryId !== null) {
                    $category = Category::query()->where('family_id', $familyId)->find($categoryId);
                    $expected = $type === Transaction::TYPE_INCOME
                        ? Category::TYPE_INCOME
                        : Category::TYPE_EXPENSE;

                    if ($category === null) {
                        $validator->errors()->add('category_id', '分类不存在或不属于当前家庭');
                    } elseif ($category->type !== $expected) {
                        $validator->errors()->add('category_id', '分类类型与流水类型不匹配');
                    } elseif ($category->archived) {
                        $validator->errors()->add('category_id', '分类已归档，无法使用');
                    }
                }

                if ($type === Transaction::TYPE_REFUND) {
                    if ($relatedId === null) {
                        $validator->errors()->add('related_transaction_id', '退款必须关联原支出流水');
                    } else {
                        $related = Transaction::withTrashed()->where('family_id', $familyId)->find($relatedId);
                        if ($related === null) {
                            $validator->errors()->add('related_transaction_id', '关联流水不存在或不属于当前家庭');
                        } elseif ($related->trashed()) {
                            $validator->errors()->add('related_transaction_id', '关联支出流水已删除，无法修改退款');
                        } elseif ($related->type !== Transaction::TYPE_EXPENSE) {
                            $validator->errors()->add('related_transaction_id', '退款只能关联支出流水');
                        } else {
                            $relatedCategoryId = $related->category_id !== null ? (int) $related->category_id : null;
                            if ($this->has('category_id') && $categoryId !== null && $categoryId !== $relatedCategoryId) {
                                $validator->errors()->add('category_id', '退款分类必须与原支出分类一致');
                            }

                            $otherRefunded = (int) Transaction::query()
                                ->where('family_id', $familyId)
                                ->where('type', Transaction::TYPE_REFUND)
                                ->where('related_transaction_id', $related->id)
                                ->where('id', '!=', $transaction->id)
                                ->sum('amount_cents');

                            $newAmount = $this->has('amount_cents')
                                ? (int) $this->input('amount_cents')
                                : (int) $transaction->amount_cents;

                            if ($newAmount > (int) $related->amount_cents - $otherRefunded) {
                                $validator->errors()->add('amount_cents', '退款金额超过原支出可退金额');
                            }
                        }
                    }
                }

                if ($type === Transaction::TYPE_EXPENSE && $this->has('amount_cents')) {
                    $refunded = (int) Transaction::query()
                        ->where('family_id', $familyId)
                        ->where('type', Transaction::TYPE_REFUND)
                        ->where('related_transaction_id', $transaction->id)
                        ->sum('amount_cents');

                    if ($refunded > 0 && (int) $this->input('amount_cents') < $refunded) {
                        $validator->errors()->add('amount_cents', '原支出金额不能小于已退款金额');
                    }
                }
            },
        ];
    }
}
