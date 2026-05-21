<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tariff extends Model
{
    protected $fillable = [
        'resource_type_id',
        'title',
        'price_per_unit',
        'service_fee',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_per_unit' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function resourceType(): BelongsTo
    {
        return $this->belongsTo(ResourceType::class);
    }

    public function scopeActiveOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereDate('starts_at', '<=', $date->toDateString())
            ->where(function (Builder $builder) use ($date): void {
                $builder
                    ->whereNull('ends_at')
                    ->orWhereDate('ends_at', '>=', $date->toDateString());
            });
    }
}
