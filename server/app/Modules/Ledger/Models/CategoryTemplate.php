<?php

namespace App\Modules\Ledger\Models;

use App\Support\BaseModel;

class CategoryTemplate extends BaseModel
{
    public const TYPE_EXPENSE = 'expense';

    public const TYPE_INCOME = 'income';

    public const TYPES = [
        self::TYPE_EXPENSE => '支出',
        self::TYPE_INCOME => '收入',
    ];

    protected $table = 'category_templates';

    protected $fillable = [
        'name',
        'type',
        'sort',
        'is_active',
    ];

    protected $attributes = [
        'type' => self::TYPE_EXPENSE,
        'sort' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
