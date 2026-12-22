<?php

namespace App\Modules\Auth\Models;

use App\Models\User;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserIdentity extends BaseModel
{
    public const PROVIDER_WECHAT_MP = 'wechat_mp';

    protected $table = 'user_identities';

    protected $fillable = [
        'user_id',
        'provider',
        'openid',
        'unionid',
        'credential',
    ];

    protected $hidden = [
        'credential',
    ];

    protected function casts(): array
    {
        return [
            'credential' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
