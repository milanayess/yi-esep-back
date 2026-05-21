<?php

namespace App\Services;

use App\Models\ResourceType;
use App\Models\SimulatorProfile;
use App\Models\User;

class ResidentSetupService
{
    /**
     * @var array<string, array<string, int|float|bool>>
     */
    private array $defaults = [
        'cold_water' => [
            'initial_reading' => 120.000,
            'base_daily_usage' => 0.320,
            'variation_percent' => 15,
            'seasonality_factor' => 1.00,
            'auto_enabled' => true,
        ],
        'hot_water' => [
            'initial_reading' => 85.000,
            'base_daily_usage' => 0.210,
            'variation_percent' => 12,
            'seasonality_factor' => 1.05,
            'auto_enabled' => true,
        ],
        'electricity' => [
            'initial_reading' => 3400.000,
            'base_daily_usage' => 6.800,
            'variation_percent' => 18,
            'seasonality_factor' => 1.10,
            'auto_enabled' => true,
        ],
        'gas' => [
            'initial_reading' => 980.000,
            'base_daily_usage' => 0.850,
            'variation_percent' => 20,
            'seasonality_factor' => 1.20,
            'auto_enabled' => true,
        ],
        'heating' => [
            'initial_reading' => 22.000,
            'base_daily_usage' => 0.040,
            'variation_percent' => 10,
            'seasonality_factor' => 1.25,
            'auto_enabled' => true,
        ],
    ];

    public function createDefaultProfiles(User $user): void
    {
        $resources = ResourceType::query()
            ->whereIn('code', array_keys($this->defaults))
            ->get()
            ->keyBy('code');

        foreach ($this->defaults as $code => $attributes) {
            $resourceType = $resources->get($code);

            if (! $resourceType) {
                continue;
            }

            SimulatorProfile::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'resource_type_id' => $resourceType->id,
                ],
                $attributes,
            );
        }
    }
}
