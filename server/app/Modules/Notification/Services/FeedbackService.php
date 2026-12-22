<?php

namespace App\Modules\Notification\Services;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Services\AuditLogService;
use App\Modules\Notification\Models\Feedback;
use App\Support\ApiResponse;
use App\Support\BusinessException;
use Illuminate\Support\Facades\DB;

class FeedbackService
{
    public static function submit(User $user, array $data): Feedback
    {
        $subject = trim((string) ($data['subject'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));
        $contact = trim((string) ($data['contact'] ?? ''));

        if ($subject === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请输入反馈主题', 422);
        }

        if ($content === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请输入反馈内容', 422);
        }

        return Feedback::create([
            'user_id' => (int) $user->id,
            'family_id' => null,
            'subject' => $subject,
            'content' => $content,
            'contact' => $contact !== '' ? $contact : null,
            'status' => Feedback::STATUS_PENDING,
            'admin_reply' => null,
            'replied_by_admin_id' => null,
            'replied_at' => null,
        ]);
    }

    public static function reply(
        Feedback $feedback,
        Admin $admin,
        string $status,
        string $reply,
        ?string $ip = null,
    ): Feedback {
        if (! array_key_exists($status, Feedback::STATUSES)) {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '反馈状态无效', 422);
        }

        $reply = trim($reply);
        if ($reply === '') {
            throw new BusinessException(ApiResponse::CODE_INVALID_PARAM, '请输入回复内容', 422);
        }

        return DB::transaction(function () use ($feedback, $admin, $status, $reply, $ip): Feedback {
            $feedback->status = $status;
            $feedback->admin_reply = $reply;
            $feedback->replied_by_admin_id = (int) $admin->id;
            $feedback->replied_at = now();
            $feedback->save();

            AuditLogService::recordAdmin(
                $admin,
                'feedback.reply_by_admin',
                'feedback',
                (int) $feedback->id,
                [
                    'feedback_id' => (int) $feedback->id,
                    'status' => $status,
                    'admin_reply' => $reply,
                ],
                $feedback->family_id !== null ? (int) $feedback->family_id : null,
                $ip,
            );

            return $feedback->fresh(['user', 'family', 'repliedByAdmin']);
        });
    }
}
