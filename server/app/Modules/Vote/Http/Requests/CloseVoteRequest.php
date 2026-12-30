<?php

namespace App\Modules\Vote\Http\Requests;

use App\Http\Requests\ApiRequest;
use App\Modules\Vote\Models\Vote;
use App\Support\FamilyAccess;

class CloseVoteRequest extends ApiRequest
{
    public function authorize(): bool
    {
        $vote = $this->route('vote');
        $user = $this->user();

        if (! $vote instanceof Vote || $user === null) {
            return false;
        }

        if (! FamilyAccess::isMember((int) $user->id, $vote->family_id)) {
            return false;
        }

        return (int) $vote->created_by === (int) $user->id
            || FamilyAccess::isAdmin((int) $user->id, $vote->family_id);
    }

    public function rules(): array
    {
        return [];
    }
}
