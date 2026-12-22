<?php

namespace App\Modules\Ledger\Models;

use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends BaseModel
{
    public const TYPE_EXPENSE = 'expense';
    public const TYPE_INCOME = 'income';

    public const TYPES = [self::TYPE_EXPENSE, self::TYPE_INCOME];

    protected $table = 'categories';

    protected $fillable = [
        'family_id',
        'parent_id',
        'type',
        'name',
        'icon',
        'sort',
        'archived',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'parent_id' => 'integer',
            'sort' => 'integer',
            'archived' => 'boolean',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
