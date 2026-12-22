<?php

namespace App\Modules\Ledger\Models;

use App\Support\BaseModel;

class IdempotencyKey extends BaseModel
{
    protected $table = 'idempotency_keys';

    protected $fillable = [
        'family_id',
        'user_id',
        'key',
        'request_hash',
        'response',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'user_id' => 'integer',
            'response' => 'array',
        ];
    }
}
