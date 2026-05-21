<?php

namespace Database\Seeders;

use App\Models\ResourceType;
use App\Models\Tariff;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class TariffSeeder extends Seeder
{
    public function run(): void
    {
        $startsAt = CarbonImmutable::now()->startOfYear()->toDateString();

        $tariffs = [
            'cold_water' => [
                'title' => 'Базовый тариф: холодная вода',
                'price_per_unit' => 32.50,
                'service_fee' => 0.00,
            ],
            'hot_water' => [
                'title' => 'Базовый тариф: горячая вода',
                'price_per_unit' => 115.20,
                'service_fee' => 0.00,
            ],
            'electricity' => [
                'title' => 'Базовый тариф: электроэнергия',
                'price_per_unit' => 4.95,
                'service_fee' => 0.00,
            ],
            'gas' => [
                'title' => 'Базовый тариф: газ',
                'price_per_unit' => 8.40,
                'service_fee' => 0.00,
            ],
            'heating' => [
                'title' => 'Базовый тариф: отопление',
                'price_per_unit' => 1875.00,
                'service_fee' => 0.00,
            ],
        ];

        foreach ($tariffs as $code => $payload) {
            $resourceType = ResourceType::query()->where('code', $code)->first();

            if (! $resourceType) {
                continue;
            }

            Tariff::updateOrCreate(
                [
                    'resource_type_id' => $resourceType->id,
                    'starts_at' => $startsAt,
                ],
                [
                    'title' => $payload['title'],
                    'price_per_unit' => $payload['price_per_unit'],
                    'service_fee' => $payload['service_fee'],
                    'ends_at' => null,
                    'is_active' => true,
                ],
            );
        }
    }
}
