<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Notification\Models\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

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
        $this->get('/admin/announcements')->assertRedirect(route('admin.login'));
        $this->get('/admin/announcements/create')->assertRedirect(route('admin.login'));
        $this->post('/admin/announcements', [
            'title' => '未登录发布',
            'content' => '内容',
        ])->assertRedirect(route('admin.login'));

        $this->get('/portal/announcements')->assertRedirect(route('portal.login'));
        $this->get('/portal/announcements/1')->assertRedirect(route('portal.login'));
    }

    public function test_portal_user_cannot_access_admin_announcement_management(): void
    {
        $user = $this->makeUserWithEmail('普通用户', 'user@example.com');

        $this->actingAs($user, 'web')
            ->get('/admin/announcements')
            ->assertRedirect(route('admin.login'));

        $this->actingAs($user, 'web')
            ->post('/admin/announcements', [
                'title' => '越权发布',
                'content' => '越权内容',
            ])->assertRedirect(route('admin.login'));

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_admin_can_create_update_publish_unpublish_and_delete_announcement(): void
    {
        $admin = $this->makeAdmin();
        $owner = $this->makeUserWithEmail('张三', 'zhang@example.com');
        $family = $this->createFamilyAs($owner, '张家');

        $this->actingAs($admin, 'admin')
            ->get('/admin/announcements/create')
            ->assertOk()
            ->assertSee('新建公告');

        $this->actingAs($admin, 'admin')
            ->from('/admin/announcements/create')
            ->post('/admin/announcements', [
                'title' => '',
                'content' => '',
                'family_id' => 99999,
            ])->assertSessionHasErrors([
                'title' => '请输入公告标题',
                'content' => '请输入公告内容',
                'family_id' => '所选家庭不存在',
            ]);

        $this->actingAs($admin, 'admin')
            ->post('/admin/announcements', [
                'title' => '系统升级公告',
                'content' => "本周六凌晨维护。\n请提前安排。",
                'family_id' => $family->id,
            ])->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHas('success', '公告已创建');

        $announcement = Announcement::query()->firstOrFail();
        $this->assertSame('系统升级公告', $announcement->title);
        $this->assertSame($family->id, $announcement->family_id);
        $this->assertSame(Announcement::STATUS_DRAFT, $announcement->status);
        $this->assertNull($announcement->published_at);
        $this->assertSame($admin->id, $announcement->admin_id);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'user_id' => null,
            'family_id' => $family->id,
            'action' => 'announcement.create',
            'target_type' => 'announcement',
            'target_id' => $announcement->id,
        ]);

        $this->actingAs($admin, 'admin')
            ->get("/admin/announcements/{$announcement->id}/edit")
            ->assertOk()
            ->assertSee('系统升级公告');

        $this->actingAs($admin, 'admin')
            ->put("/admin/announcements/{$announcement->id}", [
                'title' => '系统升级公告（更新）',
                'content' => '更新后的公告内容',
                'family_id' => '',
            ])->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHas('success', '公告已更新');

        $announcement->refresh();
        $this->assertSame('系统升级公告（更新）', $announcement->title);
        $this->assertSame('更新后的公告内容', $announcement->content);
        $this->assertNull($announcement->family_id);

        $this->actingAs($admin, 'admin')
            ->post("/admin/announcements/{$announcement->id}/publish")
            ->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHas('success', '公告已发布');

        $announcement->refresh();
        $this->assertSame(Announcement::STATUS_PUBLISHED, $announcement->status);
        $this->assertNotNull($announcement->published_at);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'announcement.publish',
            'target_id' => $announcement->id,
        ]);

        $this->actingAs($admin, 'admin')
            ->post("/admin/announcements/{$announcement->id}/unpublish")
            ->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHas('success', '公告已下架');

        $announcement->refresh();
        $this->assertSame(Announcement::STATUS_DRAFT, $announcement->status);
        $this->assertNull($announcement->published_at);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $admin->id,
            'action' => 'announcement.unpublish',
            'target_id' => $announcement->id,
        ]);

        $this->actingAs($admin, 'admin')
            ->delete("/admin/announcements/{$announcement->id}")
            ->assertRedirect(route('admin.announcements.index'))
            ->assertSessionHas('success', '公告已删除');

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

        $this->actingAs($admin, 'admin')
            ->get('/admin/announcements')
            ->assertOk()
            ->assertSee($draftGlobal->title)
            ->assertSee($publishedGlobal->title)
            ->assertSee($publishedFamily->title);

        $this->actingAs($admin, 'admin')
            ->get('/admin/announcements?status=draft')
            ->assertOk()
            ->assertSee($draftGlobal->title)
            ->assertDontSee($publishedGlobal->title)
            ->assertDontSee($publishedFamily->title);

        $this->actingAs($admin, 'admin')
            ->get('/admin/announcements?scope=global')
            ->assertOk()
            ->assertSee($draftGlobal->title)
            ->assertSee($publishedGlobal->title)
            ->assertDontSee($publishedFamily->title);

        $this->actingAs($admin, 'admin')
            ->get('/admin/announcements?scope=family')
            ->assertOk()
            ->assertSee($publishedFamily->title)
            ->assertDontSee($publishedGlobal->title);

        $this->actingAs($admin, 'admin')
            ->get('/admin/announcements?q=年度账单')
            ->assertOk()
            ->assertSee($publishedGlobal->title)
            ->assertDontSee($draftGlobal->title)
            ->assertDontSee($publishedFamily->title);

        $this->actingAs($admin, 'admin')
            ->get('/admin/announcements?family_id='.$family->id)
            ->assertOk()
            ->assertSee($publishedFamily->title)
            ->assertDontSee($publishedGlobal->title);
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

        $this->getJson('/api/v1/announcements')
            ->assertStatus(422);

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
}
