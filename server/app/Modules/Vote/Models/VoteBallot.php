<?php

namespace App\Modules\Vote\Models;

use App\Models\User;
use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoteBallot extends BaseModel
{
    protected $table = 'vote_ballots';

    protected $fillable = [
        'vote_id',
        'user_id',
        'option_id',
    ];

    protected function casts(): array
    {
        return [
            'vote_id' => 'integer',
            'user_id' => 'integer',
            'option_id' => 'integer',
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

    public function option(): BelongsTo
    {
        return $this->belongsTo(VoteOption::class, 'option_id');
    }
}
