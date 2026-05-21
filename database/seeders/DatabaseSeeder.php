<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\SimulatorService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ResourceTypeSeeder::class,
            AdminSeeder::class,
            TariffSeeder::class,
            NewsSeeder::class,
            SimulatorProfileSeeder::class,
        ]);

        $simulator = app(SimulatorService::class);

        $from = CarbonImmutable::now()->subMonths(4)->startOfMonth();
        $to = CarbonImmutable::now()->subDay();

        User::query()
            ->where('role', 'resident')
            ->where('is_active', true)
            ->get()
            ->each(function (User $user) use ($simulator, $from, $to): void {
                $simulator->generateForUser($user, $from, $to);
            });
    }
}
