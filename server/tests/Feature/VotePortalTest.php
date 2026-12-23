<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Models\VoteBallot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class VotePortalTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    private function seedFamily(): array
    {
        $admin = $this->makeUser('张三');
        $family = $this->createFamilyAs($admin, '张家');
        $member = $this->makeUser('李四');
        $this->addMember($family, $member, 'member');
        $other = $this->makeUser('王五');
        $this->addMember($family, $other, 'member');

        return [$admin, $member, $other, $family];
    }

    private function createVote(Family $family, User $creator, array $overrides = []): Vote
    {
        return Vote::create(array_merge([
            'family_id' => $family->id,
            'created_by' => $creator->id,
            'question' => '周末家庭聚餐去哪',
            'description' => null,
            'option_a_label' => '火锅',
            'option_b_label' => '烧烤',
            'ends_at' => now()->addDay(),
            'closed_at' => null,
        ], $overrides));
    }

    public function test_list_shows_votes_counts_percent_and_filters_status(): void
    {
        [$admin, $member, $other, $family] = $this->seedFamily();

        $openVote = $this->createVote($family, $admin, [
            'question' => '进行中的聚餐投票',
            'ends_at' => now()->addDay(),
        ]);
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $admin->id, 'choice' => 'a']);
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $member->id, 'choice' => 'b']);
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $other->id, 'choice' => 'b']);

        $this->createVote($family, $admin, [
            'question' => '已结束的投票',
            'closed_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin, 'web')
            ->get('/portal/votes')
            ->assertOk()
            ->assertSee('进行中的聚餐投票')
            ->assertSee('已结束的投票')
            ->assertSee('火锅')
            ->assertSee('烧烤')
            ->assertSee('1 票 · 33%')
            ->assertSee('2 票 · 67%')
            ->assertSee('参与人数：3')
            ->assertSee('截止时间')
            ->assertSee('发起投票');

        $this->actingAs($member, 'web')
            ->get('/portal/votes')
            ->assertOk()
            ->assertSee('进行中的聚餐投票')
            ->assertDontSee('发起投票');

        $this->actingAs($admin, 'web')
            ->get('/portal/votes?status=open')
            ->assertOk()
            ->assertSee('进行中的聚餐投票')
            ->assertDontSee('已结束的投票');

        $this->actingAs($admin, 'web')
            ->get('/portal/votes?status=closed')
            ->assertOk()
            ->assertSee('已结束的投票')
            ->assertDontSee('进行中的聚餐投票');
    }

    public function test_admin_can_create_vote_and_validation_rules_apply(): void
    {
        [$admin, , , $family] = $this->seedFamily();

        $this->actingAs($admin, 'web')
            ->get('/portal/votes/create')
            ->assertOk()
            ->assertSee('发起投票');

        $endsAt = now()->addDays(2)->format('Y-m-d\TH:i');

        $this->actingAs($admin, 'web')
            ->post('/portal/votes', [
                'question' => '  周末去哪  ',
                'description' => ' 一起决定 ',
                'option_a' => ' 火锅 ',
                'option_b' => ' 烧烤 ',
                'ends_at' => $endsAt,
            ])
            ->assertRedirect();

        $vote = Vote::query()->where('family_id', $family->id)->firstOrFail();
        $this->assertSame('周末去哪', $vote->question);
        $this->assertSame('一起决定', $vote->description);
        $this->assertSame('火锅', $vote->option_a_label);
        $this->assertSame('烧烤', $vote->option_b_label);
        $this->assertSame($admin->id, (int) $vote->created_by);
        $this->assertNotNull($vote->ends_at);

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '',
                'option_a' => '火锅',
                'option_b' => '烧烤',
            ])
            ->assertSessionHasErrors('question');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'option_a' => '火锅',
                'option_b' => ' 火锅 ',
            ])
            ->assertSessionHasErrors('option_b');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'option_a' => 'A',
                'option_b' => 'B',
                'ends_at' => now()->subHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('ends_at');

        $this->assertSame(1, Vote::query()->where('family_id', $family->id)->count());
    }

    public function test_member_cannot_open_create_page_or_store_vote(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $bookkeeper = $this->makeUser('记账员');
        $this->addMember($family, $bookkeeper, 'bookkeeper');

        $this->actingAs($member, 'web')
            ->get('/portal/votes/create')
            ->assertStatus(403)
            ->assertSee('仅家庭管理员可发起投票');

        $this->actingAs($member, 'web')
            ->post('/portal/votes', [
                'question' => '成员发起的投票',
                'option_a' => 'A',
                'option_b' => 'B',
            ])
            ->assertStatus(403)
            ->assertSee('仅家庭管理员可发起投票');

        $this->actingAs($bookkeeper, 'web')
            ->get('/portal/votes/create')
            ->assertStatus(403);

        $this->actingAs($bookkeeper, 'web')
            ->post('/portal/votes', [
                'question' => '记账员发起的投票',
                'option_a' => 'A',
                'option_b' => 'B',
            ])
            ->assertStatus(403);

        $this->assertDatabaseCount('votes', 0);
    }

    public function test_member_can_vote_and_change_vote(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('周末家庭聚餐去哪')
            ->assertSee('火锅')
            ->assertSee('烧烤')
            ->assertSee('投给 A')
            ->assertSee('投给 B');

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['choice' => 'a'])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'choice' => 'a',
        ]);

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('1 票 · 100%')
            ->assertSee('改投 B');

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['choice' => 'b'])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertDatabaseCount('vote_ballots', 1);
        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'choice' => 'b',
        ]);

        $this->actingAs($member, 'web')
            ->from("/portal/votes/{$vote->id}")
            ->post("/portal/votes/{$vote->id}/ballot", ['choice' => 'c'])
            ->assertSessionHasErrors('choice');

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'choice' => 'b',
        ]);
    }

    public function test_closed_vote_is_read_only_and_only_creator_or_admin_can_close(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['choice' => 'a'])
            ->assertRedirect();

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/close")
            ->assertStatus(403);

        $this->actingAs($admin, 'web')
            ->post("/portal/votes/{$vote->id}/close")
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertNotNull($vote->fresh()->closed_at);

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('投票已结束，结果只读')
            ->assertDontSee('投给 A')
            ->assertDontSee('提前结束投票');

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['choice' => 'b'])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]))
            ->assertSessionHas('error', '投票已结束，无法投票或改票');

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'choice' => 'a',
        ]);

        $this->actingAs($admin, 'web')
            ->post("/portal/votes/{$vote->id}/close")
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]))
            ->assertSessionHas('error', '投票已结束');
    }

    public function test_cross_family_vote_is_not_visible(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $this->createVote($family, $admin, ['question' => '本家庭投票']);

        $otherAdmin = $this->makeUser('别家管理员');
        $otherFamily = $this->createFamilyAs($otherAdmin, '李家');
        $otherVote = $this->createVote($otherFamily, $otherAdmin, ['question' => '别家投票']);

        $this->actingAs($member, 'web')
            ->get('/portal/votes')
            ->assertOk()
            ->assertSee('本家庭投票')
            ->assertDontSee('别家投票');

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$otherVote->id}")
            ->assertStatus(404);

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$otherVote->id}/ballot", ['choice' => 'a'])
            ->assertStatus(404);

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$otherVote->id}/close")
            ->assertStatus(404);

        $this->assertDatabaseCount('vote_ballots', 0);
    }
}
