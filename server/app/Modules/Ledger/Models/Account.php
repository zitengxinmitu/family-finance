<?php

namespace App\Modules\Ledger\Models;

use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends BaseModel
{
    public const TYPES = ['cash', 'bank', 'alipay', 'wechat', 'investment', 'other'];

    protected $table = 'accounts';

    protected $fillable = [
        'family_id',
        'name',
        'type',
        'initial_balance_cents',
        'archived',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'initial_balance_cents' => 'integer',
            'archived' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
