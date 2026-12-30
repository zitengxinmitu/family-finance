<?php

namespace App\Modules\Vote\Models;

use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoteOption extends BaseModel
{
    protected $table = 'vote_options';

    protected $fillable = [
        'vote_id',
        'label',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'vote_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    public function ballots(): HasMany
    {
        return $this->hasMany(VoteBallot::class, 'option_id');
    }
}
