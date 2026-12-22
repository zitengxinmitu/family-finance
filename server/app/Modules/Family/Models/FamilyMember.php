<?php

namespace App\Modules\Family\Models;

use App\Models\User;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FamilyMember extends BaseModel
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_BOOKKEEPER = 'bookkeeper';
    public const ROLE_MEMBER = 'member';

    public const ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_BOOKKEEPER,
        self::ROLE_MEMBER,
    ];

    protected $table = 'family_members';

    protected $fillable = [
        'family_id',
        'user_id',
        'role',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'user_id' => 'integer',
            'joined_at' => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function canWrite(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_BOOKKEEPER], true);
    }
}
