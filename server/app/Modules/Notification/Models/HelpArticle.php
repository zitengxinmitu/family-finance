<?php

namespace App\Modules\Notification\Models;

use App\Support\BaseModel;
use Illuminate\Database\Eloquent\Builder;

class HelpArticle extends BaseModel
{
    protected $table = 'help_articles';

    protected $fillable = [
        'category',
        'title',
        'content',
        'sort',
        'is_published',
        'published_at',
    ];

    protected $attributes = [
        'sort' => 0,
        'is_published' => false,
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('is_published', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return (bool) $this->is_published
            && $this->published_at !== null
            && ! $this->published_at->greaterThan(now());
    }
}
