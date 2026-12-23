<?php

namespace App\Modules\Notification\Models;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserMessage extends BaseModel
{
    protected $table = 'user_messages';

    protected $fillable = [
        'message_id',
        'user_id',
        'family_id',
        'title',
        'content',
        'read_at',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'message_id' => 'integer',
            'user_id' => 'integer',
            'family_id' => 'integer',
            'read_at' => 'datetime',
            'created_by_admin_id' => 'integer',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
