<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Vote\Models\VoteBallot;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BallotVoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'choice' => ['required', 'string', Rule::in(VoteBallot::CHOICES)],
        ];
    }

    public function messages(): array
    {
        return [
            'choice.required' => '请选择投票选项',
            'choice.in' => '投票选项只能是 a 或 b',
        ];
    }
}
