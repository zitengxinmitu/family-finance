<?php

namespace App\Modules\Vote\Models;

use App\Models\Admin;
use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vote extends BaseModel
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_CLOSED];

    protected $table = 'votes';

    protected $fillable = [
        'family_id',
        'created_by',
        'created_by_admin_id',
        'question',
        'description',
        'ends_at',
        'closed_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (Vote $vote): void {
            if ($vote->created_by !== null && $vote->created_by_admin_id !== null) {
                throw new \DomainException('投票发起人来源必须互斥：created_by 与 created_by_admin_id 不能同时存在');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'created_by' => 'integer',
            'created_by_admin_id' => 'integer',
            'ends_at' => 'datetime',
            'closed_at' => 'datetime',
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

    public function adminCreator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function isPlatformCreated(): bool
    {
        return $this->created_by_admin_id !== null;
    }

    public function ballots(): HasMany
    {
        return $this->hasMany(VoteBallot::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(VoteOption::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
