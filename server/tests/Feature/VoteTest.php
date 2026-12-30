<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Models\VoteBallot;
use App\Modules\Vote\Models\VoteOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class VoteTest extends TestCase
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

    public function test_create_vote_trims_fields_and_returns_detail(): void
    {
        [$admin, , , $family] = $this->seedFamily();
        Sanctum::actingAs($admin);

        $this->travelTo(Carbon::parse('2026-12-23 20:00:00'));

        $response = $this->postJson('/api/v1/votes', [
            'question' => '  周末家庭聚餐去哪  ',
            'options' => ['  火锅  ', ' 烧烤 ', '  日料  '],
            'ends_at' => '2026-12-26 20:00:00',
        ])
            ->assertStatus(201)
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.vote.question', '周末家庭聚餐去哪')
            ->assertJsonPath('data.vote.description', '')
            ->assertJsonPath('data.vote.options.0.label', '火锅')
            ->assertJsonPath('data.vote.options.0.count', 0)
            ->assertJsonPath('data.vote.options.1.label', '烧烤')
            ->assertJsonPath('data.vote.options.1.count', 0)
            ->assertJsonPath('data.vote.options.2.label', '日料')
            ->assertJsonPath('data.vote.options.2.count', 0)
            ->assertJsonPath('data.vote.options.0.voters', [])
            ->assertJsonPath('data.vote.options.1.voters', [])
            ->assertJsonPath('data.vote.options.2.voters', [])
            ->assertJsonPath('data.vote.total', 0)
            ->assertJsonPath('data.vote.my_option_id', null)
            ->assertJsonPath('data.vote.status', 'open')
            ->assertJsonPath('data.vote.created_by.id', $admin->id)
            ->assertJsonPath('data.vote.created_by.name', '张三')
            ->assertJsonPath('data.vote.ends_at', '2026-12-26 20:00:00')
            ->assertJsonPath('data.vote.created_at', '2026-12-23 20:00:00')
            ->assertJsonPath('data.vote.can_create', true)
            ->assertJsonPath('data.vote.can_close', true)
            ->assertJsonMissingPath('data.vote.option_a')
            ->assertJsonMissingPath('data.vote.option_b')
            ->assertJsonMissingPath('data.vote.my_choice')
            ->assertJsonMissingPath('data.vote.voters');

        $voteId = (int) $response->json('data.vote.id');
        $this->assertIsInt($response->json('data.vote.options.0.id'));
        $this->assertIsInt($response->json('data.vote.options.1.id'));
        $this->assertIsInt($response->json('data.vote.options.2.id'));

        $this->assertDatabaseHas('votes', [
            'id' => $voteId,
            'family_id' => $family->id,
            'created_by' => $admin->id,
            'question' => '周末家庭聚餐去哪',
        ]);
        $this->assertDatabaseCount('vote_options', 3);
        $this->assertDatabaseHas('vote_options', [
            'vote_id' => $voteId,
            'label' => '火锅',
            'sort_order' => 1,
        ]);
        $this->assertDatabaseHas('vote_options', [
            'vote_id' => $voteId,
            'label' => '烧烤',
            'sort_order' => 2,
        ]);
        $this->assertDatabaseHas('vote_options', [
            'vote_id' => $voteId,
            'label' => '日料',
            'sort_order' => 3,
        ]);
    }

    public function test_create_vote_allows_admin_role_and_null_ends_at(): void
    {
        [, , , $family] = $this->seedFamily();
        $familyAdmin = $this->makeUser('管理员');
        $this->addMember($family, $familyAdmin, 'admin');
        Sanctum::actingAs($familyAdmin);

        $this->postJson('/api/v1/votes', [
            'question' => '买什么',
            'description' => ' 说明 ',
            'options' => ['A', 'B'],
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.vote.description', '说明')
            ->assertJsonPath('data.vote.options.0.label', 'A')
            ->assertJsonPath('data.vote.options.1.label', 'B')
            ->assertJsonPath('data.vote.ends_at', null)
            ->assertJsonPath('data.vote.status', 'open')
            ->assertJsonPath('data.vote.can_create', true);

        $this->assertDatabaseHas('votes', [
            'family_id' => $family->id,
            'question' => '买什么',
            'created_by' => $familyAdmin->id,
        ]);
        $this->assertDatabaseCount('vote_options', 2);
    }

    public function test_member_cannot_create_vote(): void
    {
        [, $member, , $family] = $this->seedFamily();
        Sanctum::actingAs($member);

        $this->postJson('/api/v1/votes', [
            'question' => '买什么',
            'options' => ['A', 'B'],
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '仅家庭管理员可发起投票');

        $this->postJson('/api/v1/votes', [
            'family_id' => $family->id,
            'question' => '买什么',
            'options' => ['A', 'B'],
        ])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '仅家庭管理员可发起投票');

        $this->assertDatabaseCount('votes', 0);
        $this->assertDatabaseCount('vote_options', 0);
    }

    public function test_create_vote_rejects_invalid_options_and_ends_at(): void
    {
        [$admin] = $this->seedFamily();
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/votes', [
            'question' => '问题',
            'options' => [' 火锅 ', '火锅'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '选项不能重复');

        $this->postJson('/api/v1/votes', [
            'question' => '问题',
            'options' => ['只有一项'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '至少需要 2 个选项');

        $this->postJson('/api/v1/votes', [
            'question' => '问题',
            'options' => array_map(fn (int $i): string => '选项'.$i, range(1, 11)),
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '最多只能设置 10 个选项');

        $this->postJson('/api/v1/votes', [
            'question' => '问题',
            'options' => ['A', '   '],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '选项不能为空');

        $this->postJson('/api/v1/votes', [
            'question' => '问题',
            'options' => ['A', str_repeat('选', 51)],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '选项不能超过 50 字');

        $this->postJson('/api/v1/votes', [
            'question' => '问题',
            'options' => ['A', 'B'],
            'ends_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);

        $this->postJson('/api/v1/votes', [
            'question' => str_repeat('问', 101),
            'options' => ['A', 'B'],
            'description' => str_repeat('说', 501),
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001);

        $this->assertDatabaseCount('votes', 0);
        $this->assertDatabaseCount('vote_options', 0);
    }

    public function test_list_filters_status_and_paginates(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();

        $open1 = $this->createVote($family, $admin, ['question' => '开放1', 'created_at' => now()->subMinutes(3)]);
        $open2 = $this->createVote($family, $admin, [
            'question' => '开放2',
            'created_at' => now()->subMinutes(2),
        ], ['火锅', '烧烤', '日料']);
        $closed = $this->createVote($family, $admin, [
            'question' => '已闭',
            'closed_at' => now()->subMinute(),
            'created_at' => now()->subMinute(),
        ]);
        $expired = $this->createVote($family, $admin, [
            'question' => '过期',
            'ends_at' => now()->subMinute(),
            'created_at' => now()->subSeconds(30),
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/votes?status=open&page=1&page_size=1')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.pagination.page', 1)
            ->assertJsonPath('data.pagination.page_size', 1)
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonCount(1, 'data.list')
            ->assertJsonPath('data.list.0.id', $open2->id)
            ->assertJsonPath('data.list.0.can_create', true)
            ->assertJsonPath('data.list.0.options.0.label', '火锅')
            ->assertJsonPath('data.list.0.options.1.label', '烧烤')
            ->assertJsonPath('data.list.0.options.2.label', '日料')
            ->assertJsonPath('data.list.0.my_option_id', null)
            ->assertJsonMissingPath('data.list.0.can_close')
            ->assertJsonMissingPath('data.list.0.options.0.voters');

        $page2 = $this->getJson('/api/v1/votes?status=open&page=2&page_size=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.page', 2)
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.list.0.id', $open1->id);

        $this->assertSame('open', $page2->json('data.list.0.status'));

        Sanctum::actingAs($member);
        $this->getJson('/api/v1/votes?status=open')
            ->assertOk()
            ->assertJsonPath('data.list.0.can_create', false);

        $closedList = $this->getJson('/api/v1/votes?status=closed&page=1&page_size=20')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonCount(2, 'data.list');

        $ids = collect($closedList->json('data.list'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$closed->id, $expired->id], $ids);
        $this->assertSame('closed', collect($closedList->json('data.list'))->firstWhere('id', $expired->id)['status']);
    }

    public function test_list_is_isolated_by_family(): void
    {
        [$admin, , , $family] = $this->seedFamily();
        $this->createVote($family, $admin, ['question' => '本家庭']);

        $otherAdmin = $this->makeUser('别家');
        $otherFamily = $this->createFamilyAs($otherAdmin, '李家');
        $otherVote = $this->createVote($otherFamily, $otherAdmin, ['question' => '别家投票']);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/votes')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.list.0.question', '本家庭');

        $this->getJson("/api/v1/votes?family_id={$otherFamily->id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->getJson("/api/v1/votes/{$otherVote->id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);
    }

    public function test_vote_and_change_vote_do_not_double_count(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin, [], ['火锅', '烧烤', '日料']);
        $options = $vote->options()->get();
        $optionA = $options[0];
        $optionB = $options[1];

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $optionA->id])
            ->assertOk()
            ->assertJsonPath('data.vote.options.0.count', 1)
            ->assertJsonPath('data.vote.options.1.count', 0)
            ->assertJsonPath('data.vote.options.2.count', 0)
            ->assertJsonPath('data.vote.total', 1)
            ->assertJsonPath('data.vote.my_option_id', $optionA->id);

        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $optionA->id])
            ->assertOk()
            ->assertJsonPath('data.vote.options.0.count', 1)
            ->assertJsonPath('data.vote.total', 1);

        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $optionB->id])
            ->assertOk()
            ->assertJsonPath('data.vote.options.0.count', 0)
            ->assertJsonPath('data.vote.options.1.count', 1)
            ->assertJsonPath('data.vote.total', 1)
            ->assertJsonPath('data.vote.my_option_id', $optionB->id);

        $this->assertDatabaseCount('vote_ballots', 1);
        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $optionB->id,
        ]);

        // 提交不属于该投票的选项
        $otherVote = $this->createVote($family, $admin, ['question' => '另一投票'], ['其他']);
        $otherOption = $otherVote->options()->firstOrFail();
        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $otherOption->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '所选选项不属于该投票');

        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => 999999])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '所选选项不属于该投票');

        // 旧 choice 字段已下线
        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['choice' => 'a'])
            ->assertStatus(422)
            ->assertJsonPath('code', 10001)
            ->assertJsonPath('message', '请选择投票选项');

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $optionB->id,
        ]);
    }

    public function test_detail_voters_tie_and_zero_votes(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);
        $options = $vote->options()->get();
        $optionA = $options[0];
        $optionB = $options[1];

        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertOk()
            ->assertJsonPath('data.vote.total', 0)
            ->assertJsonPath('data.vote.options.0.id', $optionA->id)
            ->assertJsonPath('data.vote.options.0.count', 0)
            ->assertJsonPath('data.vote.options.0.voters', [])
            ->assertJsonPath('data.vote.options.1.id', $optionB->id)
            ->assertJsonPath('data.vote.options.1.count', 0)
            ->assertJsonPath('data.vote.options.1.voters', [])
            ->assertJsonPath('data.vote.my_option_id', null)
            ->assertJsonPath('data.vote.can_close', true)
            ->assertJsonMissingPath('data.vote.voters');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $optionA->id])->assertOk();

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $optionB->id])->assertOk();

        $response = $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertOk()
            ->assertJsonPath('data.vote.total', 2)
            ->assertJsonPath('data.vote.options.0.count', 1)
            ->assertJsonPath('data.vote.options.1.count', 1)
            ->assertJsonPath('data.vote.my_option_id', $optionB->id)
            ->assertJsonPath('data.vote.can_create', false)
            ->assertJsonPath('data.vote.can_close', false)
            ->assertJsonPath('data.vote.options.0.voters.0.member_id', $admin->id)
            ->assertJsonPath('data.vote.options.0.voters.0.name', '张三')
            ->assertJsonPath('data.vote.options.1.voters.0.member_id', $member->id)
            ->assertJsonPath('data.vote.options.1.voters.0.name', '李四');

        $this->assertCount(1, $response->json('data.vote.options.0.voters'));
        $this->assertCount(1, $response->json('data.vote.options.1.voters'));

        // 管理员也是非发起人，但可结束
        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertJsonPath('data.vote.can_create', true)
            ->assertJsonPath('data.vote.can_close', true);
    }

    public function test_expired_vote_is_closed_and_rejects_ballot(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin, [
            'ends_at' => now()->subMinute(),
        ]);
        $option = $vote->options()->firstOrFail();

        Sanctum::actingAs($member);
        $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertOk()
            ->assertJsonPath('data.vote.status', 'closed')
            ->assertJsonPath('data.vote.can_close', false);

        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $option->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);

        $this->assertDatabaseCount('vote_ballots', 0);
    }

    public function test_non_member_cannot_access_vote(): void
    {
        [$admin, , , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);
        $option = $vote->options()->firstOrFail();
        $outsider = $this->makeUser('外人');

        Sanctum::actingAs($outsider);
        $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $option->id])
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        $this->postJson("/api/v1/votes/{$vote->id}/close")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);
    }

    public function test_only_creator_or_admin_can_close(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/votes/{$vote->id}/close")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        // 普通成员发起的投票，发起人可结束
        $memberVote = $this->createVote($family, $member);
        Sanctum::actingAs($member);
        $this->postJson("/api/v1/votes/{$memberVote->id}/close")
            ->assertOk()
            ->assertJsonPath('data.vote.status', 'closed')
            ->assertJsonPath('data.vote.can_close', false);

        // 管理员可结束其他成员发起的投票
        $another = $this->createVote($family, $member);
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/votes/{$another->id}/close")
            ->assertOk()
            ->assertJsonPath('data.vote.status', 'closed');

        $this->assertDatabaseHas('votes', ['id' => $vote->id, 'closed_at' => null]);
        $this->assertDatabaseMissing('votes', ['id' => $memberVote->id, 'closed_at' => null]);
    }

    public function test_closed_vote_is_read_only(): void
    {
        [$admin, $member, , $family] = $this->seedFamily();
        $vote = $this->createVote($family, $admin);
        $option = $vote->options()->firstOrFail();

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/votes/{$vote->id}/close")->assertOk();

        Sanctum::actingAs($member);
        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $option->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/votes/{$vote->id}/close")
            ->assertStatus(409)
            ->assertJsonPath('code', 40001);

        $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertOk()
            ->assertJsonPath('data.vote.status', 'closed')
            ->assertJsonPath('data.vote.can_close', false);
    }
}
