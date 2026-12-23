<?php

namespace App\Modules\Notification\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Notification\Models\Message;
use App\Modules\Notification\Models\UserMessage;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use App\Support\DateHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MessageService
{
    /**
     * 创建后台消息，并按发送对象生成 user_messages 收件记录。
     */
    public static function send(Admin $admin, array $data): Message
    {
        $title = trim((string) ($data['title'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));

        if ($title === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请输入消息标题', 422);
        }

        if ($content === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请输入消息内容', 422);
        }

        $targetType = (string) ($data['target_type'] ?? Message::TARGET_ALL);
        if (! array_key_exists($targetType, Message::TARGETS)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '发送对象无效', 422);
        }

        $targetFamilyId = null;
        $targetUserId = null;
        $recipientIds = [];

        if ($targetType === Message::TARGET_ALL) {
            $recipientIds = User::query()
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();
        } elseif ($targetType === Message::TARGET_FAMILY) {
            $targetFamilyId = (int) ($data['target_family_id'] ?? 0);
            $family = Family::query()->find($targetFamilyId);

            if ($family === null) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '所选家庭不存在', 422);
            }

            $recipientIds = FamilyMember::query()
                ->where('family_id', $targetFamilyId)
                ->orderBy('user_id')
                ->pluck('user_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        } else {
            $targetUserId = (int) ($data['target_user_id'] ?? 0);
            $user = User::query()->find($targetUserId);

            if ($user === null) {
                throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '所选用户不存在', 422);
            }

            $recipientIds = [$targetUserId];
        }

        return DB::transaction(function () use (
            $admin,
            $title,
            $content,
            $targetType,
            $targetFamilyId,
            $targetUserId,
            $recipientIds,
        ): Message {
            $message = Message::create([
                'title' => $title,
                'content' => $content,
                'target_type' => $targetType,
                'target_family_id' => $targetFamilyId,
                'target_user_id' => $targetUserId,
                'recipients_count' => count($recipientIds),
                'created_by_admin_id' => (int) $admin->id,
            ]);

            foreach ($recipientIds as $userId) {
                UserMessage::create([
                    'message_id' => (int) $message->id,
                    'user_id' => $userId,
                    'family_id' => $targetType === Message::TARGET_FAMILY ? $targetFamilyId : null,
                    'title' => $title,
                    'content' => $content,
                    'read_at' => null,
                    'created_by_admin_id' => (int) $admin->id,
                ]);
            }

            return $message->load(['targetFamily', 'targetUser', 'admin']);
        });
    }

    public static function queryForUser(User $user): Builder
    {
        return UserMessage::query()
            ->with(['family', 'admin'])
            ->where('user_id', (int) $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public static function unreadCount(User $user): int
    {
        return UserMessage::query()
            ->where('user_id', (int) $user->id)
            ->whereNull('read_at')
            ->count();
    }

    public static function belongsTo(UserMessage $message, User $user): bool
    {
        return (int) $message->user_id === (int) $user->id;
    }

    public static function markRead(UserMessage $message, User $user): UserMessage
    {
        if (! self::belongsTo($message, $user)) {
            throw new BusinessException(ApiResponse::CODE_FORBIDDEN, '无权限操作该消息', 403);
        }

        if ($message->read_at === null) {
            $message->read_at = now();
            $message->save();
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(UserMessage $message): array
    {
        return [
            'id' => (int) $message->id,
            'message_id' => $message->message_id !== null ? (int) $message->message_id : null,
            'family_id' => $message->family_id !== null ? (int) $message->family_id : null,
            'title' => (string) $message->title,
            'content' => (string) $message->content,
            'is_read' => $message->isRead(),
            'read_at' => DateHelper::iso($message->read_at),
            'created_at' => DateHelper::iso($message->created_at),
        ];
    }
}
