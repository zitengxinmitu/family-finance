<?php

namespace Tests\Feature;

use App\Filament\Resources\VoteResource;
use App\Filament\Resources\VoteResource\Pages\CreateVote;
use App\Filament\Resources\VoteResource\Pages\ListVotes;
use App\Filament\Widgets\VoteOverview;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Vote\Models\Vote;
use App\Modules\Vote\Models\VoteBallot;
use App\Support\AdminPermissions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use ReflectionMethod;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AdminVoteTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Repeater::fake();
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $email = 'vote-admin@example.com'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => $email,
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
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

    private function createPlatformVote(Family $family, Admin $admin, array $overrides = [], array $options = ['火锅', '烧烤']): Vote
    {
        $vote = Vote::create(array_merge([
            'family_id' => $family->id,
            'created_by' => null,
            'created_by_admin_id' => $admin->id,
            'question' => '平台代发起投票',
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

    public function test_admin_dashboard_vote_widget_counts_open_closed_and_total(): void
    {
        $owner = $this->makeUser('张三');
        $family = $this->createFamilyAs($owner, '张家');
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');

        $this->createVote($family, $owner, ['question' => '进行中投票']);
        $this->createVote($family, $owner, [
            'question' => '已过期投票',
            'ends_at' => now()->subMinute(),
        ]);
        $this->createVote($family, $owner, [
            'question' => '已手动结束投票',
            'closed_at' => now(),
        ]);

        Livewire::test(VoteOverview::class)
            ->assertSee('家庭投票')
            ->assertSee('进行中投票数')
            ->assertSee('已结束投票数')
            ->assertSee('累计投票数')
            ->assertSee('查看全部投票')
            ->assertSeeHtml('href="'.VoteResource::getUrl('index').'"');

        $method = new ReflectionMethod(VoteOverview::class, 'getStats');
        $method->setAccessible(true);
        $stats = $method->invoke(new VoteOverview());

        $this->assertSame('1', $stats[0]->getValue());
        $this->assertSame('2', $stats[1]->getValue());
        $this->assertSame('3', $stats[2]->getValue());
    }

    public function test_vote_resource_lists_all_families_with_counts_search_and_status_filter(): void
    {
        $ownerA = $this->makeUser('张三');
        $familyA = $this->createFamilyAs($ownerA, '张家');
        $ownerB = $this->makeUser('王五');
        $familyB = $this->createFamilyAs($ownerB, '李家');

        $voterA = $this->makeUser('李四');
        $voterB = $this->makeUser('赵六');
        $voterC = $this->makeUser('孙七');

        $openVote = $this->createVote($familyA, $ownerA, ['question' => '周末家庭聚餐去哪']);
        $openOptions = $openVote->options()->get();
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $voterA->id, 'option_id' => $openOptions[0]->id]);
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $voterB->id, 'option_id' => $openOptions[0]->id]);
        VoteBallot::create(['vote_id' => $openVote->id, 'user_id' => $voterC->id, 'option_id' => $openOptions[1]->id]);

        $expiredVote = $this->createVote($familyB, $ownerB, [
            'question' => '暑假旅行目的地',
            'ends_at' => now()->subMinute(),
        ], ['海边', '山里']);

        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');

        $this->get('/admin/votes')
            ->assertOk()
            ->assertSee('家庭投票')
            ->assertSee('张家')
            ->assertSee('李家')
            ->assertSee('周末家庭聚餐去哪')
            ->assertSee('选项概览')
            ->assertSee('火锅 2 / 烧烤 1')
            ->assertSee('海边 0 / 山里 0')
            ->assertSee('进行中')
            ->assertSee('已结束')
            ->assertSee('张三')
            ->assertSee('王五');

        Livewire::test(ListVotes::class)
            ->assertCanSeeTableRecords([$openVote, $expiredVote])
            ->searchTable('聚餐')
            ->assertCanSeeTableRecords([$openVote])
            ->assertCanNotSeeTableRecords([$expiredVote])
            ->searchTable(null)
            ->filterTable('status', Vote::STATUS_OPEN)
            ->assertCanSeeTableRecords([$openVote])
            ->assertCanNotSeeTableRecords([$expiredVote])
            ->resetTableFilters()
            ->filterTable('status', Vote::STATUS_CLOSED)
            ->assertCanSeeTableRecords([$expiredVote])
            ->assertCanNotSeeTableRecords([$openVote]);
    }

    public function test_vote_resource_allows_platform_create_but_remains_read_only_for_edit_and_delete(): void
    {
        $owner = $this->makeUser('张三');
        $family = $this->createFamilyAs($owner, '张家');
        $vote = $this->createVote($family, $owner);

        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'vote-super@example.com');
        $this->actingAs($super, 'admin');

        $this->assertTrue(VoteResource::canCreate());
        $this->assertFalse(VoteResource::canEdit($vote));
        $this->assertFalse(VoteResource::canDelete($vote));
        $this->assertFalse(VoteResource::canDeleteAny());

        $this->get('/admin/votes/create')->assertOk()->assertSee('发起投票');
        $this->get("/admin/votes/{$vote->id}/edit")->assertNotFound();
        $this->get("/admin/votes/{$vote->id}")->assertNotFound();

        $this->assertDatabaseCount('votes', 1);
        $this->assertDatabaseCount('vote_ballots', 0);

        $readOnly = $this->makeAdmin(Admin::ROLE_READ_ONLY, 'vote-readonly@example.com');
        $this->assertTrue(AdminPermissions::allows($readOnly, AdminPermissions::VIEW_VOTES));
        $this->assertFalse(AdminPermissions::allows($readOnly, AdminPermissions::CREATE_VOTES));

        $this->actingAs($readOnly, 'admin');
        $this->flushSession();
        $this->get('/admin/votes')->assertOk();
        $this->assertTrue(VoteResource::canViewAny());
        $this->assertFalse(VoteResource::canCreate());
        $this->get('/admin/votes/create')->assertForbidden();
    }

    public function test_super_admin_and_operator_can_create_vote_from_admin_panel(): void
    {
        $owner = $this->makeUser('张三');
        $family = $this->createFamilyAs($owner, '张家');

        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'vote-super-create@example.com');
        $this->actingAs($super, 'admin');

        $this->assertTrue(AdminPermissions::allows($super, AdminPermissions::CREATE_VOTES));
        $this->assertTrue(VoteResource::canCreate());
        $this->get('/admin/votes/create')
            ->assertOk()
            ->assertSee('发起投票')
            ->assertSee('投票问题');

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '  周末家庭聚餐去哪  ',
                'description' => '  一起决定  ',
                'options' => [
                    ['label' => '  火锅  '],
                    ['label' => ' 烧烤 '],
                    ['label' => ' 日料 '],
                ],
                'ends_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(VoteResource::getUrl('index'));

        $superVote = Vote::query()->where('question', '周末家庭聚餐去哪')->firstOrFail();
        $this->assertNull($superVote->created_by);
        $this->assertSame($super->id, (int) $superVote->created_by_admin_id);
        $this->assertTrue($superVote->isPlatformCreated());
        $this->assertSame('一起决定', $superVote->description);
        $this->assertSame(['火锅', '烧烤', '日料'], $superVote->options()->pluck('label')->all());
        $this->assertSame([1, 2, 3], $superVote->options()->pluck('sort_order')->all());
        $this->assertNotNull($superVote->ends_at);

        $operator = $this->makeAdmin(Admin::ROLE_OPERATOR, 'vote-operator-create@example.com');
        $this->actingAs($operator, 'admin');
        $this->flushSession();

        $this->assertTrue(AdminPermissions::allows($operator, AdminPermissions::CREATE_VOTES));
        $this->assertTrue(VoteResource::canCreate());
        $this->get('/admin/votes/create')->assertOk();

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '暑假旅行目的地',
                'options' => [
                    ['label' => '海边'],
                    ['label' => '山里'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(VoteResource::getUrl('index'));

        $operatorVote = Vote::query()->where('question', '暑假旅行目的地')->firstOrFail();
        $this->assertNull($operatorVote->created_by);
        $this->assertSame($operator->id, (int) $operatorVote->created_by_admin_id);
        $this->assertNull($operatorVote->ends_at);
        $this->assertSame(['海边', '山里'], $operatorVote->options()->pluck('label')->all());

        $this->get('/admin/votes')
            ->assertOk()
            ->assertSee('平台运营')
            ->assertSee('周末家庭聚餐去哪')
            ->assertSee('暑假旅行目的地');
    }

    public function test_finance_and_read_only_cannot_create_vote_from_admin_panel(): void
    {
        $owner = $this->makeUser('张三');
        $this->createFamilyAs($owner, '张家');

        $roles = [
            Admin::ROLE_FINANCE => 'vote-finance-create@example.com',
            Admin::ROLE_READ_ONLY => 'vote-readonly-create@example.com',
        ];

        foreach ($roles as $role => $email) {
            $admin = $this->makeAdmin($role, $email);
            $this->actingAs($admin, 'admin');
            $this->flushSession();

            $this->assertFalse(AdminPermissions::allows($admin, AdminPermissions::CREATE_VOTES));
            $this->assertFalse(VoteResource::canCreate());
            $this->get('/admin/votes')->assertOk();
            $this->get('/admin/votes/create')->assertForbidden();
            Livewire::test(ListVotes::class)->assertActionHidden('create');
        }

        $this->assertDatabaseCount('votes', 0);
    }

    public function test_admin_create_vote_form_validates_with_chinese_messages(): void
    {
        $owner = $this->makeUser('张三');
        $family = $this->createFamilyAs($owner, '张家');
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'vote-validate@example.com');
        $this->actingAs($super, 'admin');

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => null,
                'question' => '',
                'options' => [],
            ])
            ->call('create')
            ->assertHasFormErrors([
                'family_id' => '请选择家庭',
                'question' => '请输入投票问题',
                'options' => '至少需要 2 个选项',
            ]);

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => str_repeat('问', 101),
                'description' => str_repeat('说', 501),
                'options' => [
                    ['label' => str_repeat('选', 51)],
                    ['label' => 'B'],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors([
                'question' => '投票问题不能超过 100 字',
                'description' => '投票说明不能超过 500 字',
            ])
            ->assertHasErrors();

        $longLabel = Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '问题',
                'options' => [
                    ['label' => str_repeat('选', 51)],
                    ['label' => 'B'],
                ],
            ])
            ->call('create');

        $this->assertStringContainsString('选项不能超过 50 字', collect($longLabel->errors()->all())->implode(' '));

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '问题',
                'options' => [
                    ['label' => '火锅'],
                    ['label' => ' 火锅 '],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['options' => '选项不能重复']);

        $emptyLabel = Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '问题',
                'options' => [
                    ['label' => ''],
                    ['label' => 'B'],
                ],
            ])
            ->call('create');

        $this->assertStringContainsString('选项不能为空', collect($emptyLabel->errors()->all())->implode(' '));

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '问题',
                'options' => array_map(fn (int $i): array => ['label' => '选项'.$i], range(1, 11)),
            ])
            ->call('create')
            ->assertHasFormErrors(['options' => '最多只能设置 10 个选项']);

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '问题',
                'options' => [
                    ['label' => 'A'],
                    ['label' => 'B'],
                ],
                'ends_at' => now()->subHour()->format('Y-m-d H:i:s'),
            ])
            ->call('create')
            ->assertHasFormErrors(['ends_at' => '截止时间必须晚于当前时间']);

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => 999999,
                'question' => '问题',
                'options' => [
                    ['label' => 'A'],
                    ['label' => 'B'],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['family_id' => '所选家庭不存在']);

        $this->assertDatabaseCount('votes', 0);
        $this->assertDatabaseCount('vote_options', 0);
    }

    public function test_platform_vote_shows_platform_creator_and_family_member_can_view_and_vote_in_portal(): void
    {
        $owner = $this->makeUser('张三');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makeUser('李四');
        $this->addMember($family, $member, 'member');

        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'vote-platform-portal@example.com');
        $this->actingAs($super, 'admin');

        Livewire::test(CreateVote::class)
            ->fillForm([
                'family_id' => $family->id,
                'question' => '平台代发起投票',
                'description' => '平台运营代发起',
                'options' => [
                    ['label' => '方案 A'],
                    ['label' => '方案 B'],
                    ['label' => '方案 C'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $vote = Vote::query()->where('question', '平台代发起投票')->firstOrFail();
        $options = $vote->options()->get();
        $this->assertSame(['方案 A', '方案 B', '方案 C'], $options->pluck('label')->all());

        $this->get('/admin/votes')
            ->assertOk()
            ->assertSee('平台代发起投票')
            ->assertSee('平台运营');

        $this->actingAs($member, 'web')
            ->get('/portal/votes')
            ->assertOk()
            ->assertSee('平台代发起投票')
            ->assertSee('平台运营')
            ->assertSee('A · 方案 A')
            ->assertSee('B · 方案 B')
            ->assertSee('C · 方案 C');

        $this->actingAs($member, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('平台代发起投票')
            ->assertSee('平台运营')
            ->assertSee('投给 A')
            ->assertSee('投给 C')
            ->assertDontSee('提前结束投票');

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['option_id' => $options[0]->id])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $options[0]->id,
        ]);

        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/ballot", ['option_id' => $options[1]->id])
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertDatabaseHas('vote_ballots', [
            'vote_id' => $vote->id,
            'user_id' => $member->id,
            'option_id' => $options[1]->id,
        ]);

        // created_by 为空时不能按发起人匹配，普通成员不能结束
        $this->actingAs($member, 'web')
            ->post("/portal/votes/{$vote->id}/close")
            ->assertStatus(403);

        // 家庭管理员仍可结束
        $this->actingAs($owner, 'web')
            ->get("/portal/votes/{$vote->id}")
            ->assertOk()
            ->assertSee('提前结束投票');

        $this->actingAs($owner, 'web')
            ->post("/portal/votes/{$vote->id}/close")
            ->assertRedirect(route('portal.votes.show', ['vote' => $vote->id]));

        $this->assertNotNull($vote->fresh()->closed_at);
    }

    public function test_platform_vote_is_visible_and_votable_via_api(): void
    {
        $owner = $this->makeUser('张三');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makeUser('李四');
        $this->addMember($family, $member, 'member');

        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'vote-platform-api@example.com');
        $vote = $this->createPlatformVote($family, $super, ['question' => '平台 API 投票']);
        $options = $vote->options()->get();

        Sanctum::actingAs($member);

        $this->getJson('/api/v1/votes')
            ->assertOk()
            ->assertJsonPath('data.list.0.question', '平台 API 投票')
            ->assertJsonPath('data.list.0.created_by.id', null)
            ->assertJsonPath('data.list.0.created_by.name', '平台运营')
            ->assertJsonPath('data.list.0.options.0.label', '火锅')
            ->assertJsonPath('data.list.0.options.1.label', '烧烤');

        $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertOk()
            ->assertJsonPath('data.vote.created_by.id', null)
            ->assertJsonPath('data.vote.created_by.name', '平台运营')
            ->assertJsonPath('data.vote.can_close', false)
            ->assertJsonPath('data.vote.options.0.voters', []);

        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $options[0]->id])
            ->assertOk()
            ->assertJsonPath('data.vote.options.0.count', 1)
            ->assertJsonPath('data.vote.my_option_id', $options[0]->id);

        $this->postJson("/api/v1/votes/{$vote->id}/ballot", ['option_id' => $options[1]->id])
            ->assertOk()
            ->assertJsonPath('data.vote.options.0.count', 0)
            ->assertJsonPath('data.vote.options.1.count', 1)
            ->assertJsonPath('data.vote.my_option_id', $options[1]->id);

        $this->postJson("/api/v1/votes/{$vote->id}/close")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001);

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/votes/{$vote->id}")
            ->assertOk()
            ->assertJsonPath('data.vote.can_close', true);

        $this->postJson("/api/v1/votes/{$vote->id}/close")
            ->assertOk()
            ->assertJsonPath('data.vote.status', 'closed');
    }

    public function test_guest_is_redirected_from_votes_page(): void
    {
        $this->get('/admin/votes')->assertRedirect(route('filament.admin.auth.login'));
    }
}
