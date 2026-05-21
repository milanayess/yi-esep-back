<?php

namespace Database\Seeders;

use App\Models\ResourceType;
use Illuminate\Database\Seeder;

class ResourceTypeSeeder extends Seeder
{
    public function run(): void
    {
        $resources = [
            [
                'code' => 'cold_water',
                'name' => 'Холодная вода',
                'unit' => 'м³',
                'description' => 'Питьевая и бытовая холодная вода. В демо-модели расход зависит от количества проживающих.',
            ],
            [
                'code' => 'hot_water',
                'name' => 'Горячая вода',
                'unit' => 'м³',
                'description' => 'Горячее водоснабжение квартиры. В демо-модели расход зависит от количества проживающих.',
            ],
            [
                'code' => 'electricity',
                'name' => 'Электроэнергия',
                'unit' => 'кВт·ч',
                'description' => 'Потребление электроэнергии по квартире с учётом состава семьи.',
            ],
            [
                'code' => 'gas',
                'name' => 'Газ',
                'unit' => 'м³',
                'description' => 'Газоснабжение и кухонное потребление с учётом количества проживающих.',
            ],
            [
                'code' => 'heating',
                'name' => 'Отопление',
                'unit' => 'Гкал',
                'description' => 'Тепловая энергия. В демо-модели объём зависит от площади квартиры и отопительного периода.',
            ],
        ];

        foreach ($resources as $resource) {
            ResourceType::updateOrCreate(
                ['code' => $resource['code']],
                $resource,
            );
        }
    }
}
