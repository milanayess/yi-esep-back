<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\ResidentSetupService;
use Illuminate\Database\Seeder;

class SimulatorProfileSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(ResidentSetupService::class);

        User::query()
            ->where('role', 'resident')
            ->get()
            ->each(function (User $user) use ($service): void {
                $service->createDefaultProfiles($user);
            });
    }
}
