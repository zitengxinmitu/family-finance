<?php

namespace App\Modules\Ledger\Models;

use App\Models\User;
use App\Modules\Family\Models\Family;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class File extends BaseModel
{
    protected $table = 'files';

    protected $fillable = [
        'family_id',
        'user_id',
        'disk',
        'path',
        'mime',
        'size',
        'original_name',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'user_id' => 'integer',
            'size' => 'integer',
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
}
