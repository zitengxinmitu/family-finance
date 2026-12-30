<?php

namespace App\Modules\Vote\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Vote\Models\Vote;
use App\Support\FamilyAccess;
use Illuminate\Validation\Rule;

class BallotRequest extends ApiRequest
{
    public function authorize(): bool
    {
        $vote = $this->route('vote');
        $user = $this->user();

        return $vote instanceof Vote
            && $user !== null
            && FamilyAccess::isMember((int) $user->id, $vote->family_id);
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
