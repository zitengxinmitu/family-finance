<?php

namespace App\Modules\Notification\Models;

use App\Models\User;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnouncementRead extends BaseModel
{
    protected $table = 'announcement_reads';

    protected $fillable = [
        'announcement_id',
        'user_id',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'announcement_id' => 'integer',
            'user_id' => 'integer',
            'read_at' => 'datetime',
        ];
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
