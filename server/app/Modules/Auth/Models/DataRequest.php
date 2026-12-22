<?php

namespace App\Modules\Auth\Models;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataRequest extends BaseModel
{
    public const TYPE_EXPORT = 'export';

    public const TYPE_DELETE = 'delete';

    public const TYPES = [
        self::TYPE_EXPORT => '数据导出',
        self::TYPE_DELETE => '数据删除',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING => '待受理',
        self::STATUS_PROCESSING => '处理中',
        self::STATUS_COMPLETED => '已完成',
        self::STATUS_REJECTED => '已驳回',
    ];

    protected $table = 'data_requests';

    protected $fillable = [
        'user_id',
        'family_id',
        'type',
        'status',
        'reason',
        'admin_note',
        'handled_by_admin_id',
        'handled_at',
        'file_path',
    ];

    protected $attributes = [
        'type' => self::TYPE_EXPORT,
        'status' => self::STATUS_PENDING,
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'family_id' => 'integer',
            'handled_by_admin_id' => 'integer',
            'handled_at' => 'datetime',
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

    public function handledByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'handled_by_admin_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? (string) $this->status;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }
}
