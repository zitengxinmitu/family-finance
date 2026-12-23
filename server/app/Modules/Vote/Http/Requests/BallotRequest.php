<?php

namespace App\Modules\Vote\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Models\VoteBallot;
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
