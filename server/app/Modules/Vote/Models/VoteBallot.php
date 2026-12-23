<?php

namespace App\Modules\Vote\Models;

use App\Models\User;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoteBallot extends BaseModel
{
    public const CHOICE_A = 'a';
    public const CHOICE_B = 'b';

    public const CHOICES = [self::CHOICE_A, self::CHOICE_B];

    protected $table = 'vote_ballots';

    protected $fillable = [
        'vote_id',
        'user_id',
        'choice',
    ];

    protected function casts(): array
    {
        return [
            'vote_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
