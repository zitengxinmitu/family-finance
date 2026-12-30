<?php

namespace Tests\Feature;

use App\Filament\Resources\AnnouncementResource\Pages\CreateAnnouncement;
use App\Filament\Resources\AnnouncementResource\Pages\EditAnnouncement;
use App\Filament\Resources\AnnouncementResource\Pages\ListAnnouncements;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Models\AnnouncementRead;
use App\Modules\Notification\Services\AnnouncementService;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $email = 'announce-admin@example.com'): Admin
    {
        return Admin::create([
            'name' => '运营管理员',
            'email' => $email,
            'password' => 'admin-secret-123',
        ]);
    }

    private function makeUserWithEmail(string $name, string $email, string $password = 'secret123'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
    }

    private function makeAnnouncement(Admin $admin, array $attributes = []): Announcement
    {
        return Announcement::create(array_merge([
            'family_id' => null,
            'title' => '测试公告',
            'content' => '公告正文内容',
            'status' => Announcement::STATUS_DRAFT,
            'published_at' => null,
            'admin_id' => $admin->id,
        ], $attributes));
    }

    public function test_guest_cannot_access_admin_or_portal_announcements(): void
    {
        $loginUrl = route('filament.admin.auth.login');

        $this->get('/admin/announcements')->assertRedirect($loginUrl);
        $this->get('/admin/announcements/create')->assertRedirect($loginUrl);

        $this->get('/portal/announcements')->assertRedirect(route('portal.login'));
        $this->get('/portal/announcements/1')->assertRedirect(route('portal.login'));
    }

    public function test_portal_user_cannot_access_admin_announcement_management(): void
    {
        $user = $this->makeUserWithEmail('普通用户', 'user@example.com');

        $this->actingAs($user, 'web')
            ->get('/admin/announcements')
            ->assertRedirect(route('filament.admin.auth.login'));

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_admin_can_create_update_publish_unpublish_and_delete_announcement(): void
    {
        $admin = $this->makeAdmin();
        $owner = $this->makeUserWithEmail('张三', 'zhang@example.com');
        $family = $this->createFamilyAs($owner, '张家');

        $this->actingAs($admin, 'admin');

        Livewire::test(CreateAnnouncement::class)
            ->assertFormFieldExists('content', fn ($field): bool => $field instanceof RichEditor && $field->isRequired());

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'title' => '',
                'content' => '',
                'family_id' => 99999,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'title' => '请输入公告标题',
                'content' => '请输入公告内容',
                'family_id' => '所选家庭不存在',
            ]);

        $richContent = '<p>本周六凌晨 <strong>02:00-04:00</strong> 维护。</p><p>请提前安排。</p>';

        Livewire::test(CreateAnnouncement::class)
            ->fillForm([
                'title' => '系统升级公告',
                'content' => $richContent,
                'family_id' => $family->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $announcement = Announcement::query()->firstOrFail();
        $this->assertSame('系统升级公告', $announcement->title);
        $this->assertSame($family->id, $announcement->family_id);
        $this->assertSame($richContent, $announcement->content);
        $this->assertSame(Announcement::STATUS_PUBLISHED, $announcement->status);
        $this->assertNotNull($announcement->published_at);
        $this->assertTrue($announcement->published_at->between(now()->subMinute(), now()->addMinute()));
        $this->assertSame($admin->id, $announcement->admin_id);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'user_id' => null,
            'family_id' => $family->id,
            'action' => 'announcement.create',
            'target_type' => 'announcement',
            'target_id' => $announcement->id,
        ]);

        $updatedContent = '<p>更新后的<em>公告</em>内容</p>';

        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getRouteKey()])
            ->fillForm([
                'title' => '系统升级公告（更新）',
                'content' => $updatedContent,
                'family_id' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $announcement->refresh();
        $this->assertSame('系统升级公告（更新）', $announcement->title);
        $this->assertSame($updatedContent, $announcement->content);
        $this->assertNull($announcement->family_id);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'announcement.update',
            'target_id' => $announcement->id,
        ]);

        Livewire::test(ListAnnouncements::class)
            ->callTableAction('unpublish', $announcement)
            ->assertHasNoTableActionErrors();

        $announcement->refresh();
        $this->assertSame(Announcement::STATUS_DRAFT, $announcement->status);
        $this->assertNull($announcement->published_at);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'announcement.unpublish',
            'target_id' => $announcement->id,
        ]);

        Livewire::test(ListAnnouncements::class)
            ->callTableAction('publish', $announcement)
            ->assertHasNoTableActionErrors();

        $announcement->refresh();
        $this->assertSame(Announcement::STATUS_PUBLISHED, $announcement->status);
        $this->assertNotNull($announcement->published_at);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'announcement.publish',
            'target_id' => $announcement->id,
        ]);

        Livewire::test(ListAnnouncements::class)
            ->callTableAction('delete', $announcement);

        $this->assertDatabaseMissing('announcements', ['id' => $announcement->id]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'announcement.delete',
            'target_type' => 'announcement',
            'target_id' => $announcement->id,
        ]);
    }

    public function test_admin_announcement_list_can_be_filtered_by_status_scope_and_keyword(): void
    {
        $admin = $this->makeAdmin();
        $family = $this->createFamilyAs($this->makeUserWithEmail('李四', 'lisi@example.com'), '李家');

        $draftGlobal = $this->makeAnnouncement($admin, [
            'title' => '草稿全员公告',
            'content' => '维护预告',
            'status' => Announcement::STATUS_DRAFT,
            'family_id' => null,
        ]);
        $publishedGlobal = $this->makeAnnouncement($admin, [
            'title' => '已发布全员公告',
            'content' => '年度账单功能上线',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subHour(),
            'family_id' => null,
        ]);
        $publishedFamily = $this->makeAnnouncement($admin, [
            'title' => '李家专属公告',
            'content' => '家庭聚餐通知',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subMinutes(30),
            'family_id' => $family->id,
        ]);

        $this->actingAs($admin, 'admin');

        Livewire::test(ListAnnouncements::class)
            ->assertCanSeeTableRecords([$draftGlobal, $publishedGlobal, $publishedFamily])
            ->filterTable('status', 'draft')
            ->assertCanSeeTableRecords([$draftGlobal])
            ->assertCanNotSeeTableRecords([$publishedGlobal, $publishedFamily])
            ->resetTableFilters()
            ->filterTable('scope', 'global')
            ->assertCanSeeTableRecords([$draftGlobal, $publishedGlobal])
            ->assertCanNotSeeTableRecords([$publishedFamily])
            ->resetTableFilters()
            ->filterTable('scope', 'family')
            ->assertCanSeeTableRecords([$publishedFamily])
            ->assertCanNotSeeTableRecords([$draftGlobal, $publishedGlobal])
            ->resetTableFilters()
            ->filterTable('keyword', ['q' => '年度账单'])
            ->assertCanSeeTableRecords([$publishedGlobal])
            ->assertCanNotSeeTableRecords([$draftGlobal, $publishedFamily]);
    }

    public function test_portal_announcements_visibility_list_dashboard_and_detail(): void
    {
        $admin = $this->makeAdmin();
        $ownerA = $this->makeUserWithEmail('甲家庭管理员', 'a@example.com');
        $familyA = $this->createFamilyAs($ownerA, '甲家庭');
        $ownerB = $this->makeUserWithEmail('乙家庭管理员', 'b@example.com');
        $familyB = $this->createFamilyAs($ownerB, '乙家庭');

        $global = $this->makeAnnouncement($admin, [
            'title' => '全员已发布',
            'content' => '全员可见内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subDays(3),
        ]);
        $familyAnnouncement = $this->makeAnnouncement($admin, [
            'title' => '甲家庭已发布',
            'content' => '甲家庭可见内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subDays(2),
            'family_id' => $familyA->id,
        ]);
        $otherFamilyAnnouncement = $this->makeAnnouncement($admin, [
            'title' => '乙家庭已发布',
            'content' => '乙家庭可见内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
            'family_id' => $familyB->id,
        ]);
        $draft = $this->makeAnnouncement($admin, [
            'title' => '全员草稿',
            'content' => '不应展示',
            'status' => Announcement::STATUS_DRAFT,
        ]);
        $future = $this->makeAnnouncement($admin, [
            'title' => '未来公告',
            'content' => '不应展示',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->addDay(),
        ]);

        $this->actingAs($ownerA, 'web')
            ->get('/portal/announcements')
            ->assertOk()
            ->assertSee('公告')
            ->assertSee($global->title)
            ->assertSee($familyAnnouncement->title)
            ->assertDontSee($otherFamilyAnnouncement->title)
            ->assertDontSee($draft->title)
            ->assertDontSee($future->title);

        $this->actingAs($ownerA, 'web')
            ->get("/portal/announcements/{$global->id}")
            ->assertOk()
            ->assertSee($global->title)
            ->assertSee('全员可见内容');

        $this->actingAs($ownerA, 'web')
            ->get("/portal/announcements/{$familyAnnouncement->id}")
            ->assertOk()
            ->assertSee('甲家庭可见内容');

        $this->actingAs($ownerA, 'web')
            ->get("/portal/announcements/{$otherFamilyAnnouncement->id}")
            ->assertNotFound();

        $this->actingAs($ownerA, 'web')
            ->get("/portal/announcements/{$draft->id}")
            ->assertNotFound();

        $this->actingAs($ownerA, 'web')
            ->get("/portal/announcements/{$future->id}")
            ->assertNotFound();

        $dashboard = $this->actingAs($ownerA, 'web')
            ->get("/portal/families/{$familyA->id}")
            ->assertOk()
            ->assertSee('最新公告')
            ->assertSee(route('portal.announcements.index'))
            ->assertSee($global->title)
            ->assertSee($familyAnnouncement->title)
            ->assertDontSee($otherFamilyAnnouncement->title);

        $this->assertCount(2, $dashboard->viewData('announcements'));
    }

    public function test_portal_dashboard_shows_only_latest_three_announcements(): void
    {
        $admin = $this->makeAdmin();
        $owner = $this->makeUserWithEmail('张三', 'latest@example.com');
        $family = $this->createFamilyAs($owner, '张家');

        foreach ([5, 4, 3, 2, 1] as $daysAgo) {
            $this->makeAnnouncement($admin, [
                'title' => '公告-'.$daysAgo.'天前',
                'content' => '内容',
                'status' => Announcement::STATUS_PUBLISHED,
                'published_at' => now()->subDays($daysAgo),
            ]);
        }

        $response = $this->actingAs($owner, 'web')
            ->get("/portal/families/{$family->id}")
            ->assertOk();

        $announcements = $response->viewData('announcements');
        $this->assertCount(3, $announcements);
        $this->assertSame(['公告-1天前', '公告-2天前', '公告-3天前'], $announcements->pluck('title')->all());
        $response->assertDontSee('公告-4天前')->assertDontSee('公告-5天前');
    }

    public function test_portal_user_without_family_only_sees_global_announcements(): void
    {
        $admin = $this->makeAdmin();
        $lonely = $this->makeUserWithEmail('无家庭用户', 'lonely@example.com');
        $owner = $this->makeUserWithEmail('家庭用户', 'owner@example.com');
        $family = $this->createFamilyAs($owner, '张家');

        $global = $this->makeAnnouncement($admin, [
            'title' => '全员公告',
            'content' => '全员内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subHour(),
        ]);
        $familyAnnouncement = $this->makeAnnouncement($admin, [
            'title' => '家庭公告',
            'content' => '家庭内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subMinutes(10),
            'family_id' => $family->id,
        ]);

        $this->actingAs($lonely, 'web')
            ->get('/portal/announcements')
            ->assertOk()
            ->assertSee($global->title)
            ->assertDontSee($familyAnnouncement->title);

        $this->actingAs($lonely, 'web')
            ->get("/portal/announcements/{$global->id}")
            ->assertOk();

        $this->actingAs($lonely, 'web')
            ->get("/portal/announcements/{$familyAnnouncement->id}")
            ->assertNotFound();
    }

    public function test_api_announcements_auth_membership_and_visibility(): void
    {
        $admin = $this->makeAdmin();
        $ownerA = $this->makeUserWithEmail('甲家庭管理员', 'api-a@example.com');
        $familyA = $this->createFamilyAs($ownerA, '甲家庭');
        $ownerB = $this->makeUserWithEmail('乙家庭管理员', 'api-b@example.com');
        $familyB = $this->createFamilyAs($ownerB, '乙家庭');

        $global = $this->makeAnnouncement($admin, [
            'title' => 'API 全员公告',
            'content' => 'API 全员内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subDays(2),
        ]);
        $familyAnnouncement = $this->makeAnnouncement($admin, [
            'title' => 'API 甲家庭公告',
            'content' => 'API 甲家庭内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subDay(),
            'family_id' => $familyA->id,
        ]);
        $otherFamilyAnnouncement = $this->makeAnnouncement($admin, [
            'title' => 'API 乙家庭公告',
            'content' => 'API 乙家庭内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subHours(2),
            'family_id' => $familyB->id,
        ]);
        $draft = $this->makeAnnouncement($admin, [
            'title' => 'API 草稿',
            'content' => 'API 草稿内容',
            'status' => Announcement::STATUS_DRAFT,
        ]);
        $future = $this->makeAnnouncement($admin, [
            'title' => 'API 未来公告',
            'content' => 'API 未来内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->addHour(),
        ]);

        $this->getJson("/api/v1/announcements?family_id={$familyA->id}")
            ->assertStatus(401);

        Sanctum::actingAs($ownerA);

        $defaultList = $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonCount(2, 'data');

        $this->assertSame(
            ['API 甲家庭公告', 'API 全员公告'],
            collect($defaultList->json('data'))->pluck('title')->all(),
        );

        $this->getJson("/api/v1/announcements?family_id={$familyB->id}")
            ->assertStatus(403);

        $list = $this->getJson("/api/v1/announcements?family_id={$familyA->id}")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonCount(2, 'data');

        $titles = collect($list->json('data'))->pluck('title')->all();
        $this->assertSame(['API 甲家庭公告', 'API 全员公告'], $titles);
        $this->assertNotContains($otherFamilyAnnouncement->title, $titles);
        $this->assertNotContains($draft->title, $titles);
        $this->assertNotContains($future->title, $titles);

        $this->getJson("/api/v1/announcements/{$familyAnnouncement->id}?family_id={$familyA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $familyAnnouncement->id)
            ->assertJsonPath('data.title', 'API 甲家庭公告')
            ->assertJsonPath('data.family_id', $familyA->id);

        $this->getJson("/api/v1/announcements/{$global->id}?family_id={$familyA->id}")
            ->assertOk()
            ->assertJsonPath('data.family_id', null);

        $this->getJson("/api/v1/announcements/{$otherFamilyAnnouncement->id}?family_id={$familyA->id}")
            ->assertStatus(404);

        $this->getJson("/api/v1/announcements/{$draft->id}?family_id={$familyA->id}")
            ->assertStatus(404);

        $this->getJson("/api/v1/announcements/{$future->id}?family_id={$familyA->id}")
            ->assertStatus(404);

        // 缺省 family_id 时仍按当前用户所属家庭校验可见性
        $this->getJson("/api/v1/announcements/{$familyAnnouncement->id}")
            ->assertOk();

        $this->getJson("/api/v1/announcements/{$otherFamilyAnnouncement->id}")
            ->assertStatus(404);
    }

    public function test_api_announcement_read_is_idempotent_and_reflects_is_read(): void
    {
        $admin = $this->makeAdmin();
        $owner = $this->makeUserWithEmail('已读用户', 'read-owner@example.com');
        $family = $this->createFamilyAs($owner, '已读家庭');
        $other = $this->makeUserWithEmail('其他成员', 'read-other@example.com');
        $this->addMember($family, $other, 'member');

        $global = $this->makeAnnouncement($admin, [
            'title' => '全员已读公告',
            'content' => '全员内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subHour(),
        ]);
        $familyAnnouncement = $this->makeAnnouncement($admin, [
            'title' => '家庭已读公告',
            'content' => '家庭内容',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subMinutes(30),
            'family_id' => $family->id,
        ]);

        $this->postJson("/api/v1/announcements/{$global->id}/read")
            ->assertStatus(401)
            ->assertJsonPath('code', 10003);

        Sanctum::actingAs($owner);

        $this->getJson("/api/v1/announcements?family_id={$family->id}")
            ->assertOk()
            ->assertJsonPath('data.0.id', $familyAnnouncement->id)
            ->assertJsonPath('data.0.is_read', false)
            ->assertJsonPath('data.1.id', $global->id)
            ->assertJsonPath('data.1.is_read', false);

        $this->getJson("/api/v1/announcements/{$global->id}")
            ->assertOk()
            ->assertJsonPath('data.is_read', false);

        $this->postJson("/api/v1/announcements/{$global->id}/read")
            ->assertOk()
            ->assertExactJson([
                'code' => 0,
                'message' => 'ok',
                'data' => ['is_read' => true],
            ]);

        $read = AnnouncementRead::query()
            ->where('announcement_id', $global->id)
            ->where('user_id', $owner->id)
            ->firstOrFail();
        $firstReadAt = $read->read_at;

        $this->postJson("/api/v1/announcements/{$global->id}/read")
            ->assertOk()
            ->assertExactJson([
                'code' => 0,
                'message' => 'ok',
                'data' => ['is_read' => true],
            ]);

        $this->assertSame(1, AnnouncementRead::query()
            ->where('announcement_id', $global->id)
            ->where('user_id', $owner->id)
            ->count());
        $this->assertTrue($read->fresh()->read_at->equalTo($firstReadAt));

        $this->getJson("/api/v1/announcements?family_id={$family->id}")
            ->assertOk()
            ->assertJsonPath('data.0.is_read', false)
            ->assertJsonPath('data.1.is_read', true);

        $this->getJson("/api/v1/announcements/{$global->id}")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->postJson("/api/v1/announcements/{$familyAnnouncement->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->getJson("/api/v1/announcements/{$familyAnnouncement->id}?family_id={$family->id}")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        // 其他用户是否已读独立计算
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/announcements/{$global->id}")
            ->assertOk()
            ->assertJsonPath('data.is_read', false);
    }

    public function test_api_announcement_read_returns_404_for_draft_future_and_other_family(): void
    {
        $admin = $this->makeAdmin();
        $ownerA = $this->makeUserWithEmail('甲用户', 'read-a@example.com');
        $familyA = $this->createFamilyAs($ownerA, '甲家庭');
        $ownerB = $this->makeUserWithEmail('乙用户', 'read-b@example.com');
        $familyB = $this->createFamilyAs($ownerB, '乙家庭');

        $draft = $this->makeAnnouncement($admin, [
            'title' => '草稿公告',
            'status' => Announcement::STATUS_DRAFT,
        ]);
        $future = $this->makeAnnouncement($admin, [
            'title' => '未来公告',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->addHour(),
        ]);
        $otherFamily = $this->makeAnnouncement($admin, [
            'title' => '乙家庭公告',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subMinute(),
            'family_id' => $familyB->id,
        ]);

        Sanctum::actingAs($ownerA);

        $this->postJson("/api/v1/announcements/{$draft->id}/read")
            ->assertStatus(404)
            ->assertJsonPath('code', 20001);
        $this->postJson("/api/v1/announcements/{$future->id}/read")
            ->assertStatus(404)
            ->assertJsonPath('code', 20001);
        $this->postJson("/api/v1/announcements/{$otherFamily->id}/read")
            ->assertStatus(404)
            ->assertJsonPath('code', 20001);

        $this->assertSame(0, AnnouncementRead::query()->count());
    }

    public function test_published_scope_only_returns_due_published_announcements(): void
    {
        $admin = $this->makeAdmin();
        $published = $this->makeAnnouncement($admin, [
            'title' => '已发布',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subMinute(),
        ]);
        $draft = $this->makeAnnouncement($admin, [
            'title' => '草稿',
            'status' => Announcement::STATUS_DRAFT,
        ]);
        $future = $this->makeAnnouncement($admin, [
            'title' => '未来',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->addMinute(),
        ]);
        $publishedNoTime = $this->makeAnnouncement($admin, [
            'title' => '无发布时间',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => null,
        ]);

        $ids = Announcement::query()->published()->pluck('id')->all();

        $this->assertSame([$published->id], $ids);
        $this->assertNotContains($draft->id, $ids);
        $this->assertNotContains($future->id, $ids);
        $this->assertNotContains($publishedNoTime->id, $ids);
    }

    public function test_rich_text_content_is_sanitized_on_portal_and_api_rendering(): void
    {
        $admin = $this->makeAdmin();
        $owner = $this->makeUserWithEmail('富文本用户', 'richtext@example.com');
        $family = $this->createFamilyAs($owner, '富文本家庭');

        $rawContent = '<p>维护<strong>通知</strong></p>'
            .'<p><a href="https://example.com/help" onclick="alert(1)">查看详情</a></p>'
            .'<p><a href="javascript:alert(2)">恶意链接</a></p>'
            .'<script>alert("xss")</script>'
            .'<img src="x" onerror="alert(3)">';

        $announcement = $this->makeAnnouncement($admin, [
            'title' => '富文本公告',
            'content' => $rawContent,
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now()->subMinute(),
        ]);

        $sanitized = AnnouncementService::sanitizeHtml($rawContent);
        $this->assertStringContainsString('<p>维护<strong>通知</strong></p>', $sanitized);
        $this->assertStringContainsString('href="https://example.com/help"', $sanitized);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $sanitized);
        $this->assertStringNotContainsString('<script', $sanitized);
        $this->assertStringNotContainsString('onclick', $sanitized);
        $this->assertStringNotContainsString('onerror', $sanitized);
        $this->assertStringNotContainsString('javascript:', $sanitized);

        // 门户列表与看板仅展示纯文本摘要，不输出 HTML 标签
        $this->actingAs($owner, 'web')
            ->get('/portal/announcements')
            ->assertOk()
            ->assertSee('富文本公告')
            ->assertSee('维护通知')
            ->assertDontSee('<strong>通知</strong>', false)
            ->assertDontSee('&lt;strong&gt;', false)
            ->assertDontSee('&lt;p&gt;', false)
            ->assertDontSee('<script', false);

        $this->actingAs($owner, 'web')
            ->get("/portal/families/{$family->id}")
            ->assertOk()
            ->assertSee('维护通知')
            ->assertDontSee('<strong>通知</strong>', false)
            ->assertDontSee('&lt;p&gt;', false)
            ->assertDontSee('<script', false);

        // 门户详情渲染清洗后的安全 HTML
        $this->actingAs($owner, 'web')
            ->get("/portal/announcements/{$announcement->id}")
            ->assertOk()
            ->assertSee('<p>维护<strong>通知</strong></p>', false)
            ->assertSee('href="https://example.com/help"', false)
            ->assertSee('rel="noopener noreferrer nofollow"', false)
            ->assertDontSee('<script', false)
            ->assertDontSee('onclick', false)
            ->assertDontSee('onerror', false)
            ->assertDontSee('javascript:', false);

        Sanctum::actingAs($owner);

        $listContent = $this->getJson("/api/v1/announcements?family_id={$family->id}")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.0.title', '富文本公告')
            ->json('data.0.content');

        $this->assertSame($sanitized, $listContent);

        $detailResponse = $this->getJson("/api/v1/announcements/{$announcement->id}?family_id={$family->id}")
            ->assertOk()
            ->assertJsonPath('data.content', $sanitized);

        $detailContent = $detailResponse->json('data.content');
        $this->assertStringContainsString('<strong>通知</strong>', $detailContent);
        $this->assertStringNotContainsString('<script', $detailContent);
        $this->assertStringNotContainsString('onclick', $detailContent);
        $this->assertStringNotContainsString('onerror', $detailContent);
    }

    public function test_announcement_service_extracts_plain_text_and_excerpt(): void
    {
        $html = '<p>第一段 <strong>加粗</strong> &amp; 说明</p><p>第二段<br>换行</p>';

        $this->assertSame("第一段 加粗 & 说明\n第二段\n换行", AnnouncementService::plainText($html));
        $this->assertSame('', AnnouncementService::plainText(null));
        $this->assertSame('', AnnouncementService::plainText('   '));
        $this->assertSame('', AnnouncementService::excerpt(''));

        $this->assertSame("第一段 加粗 & 说明\n第二段\n换行", AnnouncementService::excerpt($html, 100));

        $shortExcerpt = AnnouncementService::excerpt($html, 10);
        $this->assertStringNotContainsString('<', $shortExcerpt);
        $this->assertStringStartsWith('第一段', $shortExcerpt);
        $this->assertStringEndsWith('...', $shortExcerpt);
    }
}
