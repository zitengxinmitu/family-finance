<?php

namespace App\Modules\Portal\Http\Requests;

use App\Modules\Vote\Models\Vote;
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
        $vote = $this->route('vote');
        $voteId = $vote instanceof Vote ? (int) $vote->id : (int) $vote;

        return [
            'option_id' => [
                'required',
                'integer',
                'min:1',
                Rule::exists('vote_options', 'id')->where('vote_id', $voteId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'option_id.required' => '请选择投票选项',
            'option_id.integer' => '选项 ID 格式不正确',
            'option_id.min' => '选项 ID 格式不正确',
            'option_id.exists' => '所选选项不属于该投票',
        ];
    }
}
