<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Vote\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class FamilySwitchTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    private function makeAdmin(): Admin
    {
        return Admin::create([
            'name' => '运营管理员',
            'email' => 'switch-admin@example.com',
            'password' => 'admin-secret-123',
        ]);
    }

    private function createVote(Family $family, User $creator, string $question): Vote
    {
        $vote = Vote::create([
            'family_id' => $family->id,
            'created_by' => $creator->id,
            'question' => $question,
            'description' => null,
            'ends_at' => now()->addDay(),
            'closed_at' => null,
        ]);

        foreach (['A', 'B'] as $index => $label) {
            $vote->options()->create([
                'label' => $label,
                'sort_order' => $index + 1,
            ]);
        }

        return $vote;
    }

    private function createAnnouncement(Admin $admin, Family $family, string $title): Announcement
    {
        return Announcement::create([
            'family_id' => $family->id,
            'title' => $title,
            'content' => $title.'内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subMinute(),
            'admin_id' => $admin->id,
        ]);
    }

    public function test_me_and_families_include_member_count_role_and_role_label(): void
    {
        $owner = $this->makeUser('创建者');
        $familyA = $this->createFamilyAs($owner, '甲家庭');
        $bookkeeper = $this->makeUser('记账员');
        $this->addMember($familyA, $bookkeeper, 'bookkeeper');
        $familyB = $this->createFamilyAs($bookkeeper, '乙家庭');
        $member = $this->makeUser('普通成员');
        $this->addMember($familyA, $member, 'member');
        $familyAdmin = $this->makeUser('家庭管理员');
        $this->addMember($familyA, $familyAdmin, 'admin');

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.current_family_id', $familyA->id)
            ->assertJsonPath('data.families.0.id', $familyA->id)
            ->assertJsonPath('data.families.0.role', 'owner')
            ->assertJsonPath('data.families.0.role_label', '创建者')
            ->assertJsonPath('data.families.0.member_count', 4);

        $this->getJson('/api/v1/families')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $familyA->id)
            ->assertJsonPath('data.0.role', 'owner')
            ->assertJsonPath('data.0.role_label', '创建者')
            ->assertJsonPath('data.0.member_count', 4);

        Sanctum::actingAs($bookkeeper);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.current_family_id', $familyA->id)
            ->assertJsonCount(2, 'data.families')
            ->assertJsonPath('data.families.0.id', $familyA->id)
            ->assertJsonPath('data.families.0.role', 'bookkeeper')
            ->assertJsonPath('data.families.0.role_label', '记账员')
            ->assertJsonPath('data.families.0.member_count', 4)
            ->assertJsonPath('data.families.1.id', $familyB->id)
            ->assertJsonPath('data.families.1.role', 'owner')
            ->assertJsonPath('data.families.1.role_label', '创建者')
            ->assertJsonPath('data.families.1.member_count', 1);

        $this->getJson('/api/v1/families')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.role', 'bookkeeper')
            ->assertJsonPath('data.0.role_label', '记账员')
            ->assertJsonPath('data.1.role', 'owner')
            ->assertJsonPath('data.1.role_label', '创建者');

        Sanctum::actingAs($member);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.families.0.role', 'member')
            ->assertJsonPath('data.families.0.role_label', '成员');

        Sanctum::actingAs($familyAdmin);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.families.0.role', 'admin')
            ->assertJsonPath('data.families.0.role_label', '管理员');
    }

    public function test_switch_family_success_and_non_member_returns_404(): void
    {
        $owner = $this->makeUser('甲创建者');
        $familyA = $this->createFamilyAs($owner, '甲家庭');
        $user = $this->makeUser('切换用户');
        $this->addMember($familyA, $user, 'member');
        $familyB = $this->createFamilyAs($owner, '乙家庭');
        $this->addMember($familyB, $user, 'admin');

        $outsider = $this->makeUser('外人');
        $otherFamily = $this->createFamilyAs($outsider, '别家');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.current_family_id', $familyA->id);

        $this->postJson("/api/v1/families/{$otherFamily->id}/switch")
            ->assertStatus(404)
            ->assertJsonPath('code', 20001);
        $this->assertNull($user->fresh()->current_family_id);

        $this->postJson("/api/v1/families/{$familyB->id}/switch")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('message', 'ok')
            ->assertJsonPath('data.current_family_id', $familyB->id)
            ->assertJsonPath('data.family.id', $familyB->id)
            ->assertJsonPath('data.family.name', '乙家庭')
            ->assertJsonPath('data.family.role', 'admin')
            ->assertJsonPath('data.family.role_label', '管理员')
            ->assertJsonPath('data.family.member_count', 2);

        $this->assertSame($familyB->id, $user->fresh()->current_family_id);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.current_family_id', $familyB->id);

        // 切换到自己是创建者的家庭时角色为 owner
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/families/{$familyA->id}/switch")
            ->assertOk()
            ->assertJsonPath('data.family.role', 'owner')
            ->assertJsonPath('data.family.role_label', '创建者');
    }

    public function test_stale_current_family_falls_back_to_first_family(): void
    {
        $owner = $this->makeUser('创建者');
        $familyA = $this->createFamilyAs($owner, '甲家庭');
        $other = $this->makeUser('别人');
        $familyB = $this->createFamilyAs($other, '乙家庭');

        $user = $this->makeUser('用户');
        $this->addMember($familyA, $user, 'member');
        $user->forceFill(['current_family_id' => $familyB->id])->save();

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.current_family_id', $familyA->id);
    }

    public function test_switch_changes_default_family_for_votes_and_announcements(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser('切换用户');
        $familyA = $this->createFamilyAs($user, '甲家庭');
        $ownerB = $this->makeUser('乙创建者');
        $familyB = $this->createFamilyAs($ownerB, '乙家庭');
        $this->addMember($familyB, $user, 'member');

        $voteA = $this->createVote($familyA, $user, '甲投票');
        $voteB = $this->createVote($familyB, $ownerB, '乙投票');
        $announcementA = $this->createAnnouncement($admin, $familyA, '甲公告');
        $announcementB = $this->createAnnouncement($admin, $familyB, '乙公告');

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/votes')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.list.0.id', $voteA->id);

        $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $announcementA->id);

        $this->postJson("/api/v1/families/{$familyB->id}/switch")
            ->assertOk()
            ->assertJsonPath('data.current_family_id', $familyB->id);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.current_family_id', $familyB->id);

        $this->getJson('/api/v1/votes')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.list.0.id', $voteB->id);

        $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $announcementB->id);

        $this->getJson("/api/v1/announcements/{$announcementB->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $announcementB->id);
        $this->getJson("/api/v1/announcements/{$announcementA->id}")
            ->assertStatus(404);

        // 显式传入 family_id 时保持原逻辑
        $this->getJson("/api/v1/votes?family_id={$familyA->id}")
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.list.0.id', $voteA->id);

        $this->getJson("/api/v1/announcements?family_id={$familyA->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $announcementA->id);
    }

    public function test_monthly_report_includes_by_account_sorted_by_total_desc(): void
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $cash = $this->createAccount($family, '现金', 'cash');
        $bank = $this->createAccount($family, '银行卡', 'bank');
        $food = $this->createCategory($family, '餐饮', 'expense');
        $salary = $this->createCategory($family, '工资', 'income');

        Sanctum::actingAs($owner);
        $url = "/api/v1/families/{$family->id}/transactions";

        $this->postJson($url, [
            'type' => 'income',
            'amount_cents' => 100000,
            'account_id' => $cash->id,
            'category_id' => $salary->id,
            'occurred_at' => '2026-12-05T09:00:00+08:00',
        ])->assertStatus(201);

        $expenseId = $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 30000,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-12-06T12:00:00+08:00',
        ])->assertStatus(201)->json('data.id');

        $this->postJson($url, [
            'type' => 'expense',
            'amount_cents' => 20000,
            'account_id' => $bank->id,
            'category_id' => $food->id,
            'occurred_at' => '2026-12-07T12:00:00+08:00',
        ])->assertStatus(201);

        $this->postJson($url, [
            'type' => 'refund',
            'amount_cents' => 5000,
            'account_id' => $cash->id,
            'related_transaction_id' => $expenseId,
            'occurred_at' => '2026-12-08T12:00:00+08:00',
        ])->assertStatus(201);

        $response = $this->getJson("/api/v1/reports/monthly?family_id={$family->id}&period=2026-12")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertSame([
            [
                'account_id' => $cash->id,
                'name' => '现金',
                'income_cents' => 100000,
                'expense_cents' => 25000,
            ],
            [
                'account_id' => $bank->id,
                'name' => '银行卡',
                'income_cents' => 0,
                'expense_cents' => 20000,
            ],
        ], $response->json('data.by_account'));

        $this->getJson("/api/v1/reports/monthly?family_id={$family->id}&period=2025-01")
            ->assertOk()
            ->assertJsonPath('data.by_account', []);
    }

    public function test_member_budget_write_returns_chinese_forbidden_message(): void
    {
        $owner = $this->makeUser('管理员');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makeUser('普通成员');
        $this->addMember($family, $member, 'member');

        Sanctum::actingAs($member);

        $this->putJson('/api/v1/budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'items' => [
                ['scope' => 'total', 'amount_cents' => 50000],
            ],
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '仅家庭管理员可修改预算');

        $this->postJson('/api/v1/budgets/copy', [
            'family_id' => $family->id,
            'from_period' => '2026-12',
            'to_period' => '2027-01',
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '仅家庭管理员可修改预算');

        $this->assertDatabaseCount('budgets', 0);
    }
}
