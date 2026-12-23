<?php

namespace App\Modules\Vote\Models;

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
        'question',
        'description',
        'option_a_label',
        'option_b_label',
        'ends_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'created_by' => 'integer',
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

    public function ballots(): HasMany
    {
        return $this->hasMany(VoteBallot::class);
    }
}
