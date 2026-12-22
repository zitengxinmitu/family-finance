<?php

namespace Tests\Feature;

use App\Filament\Resources\CategoryTemplateResource\Pages\CreateCategoryTemplate;
use App\Filament\Resources\CategoryTemplateResource\Pages\EditCategoryTemplate;
use App\Filament\Resources\CategoryTemplateResource\Pages\ListCategoryTemplates;
use App\Filament\Resources\HelpArticleResource\Pages\CreateHelpArticle;
use App\Filament\Resources\HelpArticleResource\Pages\EditHelpArticle;
use App\Filament\Resources\HelpArticleResource\Pages\ListHelpArticles;
use App\Filament\Resources\AnnouncementResource\Pages\ListAnnouncements;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Ledger\Models\Category;
use App\Modules\Ledger\Models\CategoryTemplate;
use App\Modules\Ledger\Services\CategoryTemplateService;
use App\Modules\Notification\Models\Announcement;
use App\Modules\Notification\Models\AnnouncementRead;
use App\Modules\Notification\Models\HelpArticle;
use App\Modules\Notification\Services\AnnouncementService;
use App\Support\AdminPermissions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class ContentConfigTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'content'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "content-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function makePortalUser(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'secret123',
        ]);
    }

    public function test_category_template_crud_toggle_sort_and_delete_does_not_touch_family_categories(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'ct-crud');
        $this->actingAs($admin, 'admin');

        // 表单必填校验中文提示
        Livewire::test(CreateCategoryTemplate::class)
            ->fillForm([
                'name' => '',
                'type' => CategoryTemplate::TYPE_EXPENSE,
                'sort' => 0,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => '请输入分类名称']);

        // 新增
        Livewire::test(CreateCategoryTemplate::class)
            ->fillForm([
                'name' => '餐饮',
                'type' => CategoryTemplate::TYPE_EXPENSE,
                'sort' => 2,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = CategoryTemplate::query()->where('name', '餐饮')->firstOrFail();
        $this->assertSame(CategoryTemplate::TYPE_EXPENSE, $template->type);
        $this->assertSame(2, (int) $template->sort);
        $this->assertTrue($template->is_active);

        // 编辑
        Livewire::test(EditCategoryTemplate::class, ['record' => $template->getRouteKey()])
            ->fillForm([
                'name' => '餐饮美食',
                'type' => CategoryTemplate::TYPE_INCOME,
                'sort' => 5,
                'is_active' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $template->refresh();
        $this->assertSame('餐饮美食', $template->name);
        $this->assertSame(CategoryTemplate::TYPE_INCOME, $template->type);
        $this->assertSame(5, (int) $template->sort);

        // 启用/停用
        Livewire::test(ListCategoryTemplates::class)
            ->callTableAction('toggleActive', $template);
        $this->assertFalse($template->fresh()->is_active);

        Livewire::test(ListCategoryTemplates::class)
            ->callTableAction('toggleActive', $template);
        $this->assertTrue($template->fresh()->is_active);

        // 排序：拖拽重排写入 sort
        $first = CategoryTemplate::create([
            'name' => '工资',
            'type' => CategoryTemplate::TYPE_INCOME,
            'sort' => 1,
            'is_active' => true,
        ]);
        $second = CategoryTemplate::create([
            'name' => '交通',
            'type' => CategoryTemplate::TYPE_EXPENSE,
            'sort' => 2,
            'is_active' => true,
        ]);

        Livewire::test(ListCategoryTemplates::class)
            ->call('reorderTable', [$second->id, $first->id]);

        $this->assertSame(1, (int) $second->fresh()->sort);
        $this->assertSame(2, (int) $first->fresh()->sort);

        // 删除模板不影响已生成的家庭分类（无强关联）
        $user = $this->makePortalUser('模板用户', 'ct-owner@example.com');
        $family = $this->createFamilyAs($user, '模板家庭');
        $category = $this->createCategory($family, '餐饮美食');

        Livewire::test(ListCategoryTemplates::class)
            ->callTableAction('delete', $template);

        $this->assertDatabaseMissing('category_templates', ['id' => $template->id]);
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'family_id' => $family->id,
            'name' => '餐饮美食',
        ]);
    }

    public function test_new_family_generates_categories_from_active_templates_only_and_existing_family_unaffected(): void
    {
        // 已有家庭与已有分类先准备好
        $oldUser = $this->makePortalUser('旧用户', 'old-owner@example.com');
        $oldFamily = $this->createFamilyAs($oldUser, '已有家庭');
        $oldCategory = $this->createCategory($oldFamily, '旧分类');

        $activeExpense = CategoryTemplate::create([
            'name' => '餐饮',
            'type' => CategoryTemplate::TYPE_EXPENSE,
            'sort' => 1,
            'is_active' => true,
        ]);
        $activeIncome = CategoryTemplate::create([
            'name' => '工资',
            'type' => CategoryTemplate::TYPE_INCOME,
            'sort' => 2,
            'is_active' => true,
        ]);
        $inactive = CategoryTemplate::create([
            'name' => '停用模板分类',
            'type' => CategoryTemplate::TYPE_EXPENSE,
            'sort' => 3,
            'is_active' => false,
        ]);

        // 新建家庭按启用模板生成默认分类
        $newUser = $this->makePortalUser('新用户', 'new-owner@example.com');
        $created = FamilyService::createFamily($newUser, '新家庭');
        $newFamily = Family::query()->findOrFail($created['id']);

        $newCategories = Category::query()->where('family_id', $newFamily->id)->orderBy('sort')->get();
        $this->assertCount(2, $newCategories);
        $this->assertSame(['餐饮', '工资'], $newCategories->pluck('name')->all());
        $this->assertSame([CategoryTemplate::TYPE_EXPENSE, CategoryTemplate::TYPE_INCOME], $newCategories->pluck('type')->all());
        $this->assertDatabaseMissing('categories', [
            'family_id' => $newFamily->id,
            'name' => $inactive->name,
        ]);

        // 已有家庭分类不受影响
        $this->assertSame(1, Category::query()->where('family_id', $oldFamily->id)->count());
        $this->assertSame('旧分类', $oldCategory->fresh()->name);

        // 模板为空（全部停用）时新家庭不生成分类，原默认逻辑不受影响
        CategoryTemplate::query()->update(['is_active' => false]);
        $plainUser = $this->makePortalUser('空模板用户', 'empty-owner@example.com');
        $emptyCreated = FamilyService::createFamily($plainUser, '空模板家庭');
        $this->assertSame(0, Category::query()->where('family_id', $emptyCreated['id'])->count());
        $this->assertSame(0, CategoryTemplateService::activeTemplates()->count());

        // 启用模板列表包含全部两个启用项
        $this->assertSame(2, Category::query()->where('family_id', $newFamily->id)->count());
    }

    public function test_help_article_crud_publish_unpublish_and_html_sanitization(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'help-crud');
        $this->actingAs($admin, 'admin');

        // 必填中文提示
        Livewire::test(CreateHelpArticle::class)
            ->fillForm([
                'title' => '',
                'category' => '',
                'content' => '',
                'sort' => 0,
                'is_published' => false,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'title' => '请输入文章标题',
                'category' => '请输入文章分类',
                'content' => '请输入文章内容',
            ]);

        // 新增：富文本保存前清洗，发布时自动填充发布时间
        Livewire::test(CreateHelpArticle::class)
            ->fillForm([
                'title' => '如何新增流水',
                'category' => '账户与流水',
                'content' => '<p>正文内容</p><script>alert(1)</script><a href="javascript:alert(2)">危险链接</a><a href="https://example.com">安全链接</a>',
                'sort' => 1,
                'is_published' => true,
                'published_at' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = HelpArticle::query()->where('title', '如何新增流水')->firstOrFail();
        $this->assertSame('账户与流水', $article->category);
        $this->assertSame(1, (int) $article->sort);
        $this->assertTrue($article->is_published);
        $this->assertNotNull($article->published_at);
        $this->assertStringContainsString('<p>正文内容</p>', $article->content);
        $this->assertStringContainsString('https://example.com', $article->content);
        $this->assertStringNotContainsString('<script', $article->content);
        $this->assertStringNotContainsString('javascript:', $article->content);

        // 编辑：再次清洗
        Livewire::test(EditHelpArticle::class, ['record' => $article->getRouteKey()])
            ->fillForm([
                'title' => '如何新增流水（更新）',
                'category' => '账户与流水',
                'content' => '<p>更新正文</p><img src=x onerror="alert(3)"><script>alert(4)</script>',
                'sort' => 3,
                'is_published' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $article->refresh();
        $this->assertSame('如何新增流水（更新）', $article->title);
        $this->assertSame(3, (int) $article->sort);
        $this->assertStringContainsString('<p>更新正文</p>', $article->content);
        $this->assertStringNotContainsString('<script', $article->content);
        $this->assertStringNotContainsString('onerror', $article->content);

        // 下架
        Livewire::test(ListHelpArticles::class)
            ->assertCanSeeTableRecords([$article])
            ->callTableAction('unpublish', $article);
        $article->refresh();
        $this->assertFalse($article->is_published);
        $this->assertNull($article->published_at);

        // 发布
        Livewire::test(ListHelpArticles::class)
            ->callTableAction('publish', $article);
        $article->refresh();
        $this->assertTrue($article->is_published);
        $this->assertNotNull($article->published_at);

        // 排序
        $other = HelpArticle::create([
            'category' => '预算',
            'title' => '预算设置',
            'content' => '<p>预算正文</p>',
            'sort' => 2,
            'is_published' => true,
            'published_at' => now(),
        ]);

        Livewire::test(ListHelpArticles::class)
            ->call('reorderTable', [$other->id, $article->id]);

        $this->assertSame(1, (int) $other->fresh()->sort);
        $this->assertSame(2, (int) $article->fresh()->sort);

        // 删除
        Livewire::test(ListHelpArticles::class)
            ->callTableAction('delete', $article);
        $this->assertDatabaseMissing('help_articles', ['id' => $article->id]);
    }

    public function test_portal_help_lists_only_published_articles_with_filters_and_sanitizes_detail(): void
    {
        $user = $this->makePortalUser('帮助用户', 'help-user@example.com');

        $published = HelpArticle::create([
            'category' => '账户与流水',
            'title' => '如何记录家庭支出',
            'content' => '<p>记账步骤说明</p>',
            'sort' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);
        $otherPublished = HelpArticle::create([
            'category' => '预算管理',
            'title' => '预算设置指南',
            'content' => '<p>预算说明</p>',
            'sort' => 2,
            'is_published' => true,
            'published_at' => now(),
        ]);
        $draft = HelpArticle::create([
            'category' => '账户与流水',
            'title' => '未发布草稿',
            'content' => '<p>草稿内容</p>',
            'sort' => 3,
            'is_published' => false,
            'published_at' => null,
        ]);
        $future = HelpArticle::create([
            'category' => '账户与流水',
            'title' => '未来发布文章',
            'content' => '<p>未来内容</p>',
            'sort' => 4,
            'is_published' => true,
            'published_at' => now()->addDay(),
        ]);

        // 直接写入不安全内容，验证详情输出清洗
        $published->forceFill([
            'content' => '<p>安全正文</p><script>alert("xss")</script><a href="javascript:alert(1)">危险</a>',
        ])->save();

        $this->actingAs($user, 'web');

        $this->get('/portal/help')
            ->assertOk()
            ->assertSee('帮助中心')
            ->assertSee('如何记录家庭支出')
            ->assertSee('预算设置指南')
            ->assertDontSee('未发布草稿')
            ->assertDontSee('未来发布文章')
            ->assertSee('帮助');

        // 按分类筛选
        $this->get('/portal/help?category='.urlencode('预算管理'))
            ->assertOk()
            ->assertSee('预算设置指南')
            ->assertDontSee('如何记录家庭支出');

        // 按关键词筛选
        $this->get('/portal/help?q='.urlencode('家庭支出'))
            ->assertOk()
            ->assertSee('如何记录家庭支出')
            ->assertDontSee('预算设置指南');

        // 详情：已发布可见并清洗富文本
        $this->get("/portal/help/{$published->id}")
            ->assertOk()
            ->assertSee('如何记录家庭支出')
            ->assertSee('安全正文')
            ->assertDontSee('<script>', false)
            ->assertDontSee('javascript:', false);

        $this->get("/portal/help/{$otherPublished->id}")
            ->assertOk()
            ->assertSee('预算设置指南');

        // 草稿与未到期文章 404
        $this->get("/portal/help/{$draft->id}")->assertNotFound();
        $this->get("/portal/help/{$future->id}")->assertNotFound();
    }

    public function test_portal_announcement_detail_records_read_once_per_user(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'ann-read');
        $user1 = $this->makePortalUser('阅读用户甲', 'ann-u1@example.com');
        $user2 = $this->makePortalUser('阅读用户乙', 'ann-u2@example.com');
        $user3 = $this->makePortalUser('非成员丙', 'ann-u3@example.com');

        $announcement = Announcement::create([
            'family_id' => null,
            'title' => '全员已读公告',
            'content' => '<p>公告正文</p>',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now(),
            'admin_id' => $admin->id,
        ]);

        // 用户甲重复打开只记一次，且不更新首次 read_at
        $this->actingAs($user1, 'web');
        $this->get("/portal/announcements/{$announcement->id}")->assertOk()->assertSee('全员已读公告');

        $read = AnnouncementRead::query()
            ->where('announcement_id', $announcement->id)
            ->where('user_id', $user1->id)
            ->firstOrFail();
        $this->assertNotNull($read->read_at);

        $read->forceFill(['read_at' => now()->subYear()])->save();
        $this->get("/portal/announcements/{$announcement->id}")->assertOk();

        $this->assertSame(1, AnnouncementRead::query()
            ->where('announcement_id', $announcement->id)
            ->where('user_id', $user1->id)
            ->count());
        $this->assertTrue($read->fresh()->read_at->lt(now()->subMonth()));

        // 用户乙打开分别计数
        $this->actingAs($user2, 'web');
        $this->get("/portal/announcements/{$announcement->id}")->assertOk();

        $this->assertSame(2, AnnouncementRead::query()
            ->where('announcement_id', $announcement->id)
            ->count());
        $this->assertSame(2, AnnouncementService::readCount($announcement->fresh()));

        // 家庭公告：非成员不可见且不产生已读记录
        $family = $this->createFamilyAs($user1, '公告家庭');
        $this->addMember($family, $user2, 'member');

        $familyAnnouncement = Announcement::create([
            'family_id' => $family->id,
            'title' => '家庭专属公告',
            'content' => '<p>家庭正文</p>',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now(),
            'admin_id' => $admin->id,
        ]);

        $this->actingAs($user3, 'web');
        $this->get("/portal/announcements/{$familyAnnouncement->id}")->assertNotFound();
        $this->assertDatabaseMissing('announcement_reads', [
            'announcement_id' => $familyAnnouncement->id,
            'user_id' => $user3->id,
        ]);

        $this->actingAs($user1, 'web');
        $this->get("/portal/announcements/{$familyAnnouncement->id}")->assertOk();
        $this->actingAs($user2, 'web');
        $this->get("/portal/announcements/{$familyAnnouncement->id}")->assertOk();

        $familyAnnouncement->refresh();
        $this->assertSame(2, AnnouncementService::readCount($familyAnnouncement));
        $this->assertSame(2, AnnouncementService::audienceCount($familyAnnouncement));
        $this->assertSame('100%', AnnouncementService::readRateLabel($familyAnnouncement));
    }

    public function test_admin_announcement_list_shows_read_count_and_read_rate(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'ann-stats');
        $this->actingAs($admin, 'admin');

        $user1 = $this->makePortalUser('统计甲', 'stat-u1@example.com');
        $user2 = $this->makePortalUser('统计乙', 'stat-u2@example.com');
        $user3 = $this->makePortalUser('统计丙', 'stat-u3@example.com');
        $disabledUser = User::create([
            'name' => '停用用户',
            'email' => 'stat-u4@example.com',
            'password' => 'secret123',
            'disabled_at' => now(),
        ]);

        $announcement = Announcement::create([
            'family_id' => null,
            'title' => '阅读率统计公告',
            'content' => '<p>统计正文</p>',
            'status' => Announcement::STATUS_PUBLISHED,
            'published_at' => now(),
            'admin_id' => $admin->id,
        ]);

        AnnouncementService::markRead($announcement, $user1);
        AnnouncementService::markRead($announcement, $user1);
        AnnouncementService::markRead($announcement, $user2);

        $this->assertSame(2, AnnouncementRead::query()->where('announcement_id', $announcement->id)->count());
        $this->assertSame(2, AnnouncementService::readCount($announcement));
        // 受众为未停用用户：user1、user2、user3 共 3 人（disabledUser 不计入）
        $this->assertSame(3, AnnouncementService::audienceCount($announcement));
        $this->assertSame('66.7%', AnnouncementService::readRateLabel($announcement));
        $this->assertNotSame($disabledUser->id, $user3->id);

        Livewire::test(ListAnnouncements::class)
            ->assertCanSeeTableRecords([$announcement])
            ->assertSee('阅读率统计公告')
            ->assertSee('已读人数')
            ->assertSee('阅读率')
            ->assertSee('66.7%');
    }

    public function test_content_management_permissions_only_allow_super_admin_and_operator(): void
    {
        $this->assertTrue(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'perm-super'), AdminPermissions::MANAGE_CATEGORY_TEMPLATES));
        $this->assertTrue(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_OPERATOR, 'perm-op'), AdminPermissions::MANAGE_HELP_ARTICLES));
        $this->assertFalse(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_FINANCE, 'perm-fin'), AdminPermissions::MANAGE_CATEGORY_TEMPLATES));
        $this->assertFalse(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_FINANCE, 'perm-fin2'), AdminPermissions::MANAGE_HELP_ARTICLES));
        $this->assertFalse(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_READ_ONLY, 'perm-ro'), AdminPermissions::MANAGE_CATEGORY_TEMPLATES));
        $this->assertFalse(AdminPermissions::allows($this->makeAdmin(Admin::ROLE_READ_ONLY, 'perm-ro2'), AdminPermissions::MANAGE_HELP_ARTICLES));

        $categoryTemplate = CategoryTemplate::create([
            'name' => '权限测试分类',
            'type' => CategoryTemplate::TYPE_EXPENSE,
            'sort' => 1,
            'is_active' => true,
        ]);
        $article = HelpArticle::create([
            'category' => '帮助',
            'title' => '权限测试文章',
            'content' => '<p>正文</p>',
            'sort' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);

        // super_admin 与 operator 可访问内容管理
        foreach ([Admin::ROLE_SUPER_ADMIN, Admin::ROLE_OPERATOR] as $index => $role) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $admin = $this->makeAdmin($role, 'allow-'.$index);
            $this->actingAs($admin, 'admin');

            $this->get('/admin/category-templates')->assertOk();
            $this->get('/admin/category-templates/create')->assertOk();
            $this->get("/admin/category-templates/{$categoryTemplate->id}/edit")->assertOk();
            $this->get('/admin/help-articles')->assertOk();
            $this->get('/admin/help-articles/create')->assertOk();
            $this->get("/admin/help-articles/{$article->id}/edit")->assertOk();
        }

        // finance 与 read_only 不可管理内容
        foreach ([Admin::ROLE_FINANCE, Admin::ROLE_READ_ONLY] as $index => $role) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $admin = $this->makeAdmin($role, 'deny-'.$index);
            $this->actingAs($admin, 'admin');

            $this->get('/admin/category-templates')->assertForbidden()->assertSee('无权限执行此操作');
            $this->get('/admin/category-templates/create')->assertForbidden()->assertSee('无权限执行此操作');
            $this->get("/admin/category-templates/{$categoryTemplate->id}/edit")->assertForbidden()->assertSee('无权限执行此操作');
            $this->get('/admin/help-articles')->assertForbidden()->assertSee('无权限执行此操作');
            $this->get('/admin/help-articles/create')->assertForbidden()->assertSee('无权限执行此操作');
            $this->get("/admin/help-articles/{$article->id}/edit")->assertForbidden()->assertSee('无权限执行此操作');
        }

        // 门户帮助与公告仍按登录/家庭范围访问，不受后台内容权限影响
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $portalUser = $this->makePortalUser('门户用户', 'perm-portal@example.com');
        $this->actingAs($portalUser, 'web');
        $this->get('/portal/help')->assertOk();
        $this->get("/portal/help/{$article->id}")->assertOk();
    }
}
