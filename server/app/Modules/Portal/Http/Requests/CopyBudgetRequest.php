<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Budget\Http\Requests\CopyBudgetRequest as ApiCopyBudgetRequest;
use App\Modules\Family\Models\Family;

class CopyBudgetRequest extends ApiCopyBudgetRequest
{
    protected function prepareForValidation(): void
    {
        $family = $this->route('family');

        $this->merge([
            'family_id' => $family instanceof Family ? (int) $family->id : $this->input('family_id'),
        ]);
    }
}
