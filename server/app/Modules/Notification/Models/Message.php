<?php

namespace App\Modules\Notification\Models;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends BaseModel
{
    public const TARGET_ALL = 'all';

    public const TARGET_FAMILY = 'family';

    public const TARGET_USER = 'user';

    public const TARGETS = [
        self::TARGET_ALL => '全部用户',
        self::TARGET_FAMILY => '指定家庭',
        self::TARGET_USER => '指定用户',
    ];

    protected $table = 'messages';

    protected $fillable = [
        'title',
        'content',
        'target_type',
        'target_family_id',
        'target_user_id',
        'recipients_count',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'target_family_id' => 'integer',
            'target_user_id' => 'integer',
            'recipients_count' => 'integer',
            'created_by_admin_id' => 'integer',
        ];
    }

    public function targetFamily(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'target_family_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function userMessages(): HasMany
    {
        return $this->hasMany(UserMessage::class, 'message_id');
    }

    public function targetLabel(): string
    {
        return match ($this->target_type) {
            self::TARGET_FAMILY => '指定家庭：'.($this->targetFamily?->name ?? '家庭 #'.$this->target_family_id),
            self::TARGET_USER => '指定用户：'.($this->targetUser?->name ?? '用户 #'.$this->target_user_id),
            default => self::TARGETS[self::TARGET_ALL] ?? '全部用户',
        };
    }
}
