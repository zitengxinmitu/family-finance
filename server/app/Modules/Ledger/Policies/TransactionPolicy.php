<?php

namespace App\Modules\Ledger\Policies;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Ledger\Models\Transaction;
use App\Support\FamilyAccess;

class TransactionPolicy
{
    public function viewAny(User $user, Family $family): bool
    {
        return FamilyAccess::isMember($user->id, $family);
    }

    public function view(User $user, Transaction $transaction): bool
    {
        return FamilyAccess::isMember($user->id, $transaction->family_id);
    }

    public function create(User $user, Family $family): bool
    {
        return FamilyAccess::canWrite($user->id, $family);
    }

    public function update(User $user, Transaction $transaction): bool
    {
        $role = FamilyAccess::role($user->id, $transaction->family_id);

        if ($role === FamilyMember::ROLE_ADMIN) {
            return true;
        }

        return $role === FamilyMember::ROLE_BOOKKEEPER
            && (int) $transaction->created_by === (int) $user->id;
    }

    public function delete(User $user, Transaction $transaction): bool
    {
        return $this->update($user, $transaction);
    }
}
