<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class News extends Model
{
    protected $fillable = [
        'title',
        'excerpt',
        'body',
        'published_at',
        'is_pinned',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'is_pinned' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished(Builder $query, ?CarbonInterface $moment = null): Builder
    {
        $moment ??= now();

        return $query
            ->where('is_active', true)
            ->where('published_at', '<=', $moment)
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at');
    }
}
