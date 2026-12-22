<?php

namespace App\Modules\Family\Policies;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\FamilyAccess;

class FamilyPolicy
{
    public function view(User $user, Family $family): bool
    {
        return FamilyAccess::isMember($user->id, $family);
    }

    public function viewMembers(User $user, Family $family): bool
    {
        return FamilyAccess::isMember($user->id, $family);
    }

    public function createInvite(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function updateMemberRole(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function removeMember(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function leave(User $user, Family $family): bool
    {
        return FamilyAccess::isMember($user->id, $family);
    }

    public function transfer(User $user, Family $family): bool
    {
        return FamilyAccess::isOwner($user->id, $family);
    }

    public function dissolve(User $user, Family $family): bool
    {
        return FamilyAccess::isOwner($user->id, $family);
    }

    public function manageAccounts(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function manageCategories(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function reconcile(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function upload(User $user, Family $family): bool
    {
        return FamilyAccess::canWrite($user->id, $family);
    }

    public function viewBudgets(User $user, Family $family): bool
    {
        return FamilyAccess::isMember($user->id, $family);
    }

    public function manageBudgets(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function copyBudgets(User $user, Family $family): bool
    {
        return FamilyAccess::isAdmin($user->id, $family);
    }

    public function viewReports(User $user, Family $family): bool
    {
        return FamilyAccess::isMember($user->id, $family);
    }
}
