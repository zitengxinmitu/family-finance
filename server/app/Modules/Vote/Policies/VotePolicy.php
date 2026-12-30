<?php

namespace App\Modules\Vote\Policies;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Vote\Models\Vote;
use App\Support\FamilyAccess;

class VotePolicy
{
    public function viewAny(User $user, Family $family): bool
    {
        return FamilyAccess::isMember($user->id, $family);
    }

    public function view(User $user, Vote $vote): bool
    {
        return FamilyAccess::isMember($user->id, $vote->family_id);
    }

    public function create(User $user, Family $family): bool
    {
        return FamilyAccess::isAdminOrOwner($user->id, $family);
    }

    public function ballot(User $user, Vote $vote): bool
    {
        return FamilyAccess::isMember($user->id, $vote->family_id);
    }

    public function close(User $user, Vote $vote): bool
    {
        if (! FamilyAccess::isMember($user->id, $vote->family_id)) {
            return false;
        }

        return ($vote->created_by !== null && (int) $vote->created_by === (int) $user->id)
            || FamilyAccess::isAdmin($user->id, $vote->family_id);
    }
}
