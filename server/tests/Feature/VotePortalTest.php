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

    private function createVote(Family $family, User $creator, array $overrides = [], array $options = ['火锅', '烧烤']): Vote
    {
        $vote = Vote::create(array_merge([
            'family_id' => $family->id,
            'created_by' => $creator->id,
            'question' => '周末家庭聚餐去哪',
            'description' => null,
            'ends_at' => now()->addDay(),
            'closed_at' => null,
        ], $overrides));

        foreach (array_values($options) as $index => $label) {
            $vote->options()->create([
                'label' => $label,
                'sort_order' => $index + 1,
            ]);
        }

        return $vote;
    }

    public function test_list_shows_votes_counts_percent_and_filters_status(): void
    {
        [$admin, $member, $other, $family] = $this->seedFamily();

        $openVote = $this->createVote($family, $admin, [
            'question' => '进行中的聚餐投票',
            'ends_at' => now()->addDay(),
        ]);
        $options = $openVote->options()->get();
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $admin->id, 'option_id' => $options[0]->id]);
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $member->id, 'option_id' => $options[1]->id]);
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $other->id, 'option_id' => $options[1]->id]);

        $this->createVote($family, $admin, [
            'question' => '已结束的投票',
            'closed_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin, 'web')
            ->get('/portal/votes')
            ->assertOk()
            ->assertSee('进行中的聚餐投票')
            ->assertSee('已结束的投票')
            ->assertSee('A · 火锅')
            ->assertSee('B · 烧烤')
            ->assertSee('1 票 · 33%')
            ->assertSee('2 票 · 67%')
            ->assertSee('我的选择')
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

    public function test_list_and_detail_render_three_options_as_progress_list(): void
    {
        [$admin, $member, $other, $family] = $this->seedFamily();

        $vote = $this->createVote($family, $admin, [
            'question' => '周末聚餐吃什么',
        ], ['火锅', '烧烤', '日料']);
        $options = $vote->options()->get();

        VoteBallot::create(['vote_id' => $vote->id, 'user_id' => $admin->id, 'option_id' => $options[0]->id]);
        VoteBallot::create(['vote_id' => $vote->id, 'user_id' => $member->id, 'option_id' => $options[1]->id]);
        VoteBallot::create(['vote_id' => $vote->id, 'user_id' => $other->id, 'option_id' => $options[2]->id]);

        $this->actingAs($member, 'web')
            ->get('/portal/votes')
            ->assertOk()
            ->assertSee('周末聚餐吃什么')
            ->assertSee('A · 火锅')
            ->assertSee('B · 烧烤')
            ->assertSee('C · 日料')
            ->assertSee('1 票 · 33%')
            ->assertSee('我的选择');

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('周末聚餐吃什么')
            ->assertSee('A · 火锅')
            ->assertSee('B · 烧烤')
            ->assertSee('C · 日料')
            ->assertSee('1 票 · 33%')
            ->assertSee('我的选择')
            ->assertSee('改投 A')
            ->assertSee('已投给 B')
            ->assertSee('改投 C')
            ->assertSee('张三')
            ->assertSee('李四')
            ->assertSee('王五');
    }

    public function test_admin_can_create_vote_and_validation_rules_apply(): void
    {
        [$admin, , , $family] = $this->seedFamily();

        $this->actingAs($admin, 'web')
            ->get('/portal/votes/create')
            ->assertOk()
            ->assertSee('发起投票')
            ->assertSee('投票选项（2–10 个）')
            ->assertSee('name="options[]"', false)
            ->assertSee('添加选项');

        $endsAt = now()->addDays(2)->format('Y-m-d\TH:i');

        $this->actingAs($admin, 'web')
            ->post('/portal/votes', [
                'question' => '  周末去哪  ',
                'description' => ' 一起决定 ',
                'options' => [' 火锅 ', ' 烧烤 ', ' 日料 '],
                'ends_at' => $endsAt,
            ])
            ->assertRedirect();

        $vote = Vote::query()->where('family_id', $family->id)->firstOrFail();
        $this->assertSame('周末去哪', $vote->question);
        $this->assertSame('一起决定', $vote->description);
        $this->assertSame($admin->id, (int) $vote->created_by);
        $this->assertNotNull($vote->ends_at);

        $options = $vote->options()->get();
        $this->assertSame(['火锅', '烧烤', '日料'], $options->pluck('label')->all());
        $this->assertSame([1, 2, 3], $options->pluck('sort_order')->all());

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '',
                'options' => ['火锅', '烧烤'],
            ])
            ->assertSessionHasErrors('question');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'options' => ['火锅', ' 火锅 '],
            ])
            ->assertSessionHasErrors('options.1');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'options' => ['只有一项'],
            ])
            ->assertSessionHasErrors('options');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'options' => array_map(fn (int $i): string => '选项'.$i, range(1, 11)),
            ])
            ->assertSessionHasErrors('options');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'options' => ['A', '   '],
            ])
            ->assertSessionHasErrors('options.1');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'option_a' => 'A',
                'option_b' => 'B',
            ])
            ->assertSessionHasErrors('options');

        $this->actingAs($admin, 'web')
            ->from('/portal/votes/create')
            ->post('/portal/votes', [
                'question' => '问题',
                'options' => ['A', 'B'],
                'ends_at' => now()->subHour()->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('ends_at');

        $this->assertSame(1, Vote::query()->where('family_id', $family->id)->count());
        $this->assertDatabaseCount('vote_options', 3);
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
                'options' => ['A', 'B'],
            ])
            ->assertStatus(403)
            ->assertSee('仅家庭管理员可发起投票');

        $this->actingAs($bookkeeper, 'web')
            ->get('/portal/votes/create')
            ->assertStatus(403);

        $this->actingAs($bookkeeper, 'web')
            ->post('/portal/votes', [
                'question' => '记账员发起的投票',
                'options' => ['A', 'B'],
            ])
            ->assertStatus(403);

        $this->assertDatabaseCount('votes', 0);
    }

    public function test_member_can_vote_and_change_vote(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);
        $options = $vote->options()->get();
        $optionA = $options[0];
        $optionB = $options[1];

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('周末家庭聚餐去哪')
            ->assertSee('火锅')
            ->assertSee('烧烤')
            ->assertSee('投给 A')
            ->assertSee('投给 B');

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['option_id' => $optionA->id])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $optionA->id,
        ]);

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('1 票 · 100%')
            ->assertSee('已投给 A')
            ->assertSee('改投 B');

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['option_id' => $optionB->id])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertDatabaseCount('vote_ballots', 1);
        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $optionB->id,
        ]);

        $otherVote = $this->createVote($family, $admin, ['question' => '另一投票'], ['其他']);
        $otherOption = $otherVote->options()->firstOrFail();

        $this->actingAs($member, 'web')
            ->from("/portal/votes/{$vote->id}")
            ->post("/portal/votes/{$vote->id}/ballot", ['option_id' => $otherOption->id])
            ->assertSessionHasErrors('option_id');

        $this->actingAs($member, 'web')
            ->from("/portal/votes/{$vote->id}")
            ->post("/portal/votes/{$vote->id}/ballot", ['choice' => 'a'])
            ->assertSessionHasErrors('option_id');

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $optionB->id,
        ]);
    }

    public function test_closed_vote_is_read_only_and_only_creator_or_admin_can_close(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);
        $options = $vote->options()->get();
        $optionA = $options[0];
        $optionB = $options[1];

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['option_id' => $optionA->id])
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
            ->post("/portal/votes/{$vote->id}/ballot", ['option_id' => $optionB->id])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]))
            ->assertSessionHas('error', '投票已结束，无法投票或改票');

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $optionA->id,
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
        $otherOption = $otherVote->options()->firstOrFail();

        $this->actingAs($member, 'web')
            ->get('/portal/votes')
            ->assertOk()
            ->assertSee('本家庭投票')
            ->assertDontSee('别家投票');

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$otherVote->id}")
            ->assertStatus(404);

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$otherVote->id}/ballot", ['option_id' => $otherOption->id])
            ->assertStatus(404);

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$otherVote->id}/close")
            ->assertStatus(404);

        $this->assertDatabaseCount('vote_ballots', 0);
    }
}
