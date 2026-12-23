<?php

namespace App\Modules\Family\Models;

use App\Models\Admin;
use App\Models\User;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends BaseModel
{
    protected $table = 'audit_logs';

    protected $fillable = [
        'family_id',
        'user_id',
        'admin_id',
        'action',
        'target_type',
        'target_id',
        'changes',
        'ip',
    ];

    protected function casts(): array
    {
        return [
            'family_id' => 'integer',
            'user_id' => 'integer',
            'admin_id' => 'integer',
            'target_id' => 'integer',
            'changes' => 'array',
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

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }
}
