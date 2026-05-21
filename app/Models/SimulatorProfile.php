<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SimulatorProfile extends Model
{
    protected $fillable = [
        'user_id',
        'resource_type_id',
        'initial_reading',
        'base_daily_usage',
        'variation_percent',
        'seasonality_factor',
        'auto_enabled',
    ];

    protected function casts(): array
    {
        return [
            'initial_reading' => 'decimal:3',
            'base_daily_usage' => 'decimal:3',
            'variation_percent' => 'integer',
            'seasonality_factor' => 'decimal:2',
            'auto_enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resourceType(): BelongsTo
    {
        return $this->belongsTo(ResourceType::class);
    }
}
