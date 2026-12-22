<?php

namespace App\Modules\Family\Models;

use App\Models\User;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyInvite extends BaseModel
{
    protected $table = 'family_invites';

    protected $fillable = [
        'family_id',
        'role',
        'code',
        'expires_at',
        'used_at',
        'used_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'used_by' => 'integer',
            'created_by' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public function isUsed(): bool
    {
        return $this->used_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
