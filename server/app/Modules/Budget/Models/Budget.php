<?php

namespace App\Modules\Budget\Models;

use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Category;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Budget extends BaseModel
{
    public const SCOPE_TOTAL = 'total';
    public const SCOPE_CATEGORY = 'category';

    public const SCOPES = [self::SCOPE_TOTAL, self::SCOPE_CATEGORY];

    protected $table = 'budgets';

    protected $fillable = [
        'family_id',
        'period',
        'scope',
        'category_id',
        'amount_cents',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'category_id' => 'integer',
            'amount_cents' => 'integer',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
