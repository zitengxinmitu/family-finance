<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyInvite;
use App\Modules\Ledger\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class PortalWebTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    private function makePortalUser(string $name, string $email, string $password = 'secret123'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
    }

    public function test_guest_is_redirected_to_portal_login(): void
    {
        $this->get('/portal')->assertRedirect(route('portal.login'));
        $this->get('/portal/profile')->assertRedirect(route('portal.login'));
    }

    public function test_user_can_register_and_is_logged_in(): void
    {
        $response = $this->post('/portal/register', [
            'name' => '张三',
            'email' => 'Zhang@Example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertRedirect(route('portal.dashboard'));

        $user = User::query()->where('email', 'zhang@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('张三', $user->name);
        $this->assertNotSame('secret123', $user->password);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_duplicate_email_registration_is_rejected(): void
    {
        $this->makePortalUser('已有用户', 'dup@example.com');

        $this->from('/portal/register')->post('/portal/register', [
            'name' => '新用户',
            'email' => 'DUP@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->where('email', 'dup@example.com')->count());
        $this->assertGuest('web');
    }

    public function test_user_can_login_with_email_and_password(): void
    {
        $user = $this->makePortalUser('李四', 'lisi@example.com', 'secret123');

        $this->post('/portal/login', [
            'email' => 'LISI@example.com',
            'password' => 'secret123',
        ])->assertRedirect(route('portal.dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_wrong_password_is_rejected_with_chinese_error(): void
    {
        $this->makePortalUser('李四', 'lisi@example.com', 'secret123');

        $this->from('/portal/login')->post('/portal/login', [
            'email' => 'lisi@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => '邮箱或密码错误']);

        $this->assertGuest('web');
    }

    public function test_portal_login_is_rate_limited(): void
    {
        $this->makePortalUser('李四', 'throttle@example.com', 'secret123');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/portal/login', [
                'email' => 'throttle@example.com',
                'password' => 'wrong-password',
            ]);
        }

        $this->post('/portal/login', [
            'email' => 'throttle@example.com',
            'password' => 'secret123',
        ])->assertStatus(429);

        $this->assertGuest('web');
    }

    public function test_user_can_logout(): void
    {
        $user = $this->makePortalUser('李四', 'lisi@example.com');

        $this->actingAs($user, 'web')
            ->post('/portal/logout')
            ->assertRedirect(route('portal.login'));

        $this->assertGuest('web');
    }

    public function test_authenticated_user_can_create_family_and_join_by_invite(): void
    {
        $owner = $this->makePortalUser('管理员', 'owner@example.com');

        $this->actingAs($owner, 'web')
            ->post('/portal/families', ['name' => '张家'])
            ->assertRedirect();

        $family = Family::query()->where('name', '张家')->firstOrFail();
        $this->assertSame($owner->id, $family->owner_id);
        $this->assertDatabaseHas('family_members', [
            'family_id' => $family->id,
            'user_id' => $owner->id,
            'role' => 'admin',
        ]);

        $this->actingAs($owner, 'web')
            ->post("/portal/families/{$family->id}/invites", ['role' => 'member', 'expires_in_days' => 7])
            ->assertRedirect();

        $code = FamilyInvite::query()->where('family_id', $family->id)->value('code');
        $this->assertNotEmpty($code);

        $joiner = $this->makePortalUser('新成员', 'joiner@example.com');

        $this->actingAs($joiner, 'web')
            ->post('/portal/families/join', ['invite_code' => '  '.strtolower($code).'  '])
            ->assertRedirect();

        $this->assertDatabaseHas('family_members', [
            'family_id' => $family->id,
            'user_id' => $joiner->id,
            'role' => 'member',
        ]);
        $this->assertNotNull(FamilyInvite::query()->where('code', $code)->value('used_at'));
    }

    public function test_member_role_is_read_only_for_management_and_transaction_creation(): void
    {
        $owner = $this->makePortalUser('管理员', 'owner@example.com');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makePortalUser('只读成员', 'member@example.com');
        $this->addMember($family, $member, 'member');

        $cash = $this->createAccount($family, '现金', 'cash', 0);
        $food = $this->createCategory($family, '餐饮', 'expense');

        $this->actingAs($member, 'web')
            ->get("/portal/families/{$family->id}/accounts")
            ->assertOk();

        $this->actingAs($member, 'web')
            ->get("/portal/families/{$family->id}/transactions")
            ->assertOk();

        $this->actingAs($member, 'web')
            ->get("/portal/families/{$family->id}/transactions/create")
            ->assertStatus(403);

        $this->actingAs($member, 'web')
            ->post("/portal/families/{$family->id}/transactions", [
                'type' => 'expense',
                'amount_yuan' => '12.50',
                'account_id' => $cash->id,
                'category_id' => $food->id,
            ])->assertStatus(403);

        $this->actingAs($member, 'web')
            ->post("/portal/families/{$family->id}/accounts", [
                'name' => '新账户',
                'type' => 'cash',
            ])->assertStatus(403);

        $this->actingAs($member, 'web')
            ->post("/portal/families/{$family->id}/invites", ['role' => 'member'])
            ->assertStatus(403);

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('accounts', 1);
    }

    public function test_bookkeeper_can_create_transaction_and_only_edit_own_records(): void
    {
        $owner = $this->makePortalUser('管理员', 'owner@example.com');
        $family = $this->createFamilyAs($owner, '张家');
        $bookkeeper = $this->makePortalUser('记账员', 'bookkeeper@example.com');
        $this->addMember($family, $bookkeeper, 'bookkeeper');
        $otherBookkeeper = $this->makePortalUser('另一记账员', 'bookkeeper2@example.com');
        $this->addMember($family, $otherBookkeeper, 'bookkeeper');

        $cash = $this->createAccount($family, '现金', 'cash', 100000);
        $food = $this->createCategory($family, '餐饮', 'expense');

        $this->actingAs($bookkeeper, 'web')
            ->post("/portal/families/{$family->id}/transactions", [
                'type' => 'expense',
                'amount_yuan' => '12.50',
                'account_id' => $cash->id,
                'category_id' => $food->id,
                'member_id' => $bookkeeper->id,
                'occurred_at' => now()->format('Y-m-d\TH:i'),
                'note' => '午饭',
            ])->assertRedirect(route('portal.transactions.index', ['family' => $family]));

        $transaction = Transaction::query()->where('family_id', $family->id)->firstOrFail();
        $this->assertSame(1250, (int) $transaction->amount_cents);
        $this->assertSame($bookkeeper->id, (int) $transaction->created_by);

        $this->actingAs($otherBookkeeper, 'web')
            ->get("/portal/families/{$family->id}/transactions/{$transaction->id}/edit")
            ->assertStatus(403);

        $this->actingAs($otherBookkeeper, 'web')
            ->delete("/portal/families/{$family->id}/transactions/{$transaction->id}")
            ->assertStatus(403);

        $this->actingAs($bookkeeper, 'web')
            ->put("/portal/families/{$family->id}/transactions/{$transaction->id}", [
                'amount_yuan' => '15.00',
                'account_id' => $cash->id,
                'category_id' => $food->id,
                'member_id' => $bookkeeper->id,
                'occurred_at' => now()->format('Y-m-d\TH:i'),
                'note' => '午饭加饮料',
            ])->assertRedirect(route('portal.transactions.index', ['family' => $family]));

        $this->assertSame(1500, (int) $transaction->fresh()->amount_cents);

        $this->actingAs($owner, 'web')
            ->delete("/portal/families/{$family->id}/transactions/{$transaction->id}")
            ->assertRedirect(route('portal.transactions.index', ['family' => $family]));

        $this->assertSoftDeleted('transactions', ['id' => $transaction->id]);
    }

    public function test_portal_and_admin_guards_are_isolated(): void
    {
        $admin = \App\Models\Admin::create([
            'name' => '运营管理员',
            'email' => 'admin@example.com',
            'password' => 'admin-secret-123',
        ]);
        $user = $this->makePortalUser('家庭成员', 'user@example.com');

        $this->actingAs($admin, 'admin')
            ->get('/portal')
            ->assertRedirect(route('portal.login'));

        $this->app['auth']->forgetGuards();

        $this->actingAs($user, 'web')
            ->get('/admin')
            ->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_profile_and_password_can_be_updated(): void
    {
        $user = $this->makePortalUser('张三', 'zhangsan@example.com', 'secret123');

        $this->actingAs($user, 'web')
            ->put('/portal/profile', ['name' => '张三丰', 'email' => 'zhangsanfeng@example.com'])
            ->assertRedirect(route('portal.profile'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => '张三丰',
            'email' => 'zhangsanfeng@example.com',
        ]);

        $this->actingAs($user, 'web')
            ->put('/portal/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-secret-123',
                'password_confirmation' => 'new-secret-123',
            ])->assertSessionHasErrors('current_password');

        $this->actingAs($user, 'web')
            ->put('/portal/password', [
                'current_password' => 'secret123',
                'password' => 'new-secret-123',
                'password_confirmation' => 'new-secret-123',
            ])->assertRedirect(route('portal.profile'));

        $this->assertTrue(Hash::check('new-secret-123', $user->fresh()->password));
    }

    public function test_portal_pages_render_successfully(): void
    {
        $owner = $this->makePortalUser('管理员', 'owner@example.com');
        $family = $this->createFamilyAs($owner, '张家');
        $cash = $this->createAccount($family, '现金', 'cash', 100000);
        $food = $this->createCategory($family, '餐饮', 'expense');

        Transaction::create([
            'family_id' => $family->id,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'member_id' => $owner->id,
            'type' => 'expense',
            'amount_cents' => 2000,
            'occurred_at' => now(),
            'note' => '午餐',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $period = now()->format('Y-m');

        $this->actingAs($owner, 'web')->get('/portal')->assertRedirect();
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}")->assertOk()->assertSee('张家');
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/transactions")->assertOk()->assertSee('午餐');
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/transactions/create")->assertOk();
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/accounts")->assertOk()->assertSee('现金');
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/categories")->assertOk()->assertSee('餐饮');
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/budgets?period={$period}")->assertOk();
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/reports/monthly?period={$period}")->assertOk()->assertSee('餐饮');
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/reports/budget-vs-actual?period={$period}")->assertOk();
        $this->actingAs($owner, 'web')->get("/portal/families/{$family->id}/members")->assertOk()->assertSee('管理员');
        $this->actingAs($owner, 'web')->get('/portal/profile')->assertOk()->assertSee('owner@example.com');
    }

    public function test_guest_auth_pages_can_render(): void
    {
        $this->get('/portal/login')->assertOk()->assertSee('家庭成员登录');
        $this->get('/portal/register')->assertOk()->assertSee('注册成员账号');
        $this->get('/admin/login')->assertOk()->assertSee('家族财务 · 平台运营端');
    }

    public function test_admin_can_manage_accounts_categories_and_members_through_portal(): void
    {
        $owner = $this->makePortalUser('管理员', 'owner@example.com');
        $family = $this->createFamilyAs($owner, '张家');
        $member = $this->makePortalUser('成员甲', 'member@example.com');
        $this->addMember($family, $member, 'member');
        $newOwner = $this->makePortalUser('成员乙', 'member2@example.com');
        $this->addMember($family, $newOwner, 'member');

        $this->actingAs($owner, 'web')
            ->post("/portal/families/{$family->id}/accounts", [
                'name' => '工资卡',
                'type' => 'bank',
                'initial_balance_yuan' => '1000.50',
                'sort' => 1,
            ])->assertRedirect(route('portal.accounts.index', ['family' => $family]));

        $account = \App\Modules\Ledger\Models\Account::query()->where('family_id', $family->id)->firstOrFail();
        $this->assertSame(100050, (int) $account->initial_balance_cents);

        $this->actingAs($owner, 'web')
            ->put("/portal/families/{$family->id}/accounts/{$account->id}", [
                'name' => '工资卡（新）',
                'type' => 'bank',
                'initial_balance_yuan' => '2000',
                'sort' => 2,
                'archived' => '1',
            ])->assertRedirect(route('portal.accounts.index', ['family' => $family]));

        $account->refresh();
        $this->assertSame('工资卡（新）', $account->name);
        $this->assertSame(200000, (int) $account->initial_balance_cents);
        $this->assertTrue((bool) $account->archived);

        $this->actingAs($owner, 'web')
            ->delete("/portal/families/{$family->id}/accounts/{$account->id}")
            ->assertRedirect(route('portal.accounts.index', ['family' => $family]));
        $this->assertDatabaseMissing('accounts', ['id' => $account->id]);

        $this->actingAs($owner, 'web')
            ->post("/portal/families/{$family->id}/categories", [
                'type' => 'expense',
                'name' => '交通',
                'sort' => 1,
            ])->assertRedirect(route('portal.categories.index', ['family' => $family]));

        $category = \App\Modules\Ledger\Models\Category::query()->where('family_id', $family->id)->firstOrFail();

        $this->actingAs($owner, 'web')
            ->put("/portal/families/{$family->id}/categories/{$category->id}", [
                'type' => 'expense',
                'name' => '出行',
                'sort' => 2,
                'archived' => '1',
            ])->assertRedirect(route('portal.categories.index', ['family' => $family]));

        $category->refresh();
        $this->assertSame('出行', $category->name);
        $this->assertTrue((bool) $category->archived);

        $this->actingAs($owner, 'web')
            ->delete("/portal/families/{$family->id}/categories/{$category->id}")
            ->assertRedirect(route('portal.categories.index', ['family' => $family]));
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);

        $this->actingAs($owner, 'web')
            ->patch("/portal/families/{$family->id}/members/{$member->id}", ['role' => 'bookkeeper'])
            ->assertRedirect(route('portal.members.index', ['family' => $family]));
        $this->assertDatabaseHas('family_members', [
            'family_id' => $family->id,
            'user_id' => $member->id,
            'role' => 'bookkeeper',
        ]);

        $this->actingAs($owner, 'web')
            ->delete("/portal/families/{$family->id}/members/{$member->id}")
            ->assertRedirect(route('portal.members.index', ['family' => $family]));
        $this->assertDatabaseMissing('family_members', [
            'family_id' => $family->id,
            'user_id' => $member->id,
        ]);

        $this->actingAs($owner, 'web')
            ->post("/portal/families/{$family->id}/transfer", ['user_id' => $newOwner->id])
            ->assertRedirect(route('portal.members.index', ['family' => $family]));
        $this->assertSame($newOwner->id, (int) $family->fresh()->owner_id);
    }

    public function test_transaction_edit_form_renders_for_owner(): void
    {
        $owner = $this->makePortalUser('管理员', 'owner@example.com');
        $family = $this->createFamilyAs($owner, '张家');
        $cash = $this->createAccount($family, '现金', 'cash', 100000);
        $food = $this->createCategory($family, '餐饮', 'expense');

        $transaction = Transaction::create([
            'family_id' => $family->id,
            'account_id' => $cash->id,
            'category_id' => $food->id,
            'member_id' => $owner->id,
            'type' => 'expense',
            'amount_cents' => 2000,
            'occurred_at' => now(),
            'note' => '午餐',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $this->actingAs($owner, 'web')
            ->get("/portal/families/{$family->id}/transactions/{$transaction->id}/edit")
            ->assertOk()
            ->assertSee('编辑流水')
            ->assertSee('20.00');
    }

    public function test_portal_budget_update_and_copy_use_services(): void
    {
        $owner = $this->makePortalUser('管理员', 'owner@example.com');
        $family = $this->createFamilyAs($owner, '张家');
        $food = $this->createCategory($family, '餐饮', 'expense');

        $this->actingAs($owner, 'web')
            ->put("/portal/families/{$family->id}/budgets", [
                'period' => '2026-12',
                'total_amount_yuan' => '3000',
                'category_amounts' => [$food->id => '1000.50'],
            ])->assertRedirect(route('portal.budgets.index', ['family' => $family, 'period' => '2026-12']));

        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'scope' => 'total',
            'category_id' => null,
            'amount_cents' => 300000,
        ]);
        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2026-12',
            'scope' => 'category',
            'category_id' => $food->id,
            'amount_cents' => 100050,
        ]);

        $this->actingAs($owner, 'web')
            ->post("/portal/families/{$family->id}/budgets/copy", [
                'from_period' => '2026-12',
                'to_period' => '2027-01',
            ])->assertRedirect(route('portal.budgets.index', ['family' => $family, 'period' => '2027-01']));

        $this->assertDatabaseHas('budgets', [
            'family_id' => $family->id,
            'period' => '2027-01',
            'scope' => 'total',
            'amount_cents' => 300000,
        ]);
    }
}
