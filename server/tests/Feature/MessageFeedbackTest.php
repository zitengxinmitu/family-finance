<?php

namespace Tests\Feature;

use App\Filament\Resources\FeedbackResource;
use App\Filament\Resources\FeedbackResource\Pages\ListFeedbacks;
use App\Filament\Resources\FeedbackResource\Pages\ViewFeedback;
use App\Filament\Resources\MessageResource;
use App\Filament\Resources\MessageResource\Pages\CreateMessage;
use App\Filament\Resources\MessageResource\Pages\ListMessages;
use App\Filament\Resources\MessageResource\Pages\ViewMessage;
use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Notification\Models\Feedback;
use App\Modules\Notification\Models\Message;
use App\Modules\Notification\Models\UserMessage;
use App\Modules\Notification\Services\FeedbackService;
use App\Modules\Notification\Services\MessageService;
use App\Support\AdminPermissions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Concerns\FamilyTestHelpers;
use Tests\TestCase;

class MessageFeedbackTest extends TestCase
{
    use FamilyTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeAdmin(string $role = Admin::ROLE_SUPER_ADMIN, string $suffix = 'msg'): Admin
    {
        return Admin::create([
            'name' => Admin::roleLabel($role),
            'email' => "message-admin-{$suffix}@example.com",
            'password' => 'admin-secret-123',
            'role' => $role,
        ]);
    }

    private function makeUser(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'secret123',
        ]);
    }

    public function test_admin_can_send_messages_to_all_family_and_specific_user(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_OPERATOR, 'send');
        $user1 = $this->makeUser('用户甲', 'msg-u1@example.com');
        $user2 = $this->makeUser('用户乙', 'msg-u2@example.com');
        $user3 = $this->makeUser('用户丙', 'msg-u3@example.com');
        $family = $this->createFamilyAs($user1, '消息家庭');
        $this->addMember($family, $user2, 'member');

        $this->actingAs($admin, 'admin');

        // 全部用户
        Livewire::test(CreateMessage::class)
            ->fillForm([
                'title' => '全员通知',
                'content' => '这是一条全员消息',
                'target_type' => Message::TARGET_ALL,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $allMessage = Message::query()->where('title', '全员通知')->firstOrFail();
        $this->assertSame(Message::TARGET_ALL, $allMessage->target_type);
        $this->assertSame(3, $allMessage->recipients_count);
        $this->assertSame($admin->id, $allMessage->created_by_admin_id);
        $this->assertSame(3, UserMessage::query()->where('message_id', $allMessage->id)->count());
        $this->assertDatabaseHas('user_messages', [
            'message_id' => $allMessage->id,
            'user_id' => $user3->id,
            'family_id' => null,
            'title' => '全员通知',
            'content' => '这是一条全员消息',
            'created_by_admin_id' => $admin->id,
            'read_at' => null,
        ]);

        // 指定家庭
        Livewire::test(CreateMessage::class)
            ->fillForm([
                'title' => '家庭通知',
                'content' => '这是一条家庭消息',
                'target_type' => Message::TARGET_FAMILY,
                'target_family_id' => $family->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $familyMessage = Message::query()->where('title', '家庭通知')->firstOrFail();
        $this->assertSame(Message::TARGET_FAMILY, $familyMessage->target_type);
        $this->assertSame($family->id, $familyMessage->target_family_id);
        $this->assertSame(2, $familyMessage->recipients_count);
        $this->assertSame(2, UserMessage::query()->where('message_id', $familyMessage->id)->count());
        $this->assertDatabaseHas('user_messages', [
            'message_id' => $familyMessage->id,
            'user_id' => $user1->id,
            'family_id' => $family->id,
        ]);
        $this->assertDatabaseHas('user_messages', [
            'message_id' => $familyMessage->id,
            'user_id' => $user2->id,
            'family_id' => $family->id,
        ]);
        $this->assertDatabaseMissing('user_messages', [
            'message_id' => $familyMessage->id,
            'user_id' => $user3->id,
        ]);

        // 指定用户
        Livewire::test(CreateMessage::class)
            ->fillForm([
                'title' => '个人通知',
                'content' => '这是一条个人消息',
                'target_type' => Message::TARGET_USER,
                'target_user_id' => $user3->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $userMessageBatch = Message::query()->where('title', '个人通知')->firstOrFail();
        $this->assertSame(Message::TARGET_USER, $userMessageBatch->target_type);
        $this->assertSame($user3->id, $userMessageBatch->target_user_id);
        $this->assertSame(1, $userMessageBatch->recipients_count);
        $this->assertDatabaseHas('user_messages', [
            'message_id' => $userMessageBatch->id,
            'user_id' => $user3->id,
            'family_id' => null,
        ]);

        // 必填与存在性校验中文提示
        Livewire::test(CreateMessage::class)
            ->fillForm([
                'title' => '',
                'content' => '',
                'target_type' => Message::TARGET_FAMILY,
                'target_family_id' => 999999,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'title' => '请输入消息标题',
                'content' => '请输入消息内容',
                'target_family_id' => '所选家庭不存在',
            ]);

        // 列表统计与只读详情
        $firstRecipient = UserMessage::query()->where('message_id', $allMessage->id)->firstOrFail();
        $firstRecipient->update(['read_at' => now()]);

        Livewire::test(ListMessages::class)
            ->assertCanSeeTableRecords([$allMessage, $familyMessage, $userMessageBatch])
            ->assertSee('全员通知')
            ->assertSee('接收人数');

        $row = MessageResource::getEloquentQuery()->findOrFail($allMessage->id);
        $this->assertSame(1, (int) $row->read_count);

        $this->get("/admin/messages/{$allMessage->id}")
            ->assertOk()
            ->assertSee('全员通知')
            ->assertSee('这是一条全员消息')
            ->assertSee('接收用户与已读状态')
            ->assertDontSee('保存修改');

        $this->assertFalse(MessageResource::canEdit($allMessage));
        $this->assertFalse(MessageResource::canDelete($allMessage));
        $this->get("/admin/messages/{$allMessage->id}/edit")->assertNotFound();
    }

    public function test_portal_message_center_only_shows_own_messages_and_mark_read(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'portal');
        $user1 = $this->makeUser('甲用户', 'portal-msg-u1@example.com');
        $user2 = $this->makeUser('乙用户', 'portal-msg-u2@example.com');

        MessageService::send($admin, [
            'title' => '消息A',
            'content' => '甲用户的第一条消息',
            'target_type' => Message::TARGET_USER,
            'target_user_id' => $user1->id,
        ]);
        MessageService::send($admin, [
            'title' => '消息B',
            'content' => '甲用户的第二条消息',
            'target_type' => Message::TARGET_USER,
            'target_user_id' => $user1->id,
        ]);
        MessageService::send($admin, [
            'title' => '给乙用户的消息',
            'content' => '乙用户专属内容',
            'target_type' => Message::TARGET_USER,
            'target_user_id' => $user2->id,
        ]);

        $msgA = UserMessage::query()->where('title', '消息A')->firstOrFail();
        $msgB = UserMessage::query()->where('title', '消息B')->firstOrFail();
        $msgOther = UserMessage::query()->where('title', '给乙用户的消息')->firstOrFail();

        $this->actingAs($user1, 'web');

        $this->get('/portal/messages')
            ->assertOk()
            ->assertSee('消息中心')
            ->assertSee('消息A')
            ->assertSee('消息B')
            ->assertSee('未读 2 条')
            ->assertDontSee('给乙用户的消息');

        // 不能查看/标记他人的消息
        $this->get("/portal/messages/{$msgOther->id}")->assertForbidden();
        $this->post("/portal/messages/{$msgOther->id}/read")->assertForbidden();
        $this->assertNull($msgOther->fresh()->read_at);

        // 查看详情自动标记已读
        $this->get("/portal/messages/{$msgA->id}")
            ->assertOk()
            ->assertSee('消息A')
            ->assertSee('甲用户的第一条消息');
        $this->assertNotNull($msgA->fresh()->read_at);

        // 显式标记已读
        $this->post("/portal/messages/{$msgB->id}/read")
            ->assertRedirect(route('portal.messages.index'))
            ->assertSessionHas('success', '消息已标记为已读');
        $this->assertNotNull($msgB->fresh()->read_at);

        $this->get('/portal/messages')
            ->assertOk()
            ->assertSee('未读 0 条');
    }

    public function test_api_messages_pagination_unread_count_and_mark_read(): void
    {
        $admin = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'api');
        $user1 = $this->makeUser('接口用户一', 'api-msg-u1@example.com');
        $user2 = $this->makeUser('接口用户二', 'api-msg-u2@example.com');

        MessageService::send($admin, [
            'title' => '接口消息A',
            'content' => '接口第一条内容',
            'target_type' => Message::TARGET_USER,
            'target_user_id' => $user1->id,
        ]);
        MessageService::send($admin, [
            'title' => '接口消息B',
            'content' => '接口第二条内容',
            'target_type' => Message::TARGET_USER,
            'target_user_id' => $user1->id,
        ]);
        MessageService::send($admin, [
            'title' => '接口他人消息',
            'content' => '他人内容',
            'target_type' => Message::TARGET_USER,
            'target_user_id' => $user2->id,
        ]);

        $user1Messages = UserMessage::query()->where('user_id', $user1->id)->orderBy('id')->get();
        $otherMessage = UserMessage::query()->where('user_id', $user2->id)->firstOrFail();

        Sanctum::actingAs($user1);

        $page1 = $this->getJson('/api/v1/messages?per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.unread_count', 2)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.per_page', 1)
            ->assertJsonPath('data.last_page', 2)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.title', '接口消息B')
            ->assertJsonPath('data.items.0.is_read', false);

        $this->getJson('/api/v1/messages?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.items.0.title', '接口消息A')
            ->assertJsonPath('data.unread_count', 2);

        // 标记自己的消息已读
        $this->postJson("/api/v1/messages/{$user1Messages[0]->id}/read")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.id', $user1Messages[0]->id)
            ->assertJsonPath('data.is_read', true);
        $this->assertNotNull($user1Messages[0]->fresh()->read_at);

        $this->getJson('/api/v1/messages')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        // 不能标记他人消息
        $this->postJson("/api/v1/messages/{$otherMessage->id}/read")
            ->assertStatus(403)
            ->assertJsonPath('code', 30001)
            ->assertJsonPath('message', '无权限操作该消息');
        $this->assertNull($otherMessage->fresh()->read_at);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/messages')
            ->assertStatus(401)
            ->assertJsonPath('code', 10003);
    }

    public function test_portal_feedback_submission_and_admin_reply_with_audit_log(): void
    {
        $user1 = $this->makeUser('反馈用户一', 'feedback-u1@example.com');
        $user2 = $this->makeUser('反馈用户二', 'feedback-u2@example.com');
        $operator = $this->makeAdmin(Admin::ROLE_OPERATOR, 'feedback');

        $this->actingAs($user1, 'web');

        $this->get('/portal/feedback')
            ->assertOk()
            ->assertSee('意见反馈');

        $this->post('/portal/feedback', [
            'subject' => '记账问题',
            'content' => '保存流水时提示错误',
            'contact' => 'wx-feedback-1',
        ])
            ->assertRedirect(route('portal.feedback.index'))
            ->assertSessionHas('success', '反馈已提交，我们会尽快处理');

        $feedback = Feedback::query()->where('user_id', $user1->id)->firstOrFail();
        $this->assertSame('记账问题', $feedback->subject);
        $this->assertSame('保存流水时提示错误', $feedback->content);
        $this->assertSame('wx-feedback-1', $feedback->contact);
        $this->assertSame(Feedback::STATUS_PENDING, $feedback->status);
        $this->assertNull($feedback->admin_reply);

        FeedbackService::submit($user2, [
            'subject' => '乙用户的反馈',
            'content' => '不应展示给甲用户',
            'contact' => null,
        ]);

        $this->get('/portal/feedback')
            ->assertOk()
            ->assertSee('记账问题')
            ->assertSee('保存流水时提示错误')
            ->assertSee('待处理')
            ->assertSee('暂未回复')
            ->assertDontSee('乙用户的反馈');

        // 校验错误中文提示
        $this->from('/portal/feedback')
            ->post('/portal/feedback', ['subject' => '', 'content' => ''])
            ->assertRedirect('/portal/feedback')
            ->assertSessionHasErrors([
                'subject' => '请输入反馈主题',
                'content' => '请输入反馈内容',
            ]);

        $this->actingAs($operator, 'admin');

        $this->get('/admin/feedbacks')
            ->assertOk()
            ->assertSee('反馈管理')
            ->assertSee('记账问题')
            ->assertSee('乙用户的反馈');

        Livewire::test(ListFeedbacks::class)
            ->filterTable('status', Feedback::STATUS_PENDING)
            ->assertCanSeeTableRecords([$feedback])
            ->callTableAction('reply', $feedback, data: [
                'status' => Feedback::STATUS_RESOLVED,
                'admin_reply' => '已修复，请重新尝试',
            ])
            ->assertNotified('反馈已回复');

        $feedback->refresh();
        $this->assertSame(Feedback::STATUS_RESOLVED, $feedback->status);
        $this->assertSame('已修复，请重新尝试', $feedback->admin_reply);
        $this->assertSame($operator->id, $feedback->replied_by_admin_id);
        $this->assertNotNull($feedback->replied_at);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $operator->id,
            'user_id' => null,
            'family_id' => null,
            'action' => 'feedback.reply_by_admin',
            'target_type' => 'feedback',
            'target_id' => $feedback->id,
        ]);
        $log = \App\Modules\Family\Models\AuditLog::query()
            ->where('action', 'feedback.reply_by_admin')
            ->firstOrFail();
        $this->assertSame(Feedback::STATUS_RESOLVED, $log->changes['status']);
        $this->assertSame('已修复，请重新尝试', $log->changes['admin_reply']);

        Livewire::test(ListFeedbacks::class)
            ->filterTable('status', Feedback::STATUS_RESOLVED)
            ->assertCanSeeTableRecords([$feedback]);

        $this->get("/admin/feedbacks/{$feedback->id}")
            ->assertOk()
            ->assertSee('反馈信息')
            ->assertSee('记账问题')
            ->assertSee('已修复，请重新尝试')
            ->assertSee($operator->name);

        Livewire::test(ViewFeedback::class, ['record' => $feedback->getRouteKey()])
            ->assertOk()
            ->assertActionVisible('reply')
            ->callAction('reply', data: [
                'status' => Feedback::STATUS_PROCESSING,
                'admin_reply' => '已收到，正在继续处理',
            ])
            ->assertNotified('反馈已回复');

        $feedback->refresh();
        $this->assertSame(Feedback::STATUS_PROCESSING, $feedback->status);
        $this->assertSame('已收到，正在继续处理', $feedback->admin_reply);

        $this->assertFalse(FeedbackResource::canEdit($feedback));
        $this->assertFalse(FeedbackResource::canDelete($feedback));
        $this->get("/admin/feedbacks/{$feedback->id}/edit")->assertNotFound();

        // 用户可在门户看到状态和管理员回复
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user1, 'web');

        $this->get('/portal/feedback')
            ->assertOk()
            ->assertSee('处理中')
            ->assertSee('已收到，正在继续处理')
            ->assertDontSee('乙用户的反馈');
    }

    public function test_message_and_feedback_permission_matrix_and_non_admin_blocked(): void
    {
        $super = $this->makeAdmin(Admin::ROLE_SUPER_ADMIN, 'perm-super');
        $user = $this->makeUser('权限反馈用户', 'perm-feedback-user@example.com');
        $feedback = FeedbackService::submit($user, [
            'subject' => '权限测试反馈',
            'content' => '权限测试内容',
        ]);

        $this->actingAs($super, 'admin');

        $messageComponent = Livewire::test(CreateMessage::class)
            ->fillForm([
                'title' => '权限测试消息',
                'content' => '权限测试内容',
                'target_type' => Message::TARGET_USER,
                'target_user_id' => $user->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $message = Message::query()->where('title', '权限测试消息')->firstOrFail();

        foreach ([Admin::ROLE_SUPER_ADMIN, Admin::ROLE_OPERATOR] as $index => $role) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $admin = $this->makeAdmin($role, 'perm-allowed-'.$index);
            $this->actingAs($admin, 'admin');

            $this->get('/admin/messages')->assertOk();
            $this->get('/admin/messages/create')->assertOk();
            $this->get("/admin/messages/{$message->id}")->assertOk();
            $this->get('/admin/feedbacks')->assertOk();
            $this->get("/admin/feedbacks/{$feedback->id}")->assertOk();

            $this->assertTrue(AdminPermissions::can(AdminPermissions::MANAGE_MESSAGES));
            $this->assertTrue(AdminPermissions::can(AdminPermissions::MANAGE_FEEDBACKS));
            $this->assertTrue(MessageResource::canCreate());
            $this->assertTrue(FeedbackResource::canViewAny());
        }

        foreach ([Admin::ROLE_FINANCE, Admin::ROLE_READ_ONLY] as $index => $role) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $admin = $this->makeAdmin($role, 'perm-denied-'.$index);
            $this->actingAs($admin, 'admin');

            $this->get('/admin/messages')->assertForbidden()->assertSee('无权限执行此操作');
            $this->get('/admin/messages/create')->assertForbidden()->assertSee('无权限执行此操作');
            $this->get("/admin/messages/{$message->id}")->assertForbidden()->assertSee('无权限执行此操作');
            $this->get('/admin/feedbacks')->assertForbidden()->assertSee('无权限执行此操作');
            $this->get("/admin/feedbacks/{$feedback->id}")->assertForbidden()->assertSee('无权限执行此操作');

            $this->assertFalse(AdminPermissions::can(AdminPermissions::MANAGE_MESSAGES));
            $this->assertFalse(AdminPermissions::can(AdminPermissions::MANAGE_FEEDBACKS));
            $this->assertFalse(MessageResource::canViewAny());
            $this->assertFalse(MessageResource::canCreate());
            $this->assertFalse(FeedbackResource::canViewAny());
        }

        $this->assertNotNull($super->id);
        $this->assertNotNull($messageComponent);
    }

    public function test_guest_and_portal_user_cannot_access_message_and_feedback_management(): void
    {
        $user = $this->makeUser('普通用户', 'guest-msg-user@example.com');
        $message = UserMessage::create([
            'message_id' => null,
            'user_id' => $user->id,
            'family_id' => null,
            'title' => '普通用户消息',
            'content' => '内容',
            'read_at' => null,
            'created_by_admin_id' => null,
        ]);

        $adminLoginUrl = route('filament.admin.auth.login');
        $portalLoginUrl = route('portal.login');

        $this->get('/admin/messages')->assertRedirect($adminLoginUrl);
        $this->get('/admin/feedbacks')->assertRedirect($adminLoginUrl);

        $this->get('/portal/messages')->assertRedirect($portalLoginUrl);
        $this->get("/portal/messages/{$message->id}")->assertRedirect($portalLoginUrl);
        $this->get('/portal/feedback')->assertRedirect($portalLoginUrl);

        $this->actingAs($user, 'web');
        $this->get('/admin/messages')->assertRedirect($adminLoginUrl);
        $this->get('/admin/feedbacks')->assertRedirect($adminLoginUrl);
    }
}
