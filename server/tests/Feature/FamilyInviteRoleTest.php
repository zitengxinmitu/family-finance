<?php

namespace Tests\Feature;

use App\Modules\Family\Models\FamilyInvite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class FamilyInviteRoleTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    public function test_owner_creates_family_and_invite_then_member_joins(): void
    {
        $owner = $this->makeUser('管理员');
        Sanctum::actingAs($owner);

        $created = $this->postJson('/api/v1/families', ['name' => '张家'])
            ->assertStatus(201)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.owner_id', $owner->id);

        $familyId = $created->json('data.id');

        $invite = $this->postJson("/api/v1/families/{$familyId}/invites", ['role' => 'bookkeeper'])
            ->assertStatus(201)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.role', 'bookkeeper');

        $code = $invite->json('data.code');
        $this->assertNotEmpty($code);

        $joiner = $this->makeUser('记账员');
        Sanctum::actingAs($joiner);

        $this->postJson('/api/v1/families/join', ['invite_code' => $code])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.role', 'bookkeeper')
            ->assertJsonPath('data.family.id', $familyId);

        $this->assertDatabaseHas('family_members', [
            'family_id' => $familyId,
            'user_id' => $joiner->id,
            'role' => 'bookkeeper',
        ]);
        $this->assertNotNull(FamilyInvite::query()->where('code', $code)->value('used_at'));

        $other = $this->makeUser('其他人');
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/families/join', ['invite_code' => $code])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);
    }

    public function test_member_is_read_only_for_family_management(): void
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makeUser('只读成员');
        $this->addMember($family, $member, 'member');
        Sanctum::actingAs($member);

        $this->postJson("/api/v1/families/{$family->id}/invites", ['role' => 'member'])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->patchJson("/api/v1/families/{$family->id}/members/{$owner->id}", ['role' => 'member'])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->postJson("/api/v1/families/{$family->id}/accounts", [
            'name' => '现金',
            'type' => 'cash',
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->getJson("/api/v1/families/{$family->id}/members")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonCount(2, 'data');

        $this->getJson("/api/v1/families/{$family->id}/accounts")
            ->assertOk()
            ->assertJsonPath('code', 0);
    }

    public function test_last_admin_and_owner_protection(): void
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/families/{$family->id}/members/{$owner->id}", ['role' => 'member'])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);

        $this->deleteJson("/api/v1/families/{$family->id}/members/{$owner->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);

        $this->deleteJson("/api/v1/families/{$family->id}/members/me")
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);
    }

    public function test_only_owner_can_transfer_and_old_owner_can_be_removed_afterwards(): void
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makeUser('成员');
        $this->addMember($family, $member, 'member');

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/families/{$family->id}/transfer", ['user_id' => $member->id])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/families/{$family->id}/transfer", ['user_id' => $member->id])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.owner_id', $member->id);

        $this->assertDatabaseHas('family_members', [
            'family_id' => $family->id,
            'user_id' => $member->id,
            'role' => 'admin',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'action' => 'family.transfer',
        ]);

        Sanctum::actingAs($member);
        $this->deleteJson("/api/v1/families/{$family->id}/members/{$owner->id}")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertDatabaseMissing('family_members', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
        ]);
    }

    public function test_member_can_leave_and_expired_invite_is_rejected(): void
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makeUser('成员');
        $this->addMember($family, $member, 'member');

        Sanctum::actingAs($member);
        $this->deleteJson("/api/v1/families/{$family->id}/members/me")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertDatabaseMissing('family_members', [
            'family_id' => $family->id,
            'user_id' => $member->id,
        ]);

        FamilyInvite::create([
            'family_id' => $family->id,
            'role' => 'member',
            'code' => 'EXPIRED01',
            'expires_at' => now()->subDay(),
            'created_by' => $owner->id,
        ]);

        $newUser = $this->makeUser('新人');
        Sanctum::actingAs($newUser);
        $this->postJson('/api/v1/families/join', ['invite_code' => 'EXPIRED01'])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);
    }
}
