<?php

namespace App\Modules\Admin\Models;

use App\Models\Admin;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminLoginLog extends BaseModel
{
    protected $table = 'admin_login_logs';

    protected $fillable = [
        'admin_id',
        'ip',
        'user_agent',
        'logged_in_at',
    ];

    protected function casts(): array
    {
        return [
            'admin_id' => 'integer',
            'logged_in_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }
}
