<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Models\Category;

trait FamilyTestHelpers
{
    protected function makeUser(string $name = '测试用户'): User
    {
        return User::create([
            'name' => $name,
        ]);
    }

    protected function createFamilyAs(User $owner, string $name = '测试家庭'): Family
    {
        $family = Family::create([
            'name' => $name,
            'owner_id' => $owner->id,
        ]);

        FamilyMember::create([
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'role' => FamilyMember::ROLE_ADMIN,
            'joined_at' => now(),
        ]);

        return $family;
    }

    protected function addMember(Family $family, User $user, string $role = FamilyMember::ROLE_MEMBER): FamilyMember
    {
        return FamilyMember::create([
            'family_id' => $family->id,
            'user_id' => $user->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    protected function createAccount(Family $family, string $name = '现金', string $type = 'cash', int $initial = 0): Account
    {
        return Account::create([
            'family_id' => $family->id,
            'name' => $name,
            'type' => $type,
            'initial_balance_cents' => $initial,
        ]);
    }

    protected function createCategory(Family $family, string $name = '餐饮', string $type = Category::TYPE_EXPENSE): Category
    {
        return Category::create([
            'family_id' => $family->id,
            'type' => $type,
            'name' => $name,
        ]);
    }
}
