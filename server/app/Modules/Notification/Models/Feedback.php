<?php

namespace App\Modules\Notification\Models;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Feedback extends BaseModel
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUSES = [
        self::STATUS_PENDING => '待处理',
        self::STATUS_PROCESSING => '处理中',
        self::STATUS_RESOLVED => '已解决',
    ];

    protected $table = 'feedbacks';

    protected $fillable = [
        'user_id',
        'family_id',
        'subject',
        'content',
        'contact',
        'status',
        'admin_reply',
        'replied_by_admin_id',
        'replied_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'family_id' => 'integer',
            'replied_by_admin_id' => 'integer',
            'replied_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function repliedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'replied_by_admin_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }
}
